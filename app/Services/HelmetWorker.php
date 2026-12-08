<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class HelmetWorker
{
    private function client(): PendingRequest
    {
        $client = Http::baseUrl(rtrim(config('helmet.url'), '/'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(3)->timeout(5);

        return config('helmet.token') ? $client->withToken(config('helmet.token')) : $client;
    }

    public function health(): array
    {
        try {
            $response = $this->client()->get('/health');
            $data = $response->successful() ? $response->json() : null;
        } catch (ConnectionException) {
            $data = null;
        }

        $classes = array_values((array) ($data['classes'] ?? []));
        $digest = is_string($data['weights_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $data['weights_sha256'])
            ? $data['weights_sha256'] : null;
        $profile = is_string($data['profile'] ?? null) && preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $data['profile'])
            ? $data['profile'] : null;
        $ready = ($data['ready'] ?? false) === true && $classes === ['helmet', 'no_helmet']
            && $digest && $profile && (empty($data['auth_required']) || filled(config('helmet.token')));
        $bytes = min(
            max(1, (int) config('helmet.max_mb')) * 1048576,
            UploadedFile::getMaxFilesize(),
            (int) ($data['limits']['max_upload_bytes'] ?? PHP_INT_MAX),
        );
        $sample = config('helmet.sample');
        $sampleReady = $ready && is_array($sample) && is_file($sample['path'] ?? '')
            && is_readable($sample['path']) && filesize($sample['path']) <= $bytes;

        return [
            'ready' => (bool) $ready,
            'message' => $ready ? 'Worker sẵn sàng' : ($data === null
                ? 'Không kết nối được worker No Helmet.'
                : 'Kiểm tra checkpoint hai lớp, token và cấu hình worker.'),
            'max_upload_bytes' => $bytes,
            'max_image_pixels' => min(20_000_000, (int) ($data['limits']['max_image_pixels'] ?? PHP_INT_MAX)),
            'profile' => $profile,
            'weights_sha256' => $digest,
            'sample' => $sampleReady ? Arr::only($sample, ['camera', 'source', 'note']) : null,
        ];
    }

    public function analyze(string $path, string $filename, string $imageSha256): array
    {
        $stream = fopen($path, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('Image input unavailable.');
        }
        try {
            $response = $this->client()->timeout(max(10, (int) config('helmet.timeout')))
                ->attach('file', $stream, $filename)->post('/analyze');
        } finally {
            fclose($stream);
        }
        if (! $response->successful()) {
            throw new RuntimeException('Worker /analyze HTTP '.$response->status());
        }

        $data = $response->json();
        $rules = [
            'status' => 'required|in:completed',
            'image_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
            'weights_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
            'annotated_sha256' => 'required|regex:/^[a-f0-9]{64}$/D',
            'profile' => 'required|string|regex:/^[a-zA-Z0-9_.-]+$/|max:100',
            'image_width' => 'required|integer|min:1|max:20000',
            'image_height' => 'required|integer|min:1|max:20000',
            'annotated_width' => 'required|integer|min:1|max:1440',
            'annotated_height' => 'required|integer|min:1|max:1440',
            'elapsed_ms' => 'required|numeric|min:0|max:3600000',
            'helmet_count' => 'required|integer|min:0|max:10000',
            'no_helmet_count' => 'required|integer|min:0|max:10000',
            'detections' => 'present|array|list|max:10000',
            'detections.*.class_id' => 'required|integer|in:0,1',
            'detections.*.class_name' => 'required|in:helmet,no_helmet',
            'detections.*.confidence' => 'required|numeric|between:0,1',
            'detections.*.xyxy' => 'required|array|size:4',
            'detections.*.xyxy.*' => 'required|numeric|min:0|max:20000',
            'annotated_image' => 'required|string|max:10485760',
        ];
        if (! is_array($data) || Validator::make($data, $rules)->fails()
            || ! hash_equals($imageSha256, (string) ($data['image_sha256'] ?? ''))) {
            throw new RuntimeException('Invalid Helmet worker report or input digest.');
        }
        foreach ($data['detections'] as $detection) {
            if (($detection['class_id'] === 0) !== ($detection['class_name'] === 'helmet')) {
                throw new RuntimeException('Invalid Helmet class mapping.');
            }
            [$x1, $y1, $x2, $y2] = $detection['xyxy'];
            if ($x1 >= $x2 || $y1 >= $y2 || $x2 > $data['image_width'] || $y2 > $data['image_height']) {
                throw new RuntimeException('Invalid Helmet bounding box.');
            }
        }
        $helmetCount = count(array_filter($data['detections'], fn ($item) => $item['class_name'] === 'helmet'));
        $noHelmetCount = count($data['detections']) - $helmetCount;
        if ($helmetCount !== $data['helmet_count'] || $noHelmetCount !== $data['no_helmet_count']) {
            throw new RuntimeException('Invalid Helmet detection counts.');
        }
        $image = base64_decode($data['annotated_image'], true);
        if ($image === false || strlen($image) > 8 * 1024 * 1024
            || ! hash_equals($data['annotated_sha256'], hash('sha256', $image))) {
            throw new RuntimeException('Invalid annotated Helmet image.');
        }
        $info = @getimagesizefromstring($image);
        if (($info[2] ?? null) !== IMAGETYPE_JPEG
            || $info[0] !== $data['annotated_width'] || $info[1] !== $data['annotated_height']) {
            throw new RuntimeException('Annotated Helmet image metadata mismatch.');
        }

        unset($data['annotated_image']);
        foreach ($data['detections'] as $index => &$detection) {
            $boxKey = implode(',', array_map(fn ($value) => number_format((float) $value, 3, '.', ''), $detection['xyxy']));
            $detection['event_id'] = sprintf('%s-%03d-%s', str_replace('_', '-', $detection['class_name']), $index + 1,
                substr(hash('sha256', $boxKey), 0, 12));
        }
        unset($detection);

        return ['report' => $data, 'annotated_image' => $image];
    }
}
