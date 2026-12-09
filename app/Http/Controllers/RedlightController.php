<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeRedlight;
use App\Models\RedlightRun;
use App\Models\TrafficEvent;
use App\Services\RedlightWorker;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class RedlightController extends Controller
{
    public function health(RedlightWorker $worker): JsonResponse
    {
        $health = $worker->health();
        return response()->json($health, $health['ready'] ? 200 : 503);
    }

    public function latest(Request $request): JsonResponse
    {
        $run = RedlightRun::where('owner', $this->owner($request))->latest('updated_at')->orderByDesc('id')->first();
        return response()->json(['run' => $run])->header('Cache-Control', 'private, no-store');
    }

    public function events(): JsonResponse
    {
        $events = TrafficEvent::query()->where('event_type', 'red_light_violation')
            ->latest('created_at')->orderByDesc('id')->limit(20)->get([
                'id', 'event_type', 'camera',
                'video_time_ms', 'status', 'source_kind', 'created_at',
            ]);

        $all = TrafficEvent::where('event_type', 'red_light_violation');

        return response()->json([
            'count' => (clone $all)->count(),
            'count_24h' => (clone $all)->where('created_at', '>=', now()->subDay())->count(),
            'pending' => (clone $all)->where('status', 'suspected')->count(),
            'events' => $events,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sample(string $camera)
    {
        // Only immutable, operator-registered demo files. Never accept a client path.
        $clip = config('redlight.samples')[$camera] ?? null;
        abort_unless($clip && is_file($clip[0]) && is_readable($clip[0]), 404);
        abort_unless(hash_equals($clip[1], hash_file('sha256', $clip[0])), 409, 'Clip không khớp bản hiệu chỉnh.');
        return response()->file($clip[0], ['Content-Type' => 'video/mp4', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, RedlightWorker $worker, Dispatcher $bus): JsonResponse
    {
        $health = $worker->health();
        abort_unless($health['ready'], 503, $health['message']);
        $input = $request->validate([
            'source' => ['required', Rule::in(['sample', 'upload'])],
            'camera' => ['required', 'string', Rule::in($health['cameras'])],
            'file' => ['required_if:source,upload', 'prohibited_if:source,sample', 'file',
                'mimetypes:video/mp4,video/quicktime,video/webm,video/x-msvideo,video/x-matroska', 'max:'.intdiv($health['max_upload_bytes'], 1024)],
        ]);
        if ($input['source'] === 'sample') {
            abort_unless(isset($health['samples'][$input['camera']]), 422, 'Camera này chưa có clip mẫu.');
            [$path, $expectedHash] = config('redlight.samples')[$input['camera']];
            $name = $input['camera'].'.mp4';
        } else {
            $path = $request->file('file')->getRealPath();
            $name = mb_substr(basename(str_replace('\\', '/', $request->file('file')->getClientOriginalName())), 0, 200);
        }
        $key = ['owner' => $this->owner($request), 'video_sha256' => hash_file('sha256', $path),
            'camera' => $input['camera'], 'max_frames' => $health['max_frames']];
        if (isset($expectedHash)) {
            abort_unless(hash_equals($expectedHash, $key['video_sha256']), 409, 'Clip không khớp bản hiệu chỉnh.');
        }
        $registeredHash = config('redlight.samples')[$input['camera']][1] ?? null;
        $source = $registeredHash === $key['video_sha256'] ? 'sample' : $input['source'];

        // The dedicated database queue uses the same connection/transaction as the run.
        $storedPath = null;
        try {
            $run = DB::transaction(function () use ($key, $path, $name, $source, $bus, &$storedPath) {
                $run = RedlightRun::firstOrCreate($key, ['filename' => $name, 'source_kind' => $source, 'status' => 'queued']);
                if (! $run->wasRecentlyCreated) {
                    $run = RedlightRun::lockForUpdate()->findOrFail($run->id);
                    if ($run->status !== 'failed') {
                        $run->touch();
                        return $run;
                    }
                }
                $storedPath = $run->folder().'/input';
                $stream = fopen($path, 'rb');
                try {
                    if (! Storage::disk('local')->put($storedPath, $stream)) {
                        throw new \RuntimeException('Cannot store red light input.');
                    }
                } finally {
                    fclose($stream);
                }
                $run->update(['status' => 'queued', 'error' => null]);
                $bus->dispatch(new AnalyzeRedlight($run->id));
                return $run;
            });
        } catch (Throwable $exception) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
        return response()->json($run, $run->status === 'completed' ? 200 : 202);
    }

    public function show(Request $request, RedlightRun $run): JsonResponse
    {
        abort_unless($run->owner === $this->owner($request), 404);
        return response()->json($run)->header('Cache-Control', 'private, no-store');
    }

    public function evidence(Request $request, RedlightRun $run, int $index)
    {
        abort_unless($run->owner === $this->owner($request) && $run->status === 'completed'
            && isset($run->report['events'][$index]), 404);
        $disk = Storage::disk('local');
        $path = $run->folder().'/'.$index.'.jpg';
        abort_unless($disk->exists($path), 404);
        return $disk->response($path, 'evidence.jpg', ['Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function owner(Request $request): string
    {
        return hash('sha256', 'operator:'.$request->user()->getAuthIdentifier());
    }
}
