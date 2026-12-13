<?php

namespace App\Support;

use App\Http\Controllers\CctvController;

/**
 * Model-to-camera assignments from config/camera_models.php, joined with the live CCTV catalog.
 * A camera that is not in the catalog is dropped, so a stale id never reaches the browser or a worker.
 */
class CameraAssignments
{
    public const MODELS = ['accident', 'redlight', 'helmet', 'flood'];

    /** @return array<string, array{live: ?string, note: ?string, cameras: list<array>}> */
    public static function all(): array
    {
        $catalog = collect(app(CctvController::class)->catalog())->keyBy('id');
        $result = [];
        foreach (self::MODELS as $model) {
            $entry = (array) config("camera_models.$model", []);
            $cameras = [];
            foreach ((array) ($entry['cameras'] ?? []) as $assigned) {
                $row = $catalog->get($assigned['id'] ?? null);
                if ($row && ! isset($cameras[$row['id']])) {
                    $cameras[$row['id']] = $row + ['reason' => (string) ($assigned['reason'] ?? '')];
                }
            }
            $result[$model] = [
                'live' => in_array($entry['live'] ?? null, ['accident', 'redlight', 'helmet', 'flood'], true) ? $entry['live'] : null,
                'note' => isset($entry['note']) ? (string) $entry['note'] : null,
                'cameras' => array_values($cameras),
            ];
        }

        return $result;
    }

    /** Camera ids assigned to one model, as listed in the config (catalog membership not checked). */
    public static function idsFor(string $model): array
    {
        return array_values(array_filter(array_map(
            fn ($camera) => $camera['id'] ?? null,
            (array) config("camera_models.$model.cameras", [])
        ), 'is_string'));
    }

    /** @return array<string, list<string>> camera id => models that watch it */
    public static function modelsByCamera(): array
    {
        $map = [];
        foreach (self::MODELS as $model) {
            foreach (self::idsFor($model) as $id) {
                $map[$id][] = $model;
            }
        }

        return $map;
    }
}
