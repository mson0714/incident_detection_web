<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class CctvLiveCatalogTest extends TestCase
{
    private const SEATTLE = 'https://61e0c5d388c2e.streamlock.net/live/24_NW_Market_EW.stream/playlist.m3u8';
    private const DELDOT = 'https://video.deldot.gov:443/live/KCAM031.stream/playlist.m3u8';
    private const YT_HLS = 'https://manifest.googlevideo.com/api/manifest/hls_playlist/expire/1792885050/id/BPNCPQ-UDZA.120/index.m3u8';

    /** @var resource|null */
    private $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        config(['cctv.yt_dlp_path' => 'yt-dlp']);
    }

    protected function tearDown(): void
    {
        if ($this->catalog) {
            fclose($this->catalog);
        }
        parent::tearDown();
    }

    private function useLiveCatalog(array $rows): void
    {
        $this->catalog = tmpfile();
        fwrite($this->catalog, "\xEF\xBB\xBFsource,id,name,region,stream_type,stream_url,page_url,lat,lon,notes\n");
        foreach ($rows as $row) {
            fputcsv($this->catalog, $row, ',', '"', '');
        }
        fflush($this->catalog);
        config(['cctv.live_catalog_path' => stream_get_meta_data($this->catalog)['uri']]);
    }

    private function sampleRows(): array
    {
        return [
            ['YouTube live', 'BPNCPQ-UDZA', 'Devon House (Kingston)', 'Kingston, Jamaica', 'youtube', 'https://www.youtube.com/watch?v=BPNCPQ-UDZA', 'https://www.youtube.com/watch?v=BPNCPQ-UDZA', '', '', 'đèn rõ'],
            ['Seattle SDOT', 'CMR-0322', '24th Ave NW & NW Market St', 'Seattle, Mỹ', 'hls', self::SEATTLE, 'https://the-sink.github.io/seattle-traffic-cams/', '47.66', '-122.38', 'thấy đèn và vạch dừng'],
            ['DelDOT', 'KCAM031', 'DE 8 @ Saulsbury Rd', 'Delaware, Mỹ', 'hls', self::DELDOT, 'https://deldot.gov/map/', '39.1', '-75.5', ''],
        ];
    }

    public function test_shipped_live_catalog_lists_video_cameras_first_and_counts_them(): void
    {
        $response = $this->getJson('/api/cctv')->assertOk();
        $meta = $response->json('meta');
        $this->assertSame(1283 + 766, $meta['catalog_total']);
        $this->assertSame(766, $meta['video_total']);
        $first = $response->json('data.0');
        $this->assertSame('video', $first['feed']);
        $this->assertSame('public_live', $first['status']);
        $this->assertContains($first['playback'], ['hls', 'youtube']);
        $this->assertArrayNotHasKey('hls_url', $first);
        $this->assertContains('Seattle, Mỹ', $response->json('regions'));
        $this->assertContains('TP. Hồ Chí Minh', $response->json('regions'));

        $this->getJson('/api/cctv?feed=video&per_page=48')->assertOk()->assertJsonPath('meta.total', 766);
        $this->getJson('/api/cctv?feed=snapshot')->assertOk()->assertJsonPath('meta.total', 1283)->assertJsonPath('data.0.source', 'OpenCCTV');
        $this->getJson('/api/cctv?feed=tape')->assertUnprocessable();
        $this->getJson('/api/cctv?q=seattle')->assertOk()->assertJsonPath('data.0.source', 'Seattle SDOT');
        $seattle = $this->getJson('/api/cctv?q=CMR-0322')->assertOk()->json('data.0');
        $this->assertSame('https://61e0c5d388c2e.streamlock.net/live/24_NW_Market_EW.stream/playlist.m3u8', $seattle['stream_url']);
        $this->assertIsInt($seattle['bitrate_kbps']);
        $this->assertMatchesRegularExpression('/^\d+x\d+$/', $seattle['resolution']);
        $this->getJson('/api/cctv/CMR-0322/playback')->assertOk()->assertJsonPath('data.bitrate_kbps', $seattle['bitrate_kbps']);
        Http::assertNothingSent();
    }

    public function test_live_catalog_keeps_only_whitelisted_https_playlists_and_valid_youtube_ids(): void
    {
        $this->useLiveCatalog(array_merge($this->sampleRows(), [
            ['Evil', 'bad-host', 'Wrong host', 'X', 'hls', 'https://video.deldot.gov.evil.example/live/a.stream/playlist.m3u8', 'https://example.com/', '', '', ''],
            ['Evil', 'bad-scheme', 'Plain http', 'X', 'hls', 'http://video.deldot.gov/live/a.stream/playlist.m3u8', 'https://example.com/', '', '', ''],
            ['Evil', 'bad-query', 'Signed', 'X', 'hls', self::DELDOT.'?token=secret', 'https://example.com/', '', '', ''],
            ['Evil', 'bad-path', 'Not a playlist', 'X', 'hls', 'https://video.deldot.gov/live/a.stream/segment.ts', 'https://example.com/', '', '', ''],
            ['Evil', 'bad-port', 'Odd port', 'X', 'hls', 'https://video.deldot.gov:1935/live/a.stream/playlist.m3u8', 'https://example.com/', '', '', ''],
            ['Evil', 'not-a-youtube-id', 'Bad id', 'X', 'youtube', 'https://www.youtube.com/watch?v=x', 'https://example.com/', '', '', ''],
            ['Evil', 'KCAM031', 'Duplicate id', 'X', 'hls', self::DELDOT, 'https://example.com/', '', '', ''],
            ['Evil', 'rtsp-type', 'Unknown type', 'X', 'rtsp', 'rtsp://video.deldot.gov/live', 'https://example.com/', '', '', ''],
            ['Evil', 'bad-page', 'Bad page url', 'X', 'hls', self::SEATTLE, 'javascript:alert(1)', '', '', ''],
        ]));

        $rows = $this->getJson('/api/cctv?feed=video')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        $this->assertSame(['BPNCPQ-UDZA', 'CMR-0322', 'KCAM031'], array_column($rows, 'id'));
        $this->assertSame('https://video.deldot.gov/live/KCAM031.stream/playlist.m3u8', $rows[2]['stream_url']);
        $this->assertSame('DE 8 @ Saulsbury Rd', $rows[2]['name']);
        $this->assertArrayNotHasKey('stream_url', $rows[0]);
    }

    public function test_missing_or_invalid_live_catalog_only_hides_live_cameras(): void
    {
        config(['cctv.live_catalog_path' => base_path('does-not-exist-live.csv')]);
        $this->getJson('/api/cctv')->assertOk()->assertJsonPath('meta.video_total', 0)->assertJsonPath('meta.catalog_total', 1283);

        $this->catalog = tmpfile();
        fwrite($this->catalog, "name,page_url\nx,https://example.com/\n");
        fflush($this->catalog);
        config(['cctv.live_catalog_path' => stream_get_meta_data($this->catalog)['uri']]);
        $this->getJson('/api/cctv')->assertOk()->assertJsonPath('meta.video_total', 0);
    }

    public function test_hls_playback_returns_the_catalog_playlist_without_any_outbound_request(): void
    {
        $this->useLiveCatalog($this->sampleRows());
        $this->getJson('/api/cctv/CMR-0322/playback')->assertOk()
            ->assertJsonPath('data.type', 'hls')
            ->assertJsonPath('data.stream_url', self::SEATTLE)
            ->assertJsonPath('data.latency_seconds', 15)
            ->assertJsonPath('data.bitrate_kbps', null)
            ->assertJsonPath('data.resolution', null)
            ->assertJsonPath('data.source', 'Seattle SDOT')
            ->assertJsonPath('data.notes', 'thấy đèn và vạch dừng');
        $this->getJson('/api/cctv/KCAM031/playback')->assertOk()
            ->assertJsonPath('data.stream_url', 'https://video.deldot.gov/live/KCAM031.stream/playlist.m3u8');
        $this->getJson('/api/cctv/CMR-9999/playback')->assertNotFound();
        $this->getJson('/api/cctv/../playback')->assertNotFound();
        Http::assertNothingSent();
        Process::assertNothingRan();
    }

    public function test_youtube_playback_uses_the_official_embed_and_resolves_hls_only_on_request(): void
    {
        $this->useLiveCatalog($this->sampleRows());
        Process::fake(['*' => Process::result(self::YT_HLS."\n")]);

        $this->getJson('/api/cctv/BPNCPQ-UDZA/playback')->assertOk()
            ->assertJsonPath('data.type', 'youtube')
            ->assertJsonPath('data.video_id', 'BPNCPQ-UDZA')
            ->assertJsonPath('data.embed_url', 'https://www.youtube-nocookie.com/embed/BPNCPQ-UDZA?autoplay=1&mute=1&playsinline=1&rel=0')
            ->assertJsonPath('data.hls_url', null);
        Process::assertNothingRan();

        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/cctv/BPNCPQ-UDZA/playback?resolve=1')->assertOk()
                ->assertJsonPath('data.hls_url', self::YT_HLS)
                ->assertJsonPath('data.hls_error', null);
        }
        Process::assertRanTimes(fn ($process) => in_array('yt-dlp', $process->command, true)
            && in_array('https://www.youtube.com/watch?v=BPNCPQ-UDZA', $process->command, true), 1);
        Http::assertNothingSent();
    }

    public function test_youtube_hls_resolution_rejects_unexpected_hosts_and_reports_failures(): void
    {
        $this->useLiveCatalog($this->sampleRows());

        Process::fake(['*' => Process::result('https://evil.example/playlist.m3u8')]);
        $this->getJson('/api/cctv/BPNCPQ-UDZA/playback?resolve=1')->assertOk()
            ->assertJsonPath('data.hls_url', null)
            ->assertJsonPath('data.hls_error', 'yt-dlp không trả về playlist HLS hợp lệ.');

        Process::fake(['*' => Process::result('', 'ERROR: This live event has ended', 1)]);
        $this->getJson('/api/cctv/BPNCPQ-UDZA/playback?resolve=1')->assertOk()
            ->assertJsonPath('data.hls_url', null)
            ->assertJsonPath('data.hls_error', 'Luồng YouTube hiện không truy cập được.');

        config(['cctv.yt_dlp_path' => null]);
        $this->getJson('/api/cctv/BPNCPQ-UDZA/playback?resolve=1')->assertOk()
            ->assertJsonPath('data.hls_url', null)
            ->assertJsonPath('data.hls_error', 'yt-dlp chưa được cấu hình trên máy chủ (CCTV_YT_DLP_PATH).');
    }
}
