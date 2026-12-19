<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccidentLiveTest extends TestCase
{
    use RefreshDatabase;

    private const SEATTLE = 'https://61e0c5d388c2e.streamlock.net/live/Fairview_Denny_EW.stream/playlist.m3u8';

    protected function setUp(): void
    {
        parent::setUp();
        config(['accident.api_token' => 'secret', 'accident.worker_url' => 'http://worker.test:8093']);
        Http::preventStrayRequests();
    }

    private function operator(): User
    {
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        return $user;
    }

    public function test_live_control_is_for_operators_only(): void
    {
        $this->getJson('/api/v1/accident/live')->assertUnauthorized();
        $this->postJson('/api/v1/accident/live', ['camera' => 'CMR-0398'])->assertUnauthorized();
        $this->deleteJson('/api/v1/accident/live')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_start_sends_the_catalog_stream_url_never_one_from_the_request(): void
    {
        Http::fake(['worker.test:8093/start' => Http::response(['ok' => true], 202)]);

        $this->actingAs($this->operator())
            ->postJson('/api/v1/accident/live', ['camera' => 'CMR-0398', 'stream_url' => 'https://evil.example/x.m3u8'])
            ->assertStatus(202)->assertJsonPath('data.camera', 'CMR-0398');

        Http::assertSent(fn ($request) => $request->url() === 'http://worker.test:8093/start'
            && $request->hasHeader('Authorization', 'Bearer secret')
            && $request['camera'] === 'CMR-0398' && $request['stream_url'] === self::SEATTLE);
    }

    public function test_start_rejects_unknown_youtube_and_invalid_cameras(): void
    {
        $user = $this->operator();
        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'NOPE-1'])->assertNotFound();
        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'BPNCPQ-UDZA'])->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => '../x'])->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/v1/accident/live', [])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_busy_worker_and_offline_worker_give_clear_answers(): void
    {
        $user = $this->operator();
        Http::fake(['worker.test:8093/start' => Http::response(['error' => 'busy', 'camera' => 'KCAM031'], 409)]);
        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'CMR-0398'])
            ->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, 'KCAM031'));

        Http::fake(['worker.test:8093/*' => fn () => throw new ConnectionException('refused')]);
        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'CMR-0398'])
            ->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.state', 'offline');
        $this->actingAs($user)->getJson('/api/v1/accident/live')
            ->assertOk()->assertJsonPath('data.available', false);
    }

    public function test_status_is_normalised_and_stop_is_forwarded(): void
    {
        $user = $this->operator();
        Http::fake([
            'worker.test:8093/status' => Http::response([
                'state' => 'running', 'camera' => 'CMR-0398', 'elapsed' => 61.2, 't' => 60.5, 'max_p' => 0.42, 'alarms' => 1,
                'step_ms' => 480, 'message' => '', 'run_id' => 'secret-internal', 'started_at' => 1, 'tiles' => 74, 'tiles_scored' => 6,
            ]),
            'worker.test:8093/stop' => Http::response(['ok' => true]),
        ]);

        $this->actingAs($user)->getJson('/api/v1/accident/live')->assertOk()
            ->assertJsonPath('data.available', true)->assertJsonPath('data.state', 'running')
            ->assertJsonPath('data.camera', 'CMR-0398')->assertJsonPath('data.alarms', 1)
            ->assertJsonPath('data.tiles', 74)->assertJsonPath('data.tiles_scored', 6)
            ->assertJsonMissingPath('data.run_id');
        $this->actingAs($user)->deleteJson('/api/v1/accident/live')->assertOk()->assertJsonPath('data.stopped', true);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'http://worker.test:8093/stop');
    }

    public function test_unauthorised_worker_is_reported_as_a_token_problem(): void
    {
        Http::fake([
            'worker.test:8093/status' => Http::response(['error' => 'unauthorized'], 401),
            'worker.test:8093/start' => Http::response(['error' => 'unauthorized'], 401),
        ]);
        $user = $this->operator();
        $statusMessage = $this->actingAs($user)->getJson('/api/v1/accident/live')
            ->assertOk()->assertJsonPath('data.available', false)
            ->assertJsonPath('data.message', fn ($m) => str_contains($m, 'ACCIDENT_API_TOKEN'))
            ->json('data.message');

        $this->actingAs($user)->postJson('/api/v1/accident/live', ['camera' => 'CMR-0398'])
            ->assertStatus(502)
            ->assertJsonPath('message', $statusMessage);
    }

    public function test_stop_rejects_unconfirmed_failed_or_unreachable_worker(): void
    {
        $user = $this->operator();
        $step = 0;
        Http::fake([
            'worker.test:8093/stop' => function () use (&$step) {
                return match ($step++) {
                    0 => Http::response(['error' => 'unauthorized'], 401),
                    1 => Http::response(['error' => 'busy'], 503),
                    2 => Http::response(['ok' => false]),
                    3 => Http::response(['status' => 'unknown']),
                    default => throw new ConnectionException('refused'),
                };
            },
        ]);

        $this->actingAs($user)->deleteJson('/api/v1/accident/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'ACCIDENT_API_TOKEN'));

        $this->actingAs($user)->deleteJson('/api/v1/accident/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, '503'));

        $this->actingAs($user)->deleteJson('/api/v1/accident/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa xác nhận'));

        $this->actingAs($user)->deleteJson('/api/v1/accident/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa xác nhận'));

        $this->actingAs($user)->deleteJson('/api/v1/accident/live')
            ->assertStatus(503)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Không kết nối được'));
    }
}
