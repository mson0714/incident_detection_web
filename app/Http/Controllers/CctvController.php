<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class CctvController extends Controller
{
    /** Public HLS origins the catalog may point at. Anything else is dropped at load time. */
    public const HLS_HOSTS = ['video.deldot.gov', '61e0c5d388c2e.streamlock.net'];

    /** Catalog regions that belong to Vietnam; every other region is an international public stream. */
    public const VIETNAM_REGIONS = ['Bình Dương', 'Hà Nội', 'TP. Hồ Chí Minh'];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:6|max:48',
            'q' => 'nullable|string|max:120',
            'region' => 'nullable|string|max:80',
            'feed' => 'nullable|in:video,snapshot',
            'scope' => 'nullable|in:vn,intl',
        ]);

        $rows = $this->catalog();

        $query = Str::lower(Str::ascii(trim((string) ($validated['q'] ?? '')), 'vi'));
        $region = trim((string) ($validated['region'] ?? ''));
        $feed = (string) ($validated['feed'] ?? '');
        $scope = (string) ($validated['scope'] ?? '');
        $inScope = fn (array $row): bool => $scope === ''
            || (in_array($row['region'], self::VIETNAM_REGIONS, true) === ($scope === 'vn'));
        $filtered = array_values(array_filter($rows, function (array $row) use ($query, $region, $feed, $inScope): bool {
            $haystack = Str::lower(Str::ascii($row['name'].' '.$row['region'].' '.$row['id'].' '.$row['source'], 'vi'));
            return $inScope($row)
                && ($query === '' || str_contains($haystack, $query))
                && ($region === '' || $row['region'] === $region)
                && ($feed === '' || $row['feed'] === $feed);
        }));

        $regions = array_values(array_unique(array_column(array_filter($rows, $inScope), 'region')));
        sort($regions);
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 24);
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        return response()->json([
            'data' => array_slice($filtered, ($page - 1) * $perPage, $perPage),
            'meta' => [
                'total' => $total,
                'catalog_total' => count($rows),
                'video_total' => count(array_filter($rows, fn (array $row) => $row['feed'] === 'video')),
                'vietnam_total' => count(array_filter($rows, fn (array $row) => in_array($row['region'], self::VIETNAM_REGIONS, true))),
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'catalog_updated_at' => config('cctv.catalog_updated_at'),
                'source' => 'OpenCCTV public camera index + public HLS traffic cameras',
            ],
            'regions' => $regions,
        ]);
    }

    public function playback(Request $request, string $id)
    {
        $camera = collect($this->catalog())->firstWhere('id', $id);
        abort_unless($camera, 404, 'Camera not found');

        return match ($camera['playback']) {
            'hls' => response()->json(['data' => $this->hlsPlayback($camera)]),
            'youtube' => response()->json(['data' => $this->youtubePlayback($camera, $request->boolean('resolve'))]),
            default => $this->snapshotPlayback($camera),
        };
    }

    /** Public HLS playlist: the browser plays it directly (the origins send CORS headers), nothing is proxied. */
    private function hlsPlayback(array $camera): array
    {
        return [
            'type' => 'hls',
            'stream_url' => $camera['stream_url'],
            'bitrate_kbps' => $camera['bitrate_kbps'],
            'resolution' => $camera['resolution'],
            'latency_seconds' => 15,
            'source' => $camera['source'],
            'page_url' => $camera['page_url'],
            'notes' => $camera['notes'],
        ];
    }

    /**
     * YouTube live: the browser uses the official embed. The raw HLS playlist (for the AI service, which
     * reads it with OpenCV/ffmpeg) is resolved with yt-dlp only when asked for, and cached below its ~6 h lifetime.
     */
    private function youtubePlayback(array $camera, bool $resolve): array
    {
        $data = [
            'type' => 'youtube',
            'video_id' => $camera['id'],
            'embed_url' => 'https://www.youtube-nocookie.com/embed/'.$camera['id'].'?autoplay=1&mute=1&playsinline=1&rel=0',
            'watch_url' => 'https://www.youtube.com/watch?v='.$camera['id'],
            'hls_url' => null,
            'hls_error' => null,
            'source' => $camera['source'],
            'page_url' => $camera['page_url'],
            'notes' => $camera['notes'],
        ];
        if (! $resolve) {
            return $data;
        }

        $binary = config('cctv.yt_dlp_path');
        if (! $binary) {
            $data['hls_error'] = 'yt-dlp chưa được cấu hình trên máy chủ (CCTV_YT_DLP_PATH).';

            return $data;
        }

        $cached = Cache::get('cctv:youtube-hls:v1:'.$camera['id']);
        if ($cached) {
            $data['hls_url'] = $cached;

            return $data;
        }

        try {
            $result = Process::timeout(90)->env($this->childEnvironment())->run([
                $binary, '-g', '-f', 'bv*[height<=720]', '--no-warnings', '--no-playlist', $data['watch_url'],
            ]);
        } catch (\Throwable $exception) {
            $data['hls_error'] = 'Không chạy được yt-dlp.';

            return $data;
        }

        $url = trim((string) strtok(trim($result->output()), "\r\n"));
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! $result->successful()) {
            $stderr = $result->errorOutput();
            Log::warning('cctv: yt-dlp failed', ['camera' => $camera['id'], 'exit' => $result->exitCode(), 'stderr' => Str::limit($stderr, 500)]);
            $data['hls_error'] = preg_match('/not recognized|not found|No such file|cannot find/i', $stderr) || in_array($result->exitCode(), [127, 9009], true)
                ? 'Máy chủ không tìm thấy yt-dlp; đặt CCTV_YT_DLP_PATH tới file thực thi.'
                : 'Luồng YouTube hiện không truy cập được.';

            return $data;
        }
        if (! str_starts_with($url, 'https://') || ! preg_match('/(^|\.)googlevideo\.com$/', $host) || ! str_contains($url, 'm3u8')) {
            $data['hls_error'] = 'yt-dlp không trả về playlist HLS hợp lệ.';

            return $data;
        }

        Cache::put('cctv:youtube-hls:v1:'.$camera['id'], $url, 4 * 3600);
        $data['hls_url'] = $url;

        return $data;
    }

    /**
     * `php artisan serve` may run with a trimmed environment; without SYSTEMROOT Python aborts on Windows
     * ("_Py_HashRandomization_Init: failed to get random numbers"), so make sure yt-dlp sees the basics.
     */
    private function childEnvironment(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }
        $env = [];
        foreach (['SYSTEMROOT' => 'C:\\Windows', 'TEMP' => sys_get_temp_dir(), 'TMP' => sys_get_temp_dir()] as $name => $default) {
            $env[$name] = getenv($name) ?: $default;
        }

        return $env;
    }

    private function snapshotPlayback(array $camera)
    {
        // Resolve only a selected catalog page. Never proxy images, signed feeds or arbitrary URLs.
        try {
            $data = Cache::remember('cctv:public-image:v1:'.sha1($camera['page_url']), 21600, function () use ($camera) {
                $page = Http::connectTimeout(4)->timeout(8)->withoutRedirecting()->get($camera['page_url']);
                abort_unless($page->successful(), 502, 'Camera source is unavailable');
                $html = html_entity_decode($page->body(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $url = null;
                if (preg_match('~href=["\'](https://giaothong\.hochiminhcity\.gov\.vn/render/ImageHandler\.ashx\?id=[a-f0-9]{24})["\']~i', $html, $match)) {
                    $url = $match[1];
                }

                return [
                    'type' => $url ? 'snapshot' : 'external_only',
                    'image_url' => $url,
                    'refresh_seconds' => 20,
                    'source' => $url ? 'Cổng thông tin giao thông TP.HCM' : 'OpenCCTV',
                    'page_url' => $camera['page_url'],
                ];
            });
        } catch (\Illuminate\Http\Client\ConnectionException $exception) {
            return response()->json(['message' => 'Camera source timed out'], 504);
        }

        return response()->json(['data' => $data]);
    }

    /** Live video cameras first (they are the ones the AI modules can use), then the OpenCCTV snapshot pages. */
    private function catalog(): array
    {
        return array_merge($this->liveCatalog(), $this->openCctvCatalog());
    }

    private function openCctvCatalog(): array
    {
        $path = config('cctv.catalog_path');
        if (! is_readable($path)) {
            abort(503, 'CCTV catalog is unavailable');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            abort(503, 'CCTV catalog is unavailable');
        }
        $headers = fgetcsv($handle, 0, ',', '"', '');
        if ($headers) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        if (! $headers || ! in_array('name', $headers, true) || ! in_array('page_url', $headers, true)) {
            fclose($handle);
            abort(503, 'CCTV catalog is invalid');
        }

        $rows = [];
        while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (count($values) !== count($headers)) continue;
            $row = array_combine($headers, $values);
            $url = trim($row['page_url']);
            $name = trim($row['name']);
            // Catalog entries are outbound links, never arbitrary URLs for a server-side proxy.
            if ($name === '' || ! preg_match('#^https://opencctv\.org/cameras/vietnam/(?:[a-z0-9-]+/)+[a-z0-9-]+-([0-9]+)$#D', $url, $match)) continue;
            $rows[$url] = [
                'id' => $match[1],
                'name' => $name,
                'region' => $this->regionFromUrl($url),
                'source' => 'OpenCCTV',
                'feed' => 'snapshot',
                'page_url' => $url,
                'playback' => 'resolve_on_select',
                'status' => 'unverified',
            ];
        }
        fclose($handle);

        return array_values($rows);
    }

    /**
     * Optional second catalog of public live video cameras (HLS playlists on whitelisted origins, YouTube live ids).
     * The file is trusted only as far as this validation goes: unknown hosts, http, query strings and odd ids are dropped.
     */
    private function liveCatalog(): array
    {
        $path = config('cctv.live_catalog_path');
        if (! $path || ! is_readable($path)) {
            return [];
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }
        $headers = fgetcsv($handle, 0, ',', '"', '');
        if ($headers) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        $required = ['source', 'id', 'name', 'region', 'stream_type', 'stream_url', 'page_url'];
        if (! $headers || array_diff($required, $headers)) {
            fclose($handle);

            return [];
        }

        $rows = [];
        while (($values = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if (count($values) !== count($headers)) continue;
            $row = array_map('trim', array_combine($headers, $values));
            if ($row['name'] === '' || $row['source'] === '' || isset($rows[$row['id']])) continue;
            if (! preg_match('/^https:\/\/[a-z0-9.-]+\.[a-z]{2,}(\/[^\s"\'<>]*)?$/i', $row['page_url'])) continue;

            $entry = match ($row['stream_type']) {
                'hls' => $this->hlsEntry($row),
                'youtube' => $this->youtubeEntry($row),
                default => null,
            };
            if ($entry) {
                $rows[$row['id']] = $entry;
            }
        }
        fclose($handle);

        return array_values($rows);
    }

    private function hlsEntry(array $row): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $row['id'])) return null;
        $parts = parse_url($row['stream_url']);
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) return null;
        if (! in_array($parts['host'] ?? '', self::HLS_HOSTS, true)) return null;
        if (isset($parts['port']) && $parts['port'] !== 443) return null;
        if (! preg_match('#^/[A-Za-z0-9_./-]+\.m3u8$#D', $parts['path'] ?? '')) return null;

        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'region' => $row['region'],
            'source' => $row['source'],
            'feed' => 'video',
            'page_url' => $row['page_url'],
            'stream_url' => 'https://'.$parts['host'].$parts['path'],
            'bitrate_kbps' => ctype_digit($row['bitrate_kbps'] ?? '') ? (int) $row['bitrate_kbps'] : null,
            'resolution' => preg_match('/^\d{2,4}x\d{2,4}$/D', $row['resolution'] ?? '') ? $row['resolution'] : null,
            'playback' => 'hls',
            'status' => 'public_live',
            'notes' => $row['notes'] ?? '',
        ];
    }

    private function youtubeEntry(array $row): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]{11}$/D', $row['id'])) return null;

        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'region' => $row['region'],
            'source' => $row['source'],
            'feed' => 'video',
            'page_url' => 'https://www.youtube.com/watch?v='.$row['id'],
            'playback' => 'youtube',
            'status' => 'public_live',
            'notes' => $row['notes'] ?? '',
        ];
    }

    private function regionFromUrl(string $url): string
    {
        if (preg_match('#/cameras/vietnam/([^/]+)/#', $url, $matches)) {
            return match ($matches[1]) {
                'ho-chi-minh-city' => 'TP. Hồ Chí Minh',
                'binh-duong-province' => 'Bình Dương',
                'hanoi' => 'Hà Nội',
                default => ucwords(str_replace('-', ' ', $matches[1])),
            };
        }

        return 'Khác';
    }
}
