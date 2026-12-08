<?php

namespace App\Services;

use App\Models\HelmetRun;
use Illuminate\Support\Facades\DB;

class HelmetEventIngest
{
    /** Persist only no-helmet candidates after the annotated image is verified and stored. */
    public static function record(HelmetRun $run, array $report): array
    {
        $now = now();
        $rows = [];
        foreach ($report['detections'] as $index => $detection) {
            if ($detection['class_name'] !== 'no_helmet') {
                continue;
            }
            $id = hash('sha256', implode("\0", [
                'no_helmet', $run->image_sha256, $report['weights_sha256'], $run->camera, $detection['event_id'],
            ]));
            $report['detections'][$index]['traffic_event_id'] = $id;
            $rows[] = [
                'id' => $id,
                'event_type' => 'no_helmet',
                'worker_event_id' => $detection['event_id'],
                'camera' => $run->camera,
                'approach' => 'head_roi',
                'source_kind' => $run->source_kind,
                'video_time_ms' => 0,
                'vehicle_class' => 'head',
                'vehicle_confidence' => $detection['confidence'],
                'run_id' => null,
                'helmet_run_id' => $run->id,
                'evidence_index' => $index,
                'status' => 'suspected',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 50) as $batch) {
            DB::table('traffic_events')->upsert($batch, ['id'], ['id']);
        }

        return $report;
    }
}
