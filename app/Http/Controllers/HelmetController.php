<?php

namespace App\Http\Controllers;

use App\Models\HelmetRun;
use App\Models\TrafficEvent;
use App\Services\HelmetEventIngest;
use App\Services\HelmetWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class HelmetController extends Controller
{
    public function health(HelmetWorker $worker): JsonResponse
    {
        $health = $worker->health();

        return response()->json($health, $health['ready'] ? 200 : 503);
    }

    public function events(): JsonResponse
    {
        $events = TrafficEvent::query()->where('event_type', 'no_helmet')
            ->latest('created_at')->orderByDesc('id')->limit(20)->get([
                'id', 'event_type', 'camera', 'status', 'source_kind', 'created_at',
            ]);

        $all = TrafficEvent::where('event_type', 'no_helmet');

        return response()->json([
            'count' => (clone $all)->count(),
            'count_24h' => (clone $all)->where('created_at', '>=', now()->subDay())->count(),
            'pending' => (clone $all)->where('status', 'suspected')->count(),
            'events' => $events,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sample()
    {
        [$sample] = $this->registeredSample();

        return response()->file($sample['path'], [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function demo(HelmetWorker $worker): JsonResponse
    {
        $health = $worker->health();
        abort_unless($health['ready'] && $health['sample'], 503, $health['message']);
        [$sample, $imageHash] = $this->registeredSample();
        $result = $worker->analyze($sample['path'], basename($sample['path']), $imageHash);
        abort_unless(hash_equals((string) $health['weights_sha256'], $result['report']['weights_sha256'])
            && $health['profile'] === $result['report']['profile'], 409,
            'Worker đã đổi model hoặc profile; vui lòng chạy lại.');

        return response()->json([
            'id' => 'public-demo',
            'status' => 'completed',
            'source_kind' => 'sample',
            'camera' => $sample['camera'],
            'report' => $result['report'],
            'evidence_data_url' => 'data:image/jpeg;base64,'.base64_encode($result['annotated_image']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function latest(Request $request): JsonResponse
    {
        $run = HelmetRun::where('owner', $this->owner($request))->latest('updated_at')->orderByDesc('id')->first();

        return response()->json(['run' => $run])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, HelmetWorker $worker): JsonResponse
    {
        $health = $worker->health();
        abort_unless($health['ready'], 503, $health['message']);
        $input = $request->validate([
            'source' => ['required', Rule::in(['sample', 'upload'])],
            'camera' => ['nullable', 'string', 'alpha_dash:ascii', 'max:40'],
            'file' => ['required_if:source,upload', 'prohibited_if:source,sample', 'file',
                'mimes:jpg,jpeg,png,webp', 'max:'.intdiv($health['max_upload_bytes'], 1024)],
        ]);

        if ($input['source'] === 'sample') {
            abort_unless($health['sample'], 422, 'Worker chưa có ảnh mẫu đã đăng ký.');
            $sample = config('helmet.sample');
            $path = $sample['path'];
            $name = basename($path);
            $camera = $sample['camera'];
            $expectedHash = $sample['sha256'];
        } else {
            $upload = $request->file('file');
            $path = $upload->getRealPath();
            $name = mb_substr(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 0, 200);
            $camera = $input['camera'] ?: 'HELMET-UPLOAD';
        }
        $imageHash = hash_file('sha256', $path);
        if (isset($expectedHash)) {
            abort_unless(hash_equals($expectedHash, $imageHash), 409, 'Ảnh mẫu không khớp bản đã đăng ký.');
        }
        $registeredSample = config('helmet.sample');
        $source = hash_equals((string) ($registeredSample['sha256'] ?? ''), $imageHash) ? 'sample' : 'upload';
        if ($source === 'sample') {
            $camera = $registeredSample['camera'];
        }

        return $this->record($request, $worker, $health, $path, $name, $camera, $source, $imageHash);
    }

    private function record(Request $request, HelmetWorker $worker, array $health, string $path, string $name,
        string $camera, string $source, string $imageHash): JsonResponse
    {
        $key = [
            'owner' => $this->owner($request),
            'image_sha256' => $imageHash,
            'weights_sha256' => $health['weights_sha256'],
            'profile' => $health['profile'],
            'camera' => $camera,
        ];
        $run = HelmetRun::firstOrCreate($key, [
            'filename' => $name,
            'source_kind' => $source,
            'status' => 'processing',
        ]);
        if (! $run->wasRecentlyCreated && $run->status === 'completed') {
            $run->touch();

            return response()->json($run->fresh());
        }
        if (! $run->wasRecentlyCreated && $run->status === 'processing') {
            return response()->json($run, 202);
        }
        $run->update([
            'camera' => $camera,
            'filename' => $name,
            'source_kind' => $source,
            'status' => 'processing',
            'error' => null,
            'report' => null,
        ]);

        try {
            $result = $worker->analyze($path, $name, $imageHash);
            abort_unless(hash_equals($run->weights_sha256, $result['report']['weights_sha256'])
                && $run->profile === $result['report']['profile'], 409, 'Worker đã đổi model hoặc profile; vui lòng gửi lại ảnh.');
            if (! Storage::disk('local')->put($run->folder().'/evidence.jpg', $result['annotated_image'])) {
                throw new \RuntimeException('Cannot store Helmet evidence.');
            }
            DB::transaction(function () use ($run, $result) {
                $run->update([
                    'status' => 'completed',
                    'report' => HelmetEventIngest::record($run, $result['report']),
                ]);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($run->folder());
            $run->update([
                'status' => 'failed',
                'error' => 'Không thể hoàn tất phân tích. Kiểm tra ảnh và worker rồi thử lại.',
            ]);
            throw $exception;
        }

        return response()->json($run->fresh());
    }

    public function show(Request $request, HelmetRun $run): JsonResponse
    {
        abort_unless($run->owner === $this->owner($request), 404);

        return response()->json($run)->header('Cache-Control', 'private, no-store');
    }

    public function evidence(Request $request, HelmetRun $run)
    {
        abort_unless($run->owner === $this->owner($request) && $run->status === 'completed', 404);
        $path = $run->folder().'/evidence.jpg';
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'no-helmet-evidence.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function owner(Request $request): string
    {
        return hash('sha256', 'operator:'.$request->user()->getAuthIdentifier());
    }

    private function registeredSample(): array
    {
        $sample = config('helmet.sample');
        abort_unless(is_array($sample) && is_file($sample['path'] ?? '') && is_readable($sample['path']), 404);
        $imageHash = hash_file('sha256', $sample['path']);
        abort_unless(is_string($imageHash) && hash_equals((string) ($sample['sha256'] ?? ''), $imageHash),
            409, 'Ảnh mẫu không khớp bản đã đăng ký.');

        return [$sample, $imageHash];
    }
}
