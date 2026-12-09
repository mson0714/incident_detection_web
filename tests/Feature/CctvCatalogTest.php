<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The catalog lists only cameras that play inside the web app (public HLS or YouTube live). */
class CctvCatalogTest extends TestCase
{
    public function test_catalog_works_without_database_or_remote_requests(): void
    {
        Http::preventStrayRequests();
        DB::shouldReceive('connection')->never();
        $response = $this->getJson('/api/cctv')->assertOk()
            ->assertJsonPath('meta.catalog_total', 766)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonCount(24, 'data');
        foreach ($response->json('data') as $row) {
            $this->assertSame('video', $row['feed']);
            $this->assertContains($row['playback'], ['hls', 'youtube']);
            $this->assertSame('public_live', $row['status']);
        }
        $this->assertArrayNotHasKey('hls_url', $response->json('data.0'));
        Http::assertNothingSent();
    }

    public function test_catalog_no_longer_contains_page_only_cameras(): void
    {
        $sources = array_unique(array_column($this->getJson('/api/cctv?per_page=48')->json('data'), 'source'));
        $this->assertSame([], array_diff($sources, ['Seattle SDOT', 'DelDOT', 'YouTube live']));
        $this->assertNotContains('OpenCCTV', $this->getJson('/api/cctv?q=opencctv')->json('data.*.source') ?? []);
        $this->getJson('/api/cctv?q=opencctv')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_search_accepts_text_with_or_without_accents(): void
    {
        $this->getJson('/api/cctv?q=seattle')->assertOk()->assertJsonPath('data.0.source', 'Seattle SDOT');
        $plain = $this->getJson('/api/cctv?q=tokyo')->assertOk()->json('data');
        $accented = $this->getJson('/api/cctv?'.http_build_query(['q' => 'TÓKYÒ']))->assertOk()->json('data');
        $this->assertNotEmpty($plain);
        $this->assertSame($plain, $accented);
        $this->getJson('/api/cctv?q=zzzz-not-a-camera')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.last_page', 1);
    }

    public function test_region_pagination_and_bounds(): void
    {
        $region = $this->getJson('/api/cctv?'.http_build_query(['region' => 'Seattle, Mỹ']))->assertOk()->json('data');
        $this->assertNotEmpty($region);
        $this->assertSame(['Seattle, Mỹ'], array_values(array_unique(array_column($region, 'region'))));
        $first = $this->getJson('/api/cctv?per_page=6')->assertOk()->assertJsonCount(6, 'data')->json('data');
        $next = $this->getJson('/api/cctv?page=2&per_page=6')->assertOk()->json('data');
        $this->assertEmpty(array_intersect(array_column($first, 'id'), array_column($next, 'id')));
        $last = $this->getJson('/api/cctv?page=999999')->assertOk()->json('meta');
        $this->assertSame($last['last_page'], $last['current_page']);
        foreach (['page=0', 'per_page=999', 'q[]=x', 'region[]=x'] as $query) {
            $this->getJson('/api/cctv?'.$query)->assertUnprocessable();
        }
        $this->getJson('/api/cctv?q=&region=')->assertOk();
    }

    public function test_direct_local_cctv_route_serves_the_app(): void
    {
        $this->get('/dashboard/cctv')->assertOk()->assertViewIs('app');
    }
}
