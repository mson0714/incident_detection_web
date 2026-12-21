<?php

namespace App\Http\Controllers;

use App\Models\TrafficEvent;
use App\Services\TelegramAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Flood episodes confirmed by the live worker (CLIP zero-shot + k-of-n rule). Stored with the other traffic events so they
 * share the review page and history, and shown as a popup until an operator marks them seen (same flow as accidents).
 */
class FloodEventController extends Controller
{
    private const TYPE = 'flood';

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'worker_event_id' => 'required|string|max:200',
            'camera' => 'required|string|max:200',
            'source_kind' => 'required|in:sample,upload,live',
            'timestamp_start' => 'required|numeric|min:0|max:604800',
            'incident_score' => 'required|numeric|between:0,1',
            'flood_level' => 'sometimes|string|max:40',
            'rule' => 'sometimes|array',
            'rule.threshold' => 'sometimes|numeric|between:0,1',
            'rule.open_k' => 'sometimes|integer|min:1|max:100',
            'rule.open_n' => 'sometimes|integer|min:1|max:100',
            'rule.every_sec' => 'sometimes|numeric|min:0',
            'rule.confirm_t' => 'sometimes|numeric|min:0',
            'rule.recent_p' => 'sometimes|array|max:100',
            'rule.recent_p.*' => 'numeric|between:0,1',
            'rule.model' => 'sometimes|string|max:100',
            'evidence' => 'sometimes|file|mimetypes:image/jpeg|max:'.config('flood.max_evidence_kb'),
        ]);
        return $this->save($data, $request->file('evidence'));
    }

    /**
     * An operator replays a flood video-test clip (see AccidentController::storeSample): the second the stored result raised the
     * alarm is saved as a "Clip mẫu" event with a frame as evidence, so it reaches the history, the review page and Telegram.
     */
    public function storeSample(Request $request): JsonResponse
    {
        $d = $request->validate([
            'clip' => ['required', 'regex:/^[A-Za-z0-9_-]{1,60}$/'],
            'run' => ['required', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
            'alarm_index' => 'required|integer|between:0,50',
            't' => 'required|numeric|min:0|max:604800',
            'first_hit' => 'required|numeric|min:0|lte:t',
            'score' => 'required|numeric|between:0,1',
            'rule' => 'sometimes|array',
            'rule.threshold' => 'sometimes|numeric|between:0,1',
            'rule.open_k' => 'sometimes|integer|min:1|max:100',
            'rule.open_n' => 'sometimes|integer|min:1|max:100',
            'rule.every_sec' => 'sometimes|numeric|min:0',
            'rule.model' => 'sometimes|string|max:100',
            'evidence' => 'sometimes|file|mimetypes:image/jpeg|max:'.config('flood.max_evidence_kb'),
        ]);

        return $this->save([
            'worker_event_id' => 'sample:'.$d['clip'].':'.$d['run'].':'.$d['alarm_index'],
            'camera' => $d['clip'], 'source_kind' => 'sample',
            'timestamp_start' => $d['first_hit'], 'incident_score' => $d['score'],
            'rule' => array_merge($d['rule'] ?? [], ['reason' => 'video_test', 'confirm_t' => (float) $d['t']]),
        ], $request->file('evidence'));
    }

    /** Stores one episode (idempotent per camera + worker_event_id) and sends it to Telegram once the response has gone out. */
    private function save(array $data, ?UploadedFile $evidence): JsonResponse
    {
        $rule = $data['rule'] ?? [];
        $json = json_encode(array_filter([
            'timestamp_start' => (float) $data['timestamp_start'],
            'flood_level' => $data['flood_level'] ?? null,
            'rule' => $rule ?: null,
        ], fn ($value) => $value !== null), JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 8000) {
            return response()->json(['message' => 'Event details are too large.'], 422);
        }

        $id = hash('sha256', implode("\0", [self::TYPE, $data['camera'], $data['worker_event_id']]));
        if (TrafficEvent::whereKey($id)->exists()) {
            return response()->json(['id' => $id, 'created' => false]);
        }
        if ($evidence) {
            Storage::disk('local')->putFileAs('flood/'.$id, $evidence, 'evidence.jpg');
        }
        $confirm = (float) ($rule['confirm_t'] ?? $data['timestamp_start']);
        $now = now();
        DB::table('traffic_events')->insertOrIgnore([
            'id' => $id, 'event_type' => self::TYPE, 'worker_event_id' => $data['worker_event_id'],
            'camera' => $data['camera'], 'approach' => 'scene', 'source_kind' => $data['source_kind'],
            'video_time_ms' => (int) round($confirm * 1000), 'vehicle_class' => 'scene',
            'vehicle_confidence' => $data['incident_score'], 'run_id' => null, 'helmet_run_id' => null,
            'evidence_index' => 0, 'status' => 'suspected', 'detail' => $json,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // After the response, so a slow or unreachable Telegram never delays the worker; failures are logged inside.
        dispatch(fn () => app(TelegramAlert::class)->sendForEvent($id))->afterResponse();

        return response()->json(['id' => $id, 'created' => true], 201);
    }

    /** Counts for the sidebar and the alerts the popup still has to show (not yet marked seen). */
    public function events(): JsonResponse
    {
        $all = TrafficEvent::where('event_type', self::TYPE);
        $columns = ['id', 'event_type', 'camera', 'status', 'source_kind', 'video_time_ms', 'vehicle_confidence', 'created_at', 'acknowledged_at'];

        return response()->json([
            'count' => (clone $all)->count(),
            'count_24h' => (clone $all)->where('created_at', '>=', now()->subDay())->count(),
            'pending' => (clone $all)->where('status', 'suspected')->count(),
            'events' => (clone $all)->latest('created_at')->orderByDesc('id')->limit(20)->get($columns),
            'unseen' => (clone $all)->whereNull('acknowledged_at')->where('status', 'suspected')
                ->oldest('created_at')->orderBy('id')->limit(5)->get($columns),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function seen(TrafficEvent $event): JsonResponse
    {
        abort_unless($event->event_type === self::TYPE, 404);
        TrafficEvent::whereKey($event->id)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);

        return response()->json(['id' => $event->id, 'seen' => true]);
    }
}
