<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoringCamerasTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_model_lists_its_assigned_catalog_cameras(): void
    {
        $response = $this->getJson('/api/v1/monitoring/cameras')->assertOk();

        $this->assertSame(['CMR-0398', 'CMR-0087', 'CMR-0392', 'SCAM015'], array_column($response->json('data.accident.cameras'), 'id'));
        $this->assertSame(['CMR-0003', 'KCAM184'], array_column($response->json('data.redlight.cameras'), 'id'));
        $response->assertJsonPath('data.accident.live', 'accident')
            ->assertJsonPath('data.redlight.live', 'redlight')
            ->assertJsonPath('data.accident.cameras.0.playback', 'hls')
            ->assertJsonPath('data.accident.cameras.0.stream_url', fn ($url) => str_starts_with($url, 'https://61e0c5d388c2e.streamlock.net/'))
            ->assertJsonPath('data.accident.cameras.0.reason', fn ($reason) => $reason !== '')
            ->assertJsonPath('data.accident.cameras.0.latitude', fn ($lat) => is_float($lat) && abs($lat - 47.6185) < 0.001)
            ->assertJsonPath('data.helmet.cameras.*.id', ['yOovd4U8f8c', 'yznpQlk0exE'])
            ->assertJsonPath('data.helmet.cameras.0.playback', 'youtube')
            ->assertJsonPath('data.helmet.note', fn ($note) => str_contains($note, 'lịch sử'))
            ->assertJsonPath('data.helmet.live', 'helmet')
            ->assertJsonPath('data.flood.live', 'flood')
            ->assertJsonPath('data.flood.cameras.*.id', ['CMR-0398', 'CMR-0392'])
            ->assertJsonPath('data.flood.note', fn ($note) => str_contains($note, '3 trong 4'));
    }

    public function test_every_configured_camera_is_in_the_live_catalog(): void
    {
        $data = $this->getJson('/api/v1/monitoring/cameras')->json('data');
        foreach (config('camera_models') as $model => $entry) {
            $this->assertCount(count($entry['cameras']), $data[$model]['cameras'], "$model has a camera missing from the catalog");
        }
    }

    public function test_unknown_or_duplicate_ids_and_bad_live_values_are_dropped(): void
    {
        config(['camera_models.accident' => ['live' => 'rm -rf', 'cameras' => [
            ['id' => 'NOPE-1', 'reason' => 'x'], ['id' => 'CMR-0322', 'reason' => 'a'], ['id' => 'CMR-0322', 'reason' => 'b'],
        ]]]);

        $this->getJson('/api/v1/monitoring/cameras')->assertOk()
            ->assertJsonPath('data.accident.live', null)
            ->assertJsonCount(1, 'data.accident.cameras')
            ->assertJsonPath('data.accident.cameras.0.reason', 'a');
    }

    public function test_catalog_rows_say_which_model_watches_them(): void
    {
        $rows = collect($this->getJson('/api/cctv?q=CMR-0398')->assertOk()->json('data'));
        $this->assertSame(['accident', 'flood'], $rows->firstWhere('id', 'CMR-0398')['models']);
        $rows = collect($this->getJson('/api/cctv?q=CMR-0310')->assertOk()->json('data'));
        $this->assertSame([], $rows->firstWhere('id', 'CMR-0310')['models']);
    }

    public function test_accident_worker_only_starts_on_an_assigned_camera(): void
    {
        config(['accident.api_token' => 'secret', 'accident.worker_url' => 'http://worker.test:8093']);
        Http::preventStrayRequests();
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'CMR-0310'])
            ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa được gắn'));
        Http::assertNothingSent();
    }
}
