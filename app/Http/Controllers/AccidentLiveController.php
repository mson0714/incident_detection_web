<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ProxiesLiveWorker;
use App\Support\CameraAssignments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Starts and stops the accident model on one catalog camera. The web never runs a model: it asks the AI live worker
 * (ml/accident/live_worker.py) to pull the stream; confirmed accidents come back through POST /api/v1/accident/events.
 * The stream address is always taken from the server's own catalog, never from the request.
 */
class AccidentLiveController extends Controller
{
    use ProxiesLiveWorker;

    private function worker(): PendingRequest
    {
        $client = Http::baseUrl(rtrim((string) config('accident.worker_url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(2)->timeout(5);

        return config('accident.api_token') ? $client->withToken(config('accident.api_token')) : $client;
    }

    public function status(): JsonResponse
    {
        try {
            $response = $this->worker()->get('/status');
        } catch (ConnectionException) {
            return $this->offline();
        }
        if (! $response->successful()) {
            return $this->offline($response->status() === 401 ? $this->tokenRejectedMessage('ACCIDENT_API_TOKEN') : null);
        }
        $data = (array) $response->json();

        return response()->json(['data' => [
            'available' => true,
            'state' => in_array($data['state'] ?? '', ['idle', 'starting', 'running', 'ended', 'error', 'stopped'], true) ? $data['state'] : 'idle',
            'camera' => is_string($data['camera'] ?? null) ? $data['camera'] : null,
            'elapsed' => isset($data['elapsed']) ? (float) $data['elapsed'] : null,
            't' => isset($data['t']) ? (float) $data['t'] : null,
            'max_p' => isset($data['max_p']) ? (float) $data['max_p'] : null,
            'alarms' => (int) ($data['alarms'] ?? 0),
            'step_ms' => isset($data['step_ms']) ? (int) $data['step_ms'] : null,
            'tiles' => isset($data['tiles']) ? (int) $data['tiles'] : null,
            'tiles_scored' => isset($data['tiles_scored']) ? (int) $data['tiles_scored'] : null,
            'message' => is_string($data['message'] ?? null) ? mb_substr($data['message'], 0, 200) : '',
        ]]);
    }

    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate(['camera' => 'required|string|alpha_dash:ascii|max:40']);
        $camera = collect(app(CctvController::class)->catalog())->firstWhere('id', $validated['camera']);
        if (! $camera) {
            return response()->json(['message' => 'Không tìm thấy camera.'], 404);
        }
        if (! in_array($camera['id'], CameraAssignments::idsFor('accident'), true)) {
            return response()->json(['message' => 'Camera này chưa được gắn model Tai nạn (config/camera_models.php).'], 422);
        }
        if (($camera['playback'] ?? '') !== 'hls') {
            return response()->json(['message' => 'Camera YouTube chưa chạy được model; hãy chọn camera Seattle SDOT hoặc DelDOT.'], 422);
        }

        try {
            $response = $this->worker()->post('/start', ['camera' => $camera['id'], 'stream_url' => $camera['stream_url']]);
        } catch (ConnectionException) {
            return $this->offline();
        }
        if ($response->status() === 409) {
            return response()->json(['message' => 'Worker đang theo dõi camera '.($response->json('camera') ?? 'khác').'. Hãy dừng trước.'], 409);
        }
        if (! $response->successful()) {
            return $this->liveStartFailure($response, 'ACCIDENT_API_TOKEN');
        }

        return response()->json(['data' => ['camera' => $camera['id']]], 202);
    }

    public function stop(): JsonResponse
    {
        return $this->forwardWorkerStop(
            $this->worker(),
            '/stop',
            'ACCIDENT_API_TOKEN',
            'Không kết nối được worker Tai nạn. Chạy scripts\\run-accident-worker.ps1 trong repo web.',
            fn ($response) => $response->json('ok') === true,
        );
    }

    private function offline(?string $message = null): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'state' => 'offline', 'message' => $message ?? 'Chưa kết nối được worker Tai nạn. Chạy scripts\\run-accident-worker.ps1 trong repo web.']], 200);
    }
}
