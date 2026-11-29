<?php

namespace App\Services;

use App\Models\RedlightRun;
use Illuminate\Support\Facades\DB;

class RedlightEventIngest
{
    /** Called inside the run-completion transaction, after evidence has been checked. */
    public static function record(RedlightRun $run, array $report): array
    {
        if (! in_array($run->source_kind, ['sample', 'upload'], true)) {
            return $report;
        }
        $now = now();
        $rows = [];
        foreach ($report['events'] as $index => $event) {
            // Yellow candidates can appear in experimental worker reports; they are not red-light alerts.
            if ($event['light_state'] !== 'red') {
                continue;
            }
            // Track/frame IDs restart in each clip. Never use a session, run UUID or wall clock as the identity.
            $id = hash('sha256', implode("\0", [$event['type'], $run->video_sha256, $report['camera_id'], $event['event_id']]));
            $report['events'][$index]['traffic_event_id'] = $id;
            $rows[] = [
                'id' => $id, 'event_type' => $event['type'], 'worker_event_id' => $event['event_id'],
                'camera' => $report['camera_id'], 'approach' => $event['approach_id'], 'source_kind' => $run->source_kind,
                'video_time_ms' => (int) round($event['t'] * 1000), 'vehicle_class' => $event['vehicle_class'],
                'vehicle_confidence' => $event['vehicle_conf'], 'run_id' => $run->id, 'evidence_index' => $index,
                'status' => 'suspected', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 50) as $batch) {
            // A replay is a no-op even if another operator has already reviewed the first result.
            DB::table('traffic_events')->upsert($batch, ['id'], ['id']);
        }
        return $report;
    }
}
