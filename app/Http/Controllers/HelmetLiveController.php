<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ProxiesLiveWorker;
use App\Models\HelmetRun;
use App\Services\HelmetEventIngest;
use App\Support\CameraAssignments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Background no-helmet detection on an assigned camera. The web only starts and stops the Helmet worker's live
 * session (ml/helmet_detection/live.py) and shows its status; the worker pushes an event back only after a head has
 * passed its four filters (configs/live.yaml), and that event goes to the history for operator review.
 * The stream address is always taken from the server's own catalog, never from the request.
 */
class HelmetLiveController extends Controller
{
    use ProxiesLiveWorker;

    private const STATES = ['idle', 'starting', 'running', 'stopped', 'error'];

    private function worker(int $timeout = 5): PendingRequest
    {
        $client = Http::baseUrl(rtrim((string) config('helmet.url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(2)->timeout($timeout);

        return config('helmet.token') ? $client->withToken(config('helmet.token')) : $client;
    }

    public function status(): JsonResponse
    {
        try {
            $response = $this->worker()->get('/live/status');
        } catch (ConnectionException) {
            return $this->offline();
        }
        if (! $response->successful()) {
            return $this->offline($response->status() === 401 ? $this->tokenRejectedMessage('HELMET_API_TOKEN') : null);
        }
        $data = (array) $response->json();
        $int = fn (string $key) => (int) ($data[$key] ?? 0);

        return response()->json(['data' => [
            'available' => true,
            'state' => in_array($data['state'] ?? '', self::STATES, true) ? $data['state'] : 'idle',
            'camera' => is_string($data['camera'] ?? null) ? $data['camera'] : null,
            'elapsed' => isset($data['elapsed']) ? (float) $data['elapsed'] : null,
            'step_ms' => isset($data['step_ms']) ? (int) $data['step_ms'] : null,
            'frames' => $int('frames'),
            'helmet' => $int('helmet'),
            'no_helmet_raw' => $int('no_helmet_raw'),
            'too_small' => $int('too_small'),
            'verified' => $int('verified'),
            'events' => $int('events'),
            'push_failed' => $int('push_failed'),
            'has_preview' => (bool) ($data['has_preview'] ?? false),
            'last_event' => is_array($data['last_event'] ?? null) ? [
                't' => (float) ($data['last_event']['t'] ?? 0),
                'confidence' => (float) ($data['last_event']['confidence'] ?? 0),
            ] : null,
            'message' => is_string($data['message'] ?? null) ? mb_substr($data['message'], 0, 200) : '',
        ]]);
    }

    public function frame()
    {
        try {
            $response = $this->worker()->get('/live/frame');
        } catch (ConnectionException) {
            abort(503);
        }
        $body = $response->body();
        abort_unless($response->successful() && strlen($body) <= 4 * 1048576
            && (@getimagesizefromstring($body)[2] ?? null) === IMAGETYPE_JPEG, 404);

        return response($body, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function start(Request $request, CctvController $cctv): JsonResponse
    {
        $camera = $request->validate(['camera' => 'required|string|alpha_dash:ascii|max:40'])['camera'];
        if (! in_array($camera, CameraAssignments::idsFor('helmet'), true)) {
            return response()->json(['message' => 'Camera này chưa được gắn model Mũ bảo hiểm (config/camera_models.php).'], 422);
        }
        $row = collect($cctv->catalog())->firstWhere('id', $camera);
        if (! $row) {
            return response()->json(['message' => 'Không tìm thấy camera.'], 404);
        }
        // Heads are small on these wide views: take up to 1080p rather than the 720p used for the other models.
        [$url, $error] = $cctv->streamUrlFor($row, 1080);
        if (! $url) {
            return response()->json(['message' => $error ?: 'Không lấy được luồng camera.'], 502);
        }

        try {
            $response = $this->worker(15)->post('/live/start', ['camera' => $camera, 'url' => $url]);
        } catch (ConnectionException) {
            return $this->offline();
        }
        if ($response->status() === 409) {
            return response()->json(['message' => 'Worker đang chạy camera '.($response->json('detail.camera') ?? 'khác').'. Hãy dừng trước.'], 409);
        }
        if (! $response->successful()) {
            return $this->liveStartFailure($response, 'HELMET_API_TOKEN');
        }

        return response()->json(['data' => ['camera' => $camera]], 202);
    }

    public function stop(): JsonResponse
    {
        return $this->forwardWorkerStop(
            $this->worker(15),
            '/live/stop',
            'HELMET_API_TOKEN',
            'Không kết nối được worker Helmet. Chạy scripts/run-helmet-worker.ps1 trước.',
            fn ($response) => in_array($response->json('state'), ['stopped', 'idle', 'ended', 'error'], true),
            ['state' => 'stopped'],
        );
    }

    /** A confirmed no-helmet head from the worker: stored like an analysed image, with one candidate, for review. */
    public function ingest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'camera' => 'required|string|alpha_dash:ascii|max:40',
            'worker_event_id' => 'required|string|regex:/^[A-Za-z0-9_-]{1,80}$/',
            'weights_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
            'profile' => 'required|string|regex:/^[a-zA-Z0-9_.-]{1,100}$/',
            't' => 'required|numeric|min:0',
            'image_width' => 'required|integer|min:1|max:20000',
            'image_height' => 'required|integer|min:1|max:20000',
            'confidence' => 'required|numeric|between:0,1',
            'verify_confidence' => 'required|numeric|between:0,1',
            'hits' => 'required|integer|min:1|max:100',
            'window' => 'required|integer|min:1|max:100',
            'xyxy' => 'required|array|size:4',
            'xyxy.*' => 'required|numeric|min:0|max:20000',
            'evidence_image' => 'required|string|max:10485760',
        ]);
        if (! in_array($data['camera'], CameraAssignments::idsFor('helmet'), true)) {
            return response()->json(['message' => 'Camera chưa được gắn model Mũ bảo hiểm.'], 422);
        }
        [$x1, $y1, $x2, $y2] = $data['xyxy'];
        $image = base64_decode($data['evidence_image'], true);
        $info = $image === false ? false : @getimagesizefromstring($image);
        if ($x1 >= $x2 || $y1 >= $y2 || $x2 > $data['image_width'] || $y2 > $data['image_height']
            || ! $info || $info[2] !== IMAGETYPE_JPEG || strlen($image) > 8 * 1048576) {
            return response()->json(['message' => 'Sự kiện không hợp lệ.'], 422);
        }

        $digest = hash('sha256', $image);
        $run = HelmetRun::firstOrCreate([
            'owner' => hash('sha256', 'helmet-live-worker'),
            'image_sha256' => $digest,
            'weights_sha256' => $data['weights_sha256'],
            'profile' => $data['profile'],
            'camera' => $data['camera'],
        ], ['filename' => $data['worker_event_id'].'.jpg', 'source_kind' => 'live', 'status' => 'processing']);
        if ($run->status === 'completed') {
            return response()->json(['data' => ['run' => $run->id]]);
        }
        Storage::disk('local')->put($run->folder().'/evidence.jpg', $image);
        $report = [
            'status' => 'completed',
            'image_sha256' => $digest,
            'weights_sha256' => $data['weights_sha256'],
            'profile' => $data['profile'],
            'image_width' => $data['image_width'],
            'image_height' => $data['image_height'],
            'annotated_width' => $info[0],
            'annotated_height' => $info[1],
            'elapsed_ms' => 0,
            'stream_time_sec' => (float) $data['t'],
            'helmet_count' => 0,
            'no_helmet_count' => 1,
            'detections' => [[
                'class_id' => 1,
                'class_name' => 'no_helmet',
                'confidence' => (float) $data['verify_confidence'],
                'first_pass_confidence' => (float) $data['confidence'],
                'hits' => $data['hits'],
                'window' => $data['window'],
                'xyxy' => array_map('floatval', $data['xyxy']),
                'event_id' => 'no-helmet-live-'.substr(hash('sha256', $data['worker_event_id']), 0, 12),
            ]],
        ];
        DB::transaction(fn () => $run->update(['status' => 'completed', 'report' => HelmetEventIngest::record($run, $report)]), 3);

        return response()->json(['data' => ['run' => $run->id]], 201);
    }

    private function offline(?string $message = null): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'state' => 'idle',
            'message' => $message ?? 'Không kết nối được worker Helmet. Chạy scripts/run-helmet-worker.ps1 trước.']]);
    }
}
