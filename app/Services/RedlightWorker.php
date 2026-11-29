<?php

namespace App\Services;

use App\Models\RedlightRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class RedlightWorker
{
    private function client(): PendingRequest
    {
        $client = Http::baseUrl(rtrim(config('redlight.url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(3)->timeout(5);
        return config('redlight.token') ? $client->withToken(config('redlight.token')) : $client;
    }

    public function health(): array
    {
        try {
            $response = $this->client()->get('/health');
            $data = $response->successful() ? $response->json() : null;
        } catch (ConnectionException) {
            $data = null;
        }
        $cameras = array_values(array_filter((array) ($data['cameras'] ?? []),
            fn ($id) => is_string($id) && preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9._-]{0,99}$/D', $id)));
        $ready = ($data['ready'] ?? false) === true && $cameras
            && (empty($data['auth_required']) || filled(config('redlight.token')));
        $bytes = min(max(1, config('redlight.max_mb')) * 1048576, UploadedFile::getMaxFilesize(),
            (int) ($data['limits']['max_upload_bytes'] ?? PHP_INT_MAX));
        $samples = [];
        foreach ($cameras as $id) {
            $clip = config('redlight.samples')[$id] ?? null;
            if ($clip && is_file($clip[0]) && is_readable($clip[0]) && filesize($clip[0]) <= $bytes) {
                $samples[$id] = ['source' => $clip[2], 'note' => $clip[3]];
            }
        }
        return [
            'ready' => $ready,
            'message' => $ready ? 'Worker sẵn sàng' : ($data === null ? 'Không kết nối được worker Red Light.' : 'Kiểm tra model, token và cấu hình camera của worker.'),
            'cameras' => $cameras,
            'max_upload_bytes' => $bytes,
            'max_frames' => min(max(1, config('redlight.max_frames')), (int) ($data['limits']['max_frames'] ?? PHP_INT_MAX)),
            'sample_available' => $ready && isset($samples['silva_day_through']),
            'samples' => $samples,
            'profiles' => Arr::only($data['profiles'] ?? [], $cameras),
        ];
    }

    public function analyze(RedlightRun $run): array
    {
        $disk = Storage::disk('local');
        $stream = $disk->readStream($run->folder().'/input');
        if (! is_resource($stream)) {
            throw new RuntimeException('Input unavailable.');
        }
        try {
            $response = $this->client()->timeout(900)->attach('file', $stream, $run->filename)
                ->post('/analyze', ['camera' => $run->camera, 'max_frames' => (string) $run->max_frames]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if (! $response->successful()) {
            throw new RuntimeException('Worker /analyze HTTP '.$response->status());
        }
        $data = $response->json();
        $safeId = 'regex:/^[a-zA-Z0-9_][a-zA-Z0-9._-]{0,199}$/D';
        $rules = [
            'job_id' => ['required', $safeId], 'camera_id' => ['required', $safeId],
            'frames_processed' => 'required|integer|min:1|max:'.$run->max_frames,
            'frames_total' => 'required|integer', 'duration_s' => 'required|numeric|min:0',
            'violations' => 'required|integer|min:0', 'events' => 'present|array|list',
            'events.*.event_id' => ['required', 'distinct:strict', $safeId],
            'events.*.type' => 'required|in:red_light_violation',
            'events.*.camera_id' => 'required|same:camera_id',
            'events.*.vehicle_class' => 'required|string|max:80', 'events.*.approach_id' => ['required', $safeId],
            'events.*.frame_idx' => 'required|integer|min:0', 'events.*.t' => 'required|numeric|min:0',
            'events.*.light_state' => 'required|in:red,yellow',
            'events.*.vehicle_conf' => 'required|numeric|between:0,1', 'events.*.light_conf' => 'required|numeric|between:0,1',
            'events.*.evidence_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
        ];
        if (! is_array($data) || ($data['video_sha256'] ?? null) !== $run->video_sha256
            || Validator::make($data, $rules)->fails() || count($data['events']) !== $data['violations']) {
            throw new RuntimeException('Invalid worker report or input digest.');
        }
        $result = Arr::only($data, ['camera_id', 'frames_processed', 'frames_total', 'duration_s', 'violations']);
        $result['events'] = [];
        foreach ($data['events'] as $index => $event) {
            $name = $event['event_id'].'.jpg';
            if (($event['evidence_image'] ?? null) !== 'evidence/'.$name) {
                throw new RuntimeException('Invalid evidence reference.');
            }
            $image = $this->client()->timeout(15)->get('/evidence/'.$data['job_id'].'/'.$name);
            if (! $image->successful() || ! hash_equals($event['evidence_sha256'], hash('sha256', $image->body()))) {
                throw new RuntimeException('Evidence missing or digest mismatch.');
            }
            if (! $disk->put($run->folder().'/'.$index.'.jpg', $image->body())) {
                throw new RuntimeException('Cannot store evidence.');
            }
            $result['events'][] = Arr::only($event, ['event_id', 'type', 'vehicle_class', 'frame_idx', 't', 'approach_id',
                'light_state', 'light_conf', 'vehicle_conf', 'evidence_sha256']);
        }
        return $result;
    }
}
