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
 * Starts and stops the flood model (CLIP zero-shot) on one catalog camera. The web never runs a model: it asks the AI live
 * worker (ml/flood/live_worker.py) to pull the stream; confirmed flood episodes come back through
 * POST /api/v1/flood/events. The stream address is always taken from the server's own catalog, never from the request.
 */
class FloodLiveController extends Controller
{
    use ProxiesLiveWorker;

    private function worker(): PendingRequest
    {
        $client = Http::baseUrl(rtrim((string) config('flood.worker_url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(2)->timeout(5);

        return config('flood.api_token') ? $client->withToken(config('flood.api_token')) : $client;
    }

    public function status(): JsonResponse
    {
        try {
            $response = $this->worker()->get('/status');
        } catch (ConnectionException) {
            return $this->offline();
        }
        if (! $response->successful()) {
            return $this->offline($response->status() === 401 ? $this->tokenRejectedMessage('FLOOD_API_TOKEN') : null);
        }
        $data = (array) $response->json();

        return response()->json(['data' => [
            'available' => true,
            'state' => in_array($data['state'] ?? '', ['idle', 'starting', 'running', 'ended', 'error', 'stopped'], true) ? $data['state'] : 'idle',
            'camera' => is_string($data['camera'] ?? null) ? $data['camera'] : null,
            'elapsed' => isset($data['elapsed']) ? (float) $data['elapsed'] : null,
            't' => isset($data['t']) ? (float) $data['t'] : null,
            'p' => isset($data['p']) ? (float) $data['p'] : null,
            'max_p' => isset($data['max_p']) ? (float) $data['max_p'] : null,
            'threshold' => isset($data['threshold']) ? (float) $data['threshold'] : null,
            'every' => isset($data['every']) ? (float) $data['every'] : null,
            'open_k' => isset($data['open_k']) ? (int) $data['open_k'] : null,
            'open_n' => isset($data['open_n']) ? (int) $data['open_n'] : null,
            'samples' => (int) ($data['samples'] ?? 0),
            'flooded' => (int) ($data['flooded'] ?? 0),
            'recent' => collect(is_array($data['recent'] ?? null) ? $data['recent'] : [])->take(-30)
                ->filter(fn ($row) => is_array($row) && count($row) === 2 && is_numeric($row[0]) && is_numeric($row[1]))
                ->map(fn ($row) => [(float) $row[0], (float) $row[1]])->values(),
            'episode' => is_array($data['episode'] ?? null),
            'alarms' => (int) ($data['alarms'] ?? 0),
            'step_ms' => isset($data['step_ms']) ? (int) $data['step_ms'] : null,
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
        if (! in_array($camera['id'], CameraAssignments::idsFor('flood'), true)) {
            return response()->json(['message' => 'Camera này chưa được gắn model Ngập lụt (config/camera_models.php).'], 422);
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
            return $this->liveStartFailure($response, 'FLOOD_API_TOKEN');
        }

        return response()->json(['data' => ['camera' => $camera['id']]], 202);
    }

    public function stop(): JsonResponse
    {
        return $this->forwardWorkerStop(
            $this->worker(),
            '/stop',
            'FLOOD_API_TOKEN',
            'Không kết nối được worker Ngập lụt. Chạy scripts\\run-flood-worker.ps1 trong repo web.',
            fn ($response) => $response->json('ok') === true,
        );
    }

    private function offline(?string $message = null): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'state' => 'offline', 'message' => $message ?? 'Chưa kết nối được worker Ngập lụt. Chạy scripts\\run-flood-worker.ps1 trong repo web.']], 200);
    }
}
