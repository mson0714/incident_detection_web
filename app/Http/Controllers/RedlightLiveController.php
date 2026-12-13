<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use App\Models\TrafficEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class RedlightLiveController extends Controller
{
    private function worker(string $method, string $path, array $data = []): array
    {
        $client = Http::baseUrl(rtrim(config('redlight.url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(2)->timeout(6);
        if (filled(config('redlight.token'))) {
            $client = $client->withToken(config('redlight.token'));
        }
        try {
            $r = $client->send($method, $path, [$method === 'GET' ? 'query' : 'json' => $data]);
        } catch (ConnectionException) {
            abort(503, 'Không kết nối được worker Red Light.');
        }
        if (! $r->successful()) {
            $detail = $r->json('detail');
            abort(in_array($r->status(), [404, 409, 422, 503]) ? $r->status() : 502,
                is_string($detail) ? $detail : 'Worker không chấp nhận yêu cầu live.');
        }
        return $r->json();
    }

    private const LINES = 'redlight-lines.json';

    /** Lines an operator saved per camera (storage/app/private/redlight-lines.json); they replace the worker's suggestion. */
    private function savedLines(): array
    {
        $disk = Storage::disk('local');

        return $disk->exists(self::LINES) ? (array) json_decode((string) $disk->get(self::LINES), true) : [];
    }

    public function cameras()
    {
        $cameras = $this->worker('GET', '/live/cameras');
        foreach ($this->savedLines() as $id => $line) {
            if (isset($cameras[$id]) && is_array($line['points'] ?? null)) {
                $cameras[$id]['points'] = $line['points'];
                $cameras[$id]['saved'] = ['at' => $line['at'] ?? null, 'by' => $line['by'] ?? null];
            }
        }

        return response()->json($cameras);
    }

    /** Calibrate once: keep the 5 points drawn on the live view as this camera's default until someone saves new ones. */
    public function saveLine(Request $request, string $camera)
    {
        $data = $request->validate(['points' => 'required|array|list|size:5',
            'points.*' => 'required|array|list|size:2', 'points.*.*' => 'required|numeric|between:0,1']);
        abort_unless(array_key_exists($camera, $this->worker('GET', '/live/cameras')), 404, 'Camera không có trong danh sách live của worker.');
        $lines = $this->savedLines();
        $lines[$camera] = [
            'points' => array_map(fn ($p) => [round((float) $p[0], 4), round((float) $p[1], 4)], $data['points']),
            'at' => now()->toIso8601String(),
            'by' => $request->user()->name,
        ];
        Storage::disk('local')->put(self::LINES, json_encode($lines, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return response()->json(['data' => ['camera' => $camera] + $lines[$camera]]);
    }

    public function open(Request $request)
    {
        $input = $request->validate(['camera' => 'required|string|alpha_dash:ascii|max:40']);
        $result = $this->worker('POST', '/live', $input);
        Cache::put('cctv-live:'.$result['id'], hash('sha256', $request->session()->getId()), now()->addMinutes(65));
        return response()->json($result, 201);
    }

    private function owned(Request $request, string $key): string
    {
        abort_unless(Cache::get('cctv-live:'.$key) === hash('sha256', $request->session()->getId()), 404);
        return '/live/'.$key;
    }

    public function frame(Request $request, string $key)
    {
        $path = $this->owned($request, $key);
        $data = $this->worker('GET', $path, [
            'after' => $request->integer('after', -1), 'seen' => $request->integer('seen', -1),
        ]);
        if (is_array($data['events'] ?? null) && is_string($data['camera'] ?? null)) {
            $this->record($key, $data['camera'], $data['events']);
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Red-light candidates of a live session go to the history like those of a clip, so an operator can review them
     * after the console is closed. The worker repeats its latest events on every poll; the id makes that a no-op.
     */
    private function record(string $key, string $camera, array $events): void
    {
        foreach ($events as $event) {
            if (! is_array($event) || ($event['light'] ?? 'red') !== 'red' || ! is_string($event['id'] ?? null)
                || ! is_string($event['image'] ?? null) || ! preg_match('/^[A-Za-z0-9_.:-]{1,120}$/', $event['id'])) {
                continue;
            }
            $id = hash('sha256', implode("\0", ['red_light_violation', 'live', $camera, $key, $event['id']]));
            if (TrafficEvent::whereKey($id)->exists()) {
                continue;
            }
            $image = base64_decode($event['image'], true);
            if ($image === false || strlen($image) > 4 * 1048576 || (@getimagesizefromstring($image)[2] ?? null) !== IMAGETYPE_JPEG) {
                continue;
            }
            Storage::disk('local')->put('redlight-live/'.$id.'.jpg', $image);
            DB::table('traffic_events')->insertOrIgnore([
                'id' => $id, 'event_type' => 'red_light_violation', 'worker_event_id' => mb_substr($event['id'], 0, 200),
                'camera' => mb_substr($camera, 0, 200), 'approach' => mb_substr((string) ($event['approach'] ?? 'live'), 0, 200),
                'source_kind' => 'live', 'video_time_ms' => (int) round(max(0, (float) ($event['t'] ?? 0)) * 1000),
                'vehicle_class' => mb_substr((string) ($event['vehicle'] ?? 'vehicle'), 0, 80),
                'vehicle_confidence' => min(1, max(0, (float) ($event['vehicle_conf'] ?? 0))),
                'run_id' => null, 'evidence_index' => 0, 'status' => 'suspected',
                'detail' => json_encode(['track' => $event['track'] ?? null, 'red_duration_s' => $event['red_duration_s'] ?? null]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function arm(Request $request, string $key)
    {
        $path = $this->owned($request, $key);
        $data = $request->validate(['points' => 'required|array|list|size:5',
            'points.*' => 'required|array|list|size:2', 'points.*.*' => 'required|numeric|between:0,1']);
        return response()->json($this->worker('POST', $path.'/arm', $data));
    }

    public function stop(Request $request, string $key)
    {
        $result = $this->worker('DELETE', $this->owned($request, $key));
        Cache::forget('cctv-live:'.$key);
        return response()->json($result);
    }
}
