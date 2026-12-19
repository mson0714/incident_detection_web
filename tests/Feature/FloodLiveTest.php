<?php

namespace Tests\Feature;

use App\Models\TrafficEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FloodLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['flood.api_token' => 'secret', 'flood.worker_url' => 'http://worker.test:8094']);
        Http::preventStrayRequests();
    }

    private function operator(): User
    {
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        return $user;
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'worker_event_id' => 'CMR-0398:20261213a1:40.0', 'camera' => 'CMR-0398', 'source_kind' => 'live',
            'timestamp_start' => 40.0, 'incident_score' => 0.93, 'flood_level' => 'PossibleFlood',
            'rule' => ['threshold' => 0.7, 'open_k' => 3, 'open_n' => 4, 'every_sec' => 10, 'confirm_t' => 70.0,
                'recent_p' => [0.91, 0.42, 0.88, 0.93], 'model' => 'clip-vit-base-patch32'],
        ];
    }

    public function test_live_control_is_for_operators_only_and_uses_the_catalog_stream(): void
    {
        $this->getJson('/api/v1/flood/live')->assertUnauthorized();
        $this->postJson('/api/v1/flood/live', ['camera' => 'CMR-0398'])->assertUnauthorized();
        Http::assertNothingSent();

        Http::fake(['worker.test:8094/start' => Http::response(['ok' => true], 202)]);
        $user = $this->operator();
        $this->actingAs($user)->postJson('/api/v1/flood/live', ['camera' => 'CMR-0398', 'stream_url' => 'https://evil.example/x.m3u8'])
            ->assertStatus(202)->assertJsonPath('data.camera', 'CMR-0398');
        Http::assertSent(fn ($request) => $request->url() === 'http://worker.test:8094/start'
            && $request->hasHeader('Authorization', 'Bearer secret')
            && $request['camera'] === 'CMR-0398' && str_contains($request['stream_url'], 'streamlock.net'));

        // A camera not assigned to the flood model is refused.
        $this->actingAs($user)->postJson('/api/v1/flood/live', ['camera' => 'CMR-0003'])->assertUnprocessable();
    }

    public function test_status_is_normalised_and_an_offline_worker_is_explained(): void
    {
        Http::fake(['worker.test:8094/status' => Http::sequence()
            ->push(['state' => 'running', 'camera' => 'CMR-0398', 't' => 72.4, 'p' => 0.93, 'max_p' => 0.93, 'threshold' => 0.7,
                'samples' => 8, 'flooded' => 3, 'recent' => [[60, 0.88], [70, 0.93], ['x', 1]], 'episode' => ['start_t' => 40],
                'alarms' => 1, 'secret' => 'nope'])
            ->pushStatus(401)]);
        $user = $this->operator();
        $this->actingAs($user)->getJson('/api/v1/flood/live')->assertOk()
            ->assertJsonPath('data.state', 'running')->assertJsonPath('data.p', 0.93)->assertJsonPath('data.flooded', 3)
            ->assertJsonPath('data.episode', true)->assertJsonCount(2, 'data.recent')->assertJsonMissingPath('data.secret');
        $this->actingAs($user)->getJson('/api/v1/flood/live')->assertOk()
            ->assertJsonPath('data.available', false)->assertJsonPath('data.message', 'Worker từ chối token (kiểm tra FLOOD_API_TOKEN).');
    }

    public function test_an_episode_is_stored_once_popped_up_and_reviewed(): void
    {
        Storage::fake('local');
        $this->post('/api/v1/flood/events', $this->payload(), ['Accept' => 'application/json'])->assertUnauthorized();
        $this->withToken('secret')->postJson('/api/v1/flood/events', $this->payload(['incident_score' => 2]))->assertUnprocessable();

        $jpeg = UploadedFile::fake()->createWithContent('evidence.jpg', base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true));
        $id = $this->withToken('secret')->post('/api/v1/flood/events', $this->payload() + ['evidence' => $jpeg], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        $this->withToken('secret')->postJson('/api/v1/flood/events', $this->payload())->assertOk()->assertJsonPath('created', false);
        Storage::disk('local')->assertExists('flood/'.$id.'/evidence.jpg');
        $event = TrafficEvent::find($id);
        $this->assertSame('flood', $event->event_type);
        $this->assertSame(70000, $event->video_time_ms);

        $operator = $this->operator();
        $this->actingAs($operator)->getJson('/api/v1/flood/events')->assertOk()
            ->assertJsonPath('pending', 1)->assertJsonPath('unseen.0.id', $id)->assertJsonPath('unseen.0.event_type', 'flood');
        $this->actingAs($operator)->postJson('/api/v1/flood/events/'.$id.'/seen')->assertOk();
        $this->actingAs($operator)->getJson('/api/v1/flood/events')->assertJsonCount(0, 'unseen');

        $this->actingAs($operator)->get('/van-hanh/canh-bao?type=flood')->assertOk()->assertSee('Ngập lụt')->assertSee('Xác nhận ngập ở giây 70');
        $this->actingAs($operator)->get('/van-hanh/canh-bao/'.$id)->assertOk()->assertSee('FLOOD AI')
            ->assertSee('3/4 lần chấm liên tiếp')->assertSee('91% · 42% · 88% · 93%')->assertSee('Không đo độ sâu');
        $this->actingAs($operator)->get('/van-hanh/canh-bao/'.$id.'/anh')->assertOk();
    }

    public function test_start_401_and_stop_error_branches_match_token_and_confirmation_contract(): void
    {
        $user = $this->operator();
        $step = 0;
        Http::fake([
            'worker.test:8094/start' => Http::response(['error' => 'unauthorized'], 401),
            'worker.test:8094/stop' => function () use (&$step) {
                return match ($step++) {
                    0 => Http::response(['error' => 'unauthorized'], 401),
                    1 => Http::response(['error' => 'busy'], 503),
                    2 => Http::response(['ok' => false]),
                    3 => Http::response([]),
                    default => throw new \Illuminate\Http\Client\ConnectionException('refused'),
                };
            },
        ]);

        $this->actingAs($user)->postJson('/api/v1/flood/live', ['camera' => 'CMR-0398'])
            ->assertStatus(502)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'FLOOD_API_TOKEN'));

        $this->actingAs($user)->deleteJson('/api/v1/flood/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'FLOOD_API_TOKEN'));

        $this->actingAs($user)->deleteJson('/api/v1/flood/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, '503'));

        $this->actingAs($user)->deleteJson('/api/v1/flood/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa xác nhận'));

        $this->actingAs($user)->deleteJson('/api/v1/flood/live')
            ->assertStatus(502)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa xác nhận'));

        $this->actingAs($user)->deleteJson('/api/v1/flood/live')
            ->assertStatus(503)->assertJsonMissingPath('data.stopped')
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Không kết nối được'));
    }
}
