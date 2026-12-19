<?php

namespace Tests\Feature;

use App\Models\HelmetRun;
use App\Models\TrafficEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HelmetOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const WEIGHTS = '242d9041cc8b220638b0183f50e999c2534e814c072b1962f46cab162bd3fbcd';
    private const PROFILE = 'small_heads_tiles_v2_640';

    private function operator(string $email = 'helmet@example.test'): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'password' => 'only-a-test-password',
        ]);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        return $user;
    }

    private function jpeg(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true);
    }

    private function fakeWorker(string $input): void
    {
        $annotated = $this->jpeg();
        config(['helmet.url' => 'http://helmet.test', 'helmet.token' => 'secret']);
        Http::preventStrayRequests();
        Http::fake([
            'helmet.test/health' => Http::response([
                'ready' => true,
                'auth_required' => true,
                'weights_sha256' => self::WEIGHTS,
                'profile' => self::PROFILE,
                'classes' => ['helmet', 'no_helmet'],
                'limits' => ['max_upload_bytes' => 1024 * 1024, 'max_image_pixels' => 20_000_000],
            ]),
            'helmet.test/analyze' => Http::response([
                'status' => 'completed',
                'image_sha256' => hash('sha256', $input),
                'weights_sha256' => self::WEIGHTS,
                'profile' => self::PROFILE,
                'image_width' => 100,
                'image_height' => 100,
                'annotated_width' => 1,
                'annotated_height' => 1,
                'elapsed_ms' => 123.4,
                'helmet_count' => 1,
                'no_helmet_count' => 2,
                'detections' => [
                    ['class_id' => 1, 'class_name' => 'no_helmet', 'confidence' => .91, 'xyxy' => [10, 10, 30, 30]],
                    ['class_id' => 0, 'class_name' => 'helmet', 'confidence' => .85, 'xyxy' => [40, 10, 60, 30]],
                    ['class_id' => 1, 'class_name' => 'no_helmet', 'confidence' => .72, 'xyxy' => [70, 10, 90, 30]],
                ],
                'annotated_sha256' => hash('sha256', $annotated),
                'annotated_image' => base64_encode($annotated),
            ]),
        ]);
    }

    public function test_image_demo_creates_persisted_candidates_evidence_and_review_cases(): void
    {
        Storage::fake('local');
        $input = $this->jpeg();
        $this->fakeWorker($input);
        $sample = tempnam(sys_get_temp_dir(), 'helmet-demo-');
        file_put_contents($sample, $input);
        config(['helmet.sample' => [
            'path' => $sample,
            'sha256' => hash('sha256', $input),
            'camera' => 'DEMO-HLM-01',
            'source' => 'Fixture',
            'note' => 'Demo',
        ]]);
        try {
            $this->get('/van-hanh/no-helmet')->assertRedirect('/dashboard?clip=1#incident-helmet');
            $this->getJson('/api/v1/helmet/health')->assertOk()
                ->assertJsonPath('ready', true)->assertJsonPath('sample.camera', 'DEMO-HLM-01');
            $this->get('/api/v1/helmet/sample')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->postJson('/api/v1/helmet/demo')->assertOk()
                ->assertJsonPath('status', 'completed')->assertJsonPath('report.no_helmet_count', 2)
                ->assertJsonPath('camera', 'DEMO-HLM-01');
            $this->assertDatabaseCount('helmet_runs', 0);
            $this->assertDatabaseCount('traffic_events', 0);

            $user = $this->operator();
            $this->actingAs($user);
            $this->getJson('/api/v1/helmet/health')->assertOk()
                ->assertJsonPath('ready', true)->assertJsonPath('sample.camera', 'DEMO-HLM-01');
            $runId = $this->postJson('/api/v1/helmet/runs', ['source' => 'sample'])
                ->assertOk()->assertJsonPath('status', 'completed')->json('id');
            $run = HelmetRun::findOrFail($runId);
            $this->assertSame(2, $run->report['no_helmet_count']);
            $this->assertDatabaseCount('traffic_events', 2);
            $this->assertSame(['no_helmet'], TrafficEvent::pluck('event_type')->unique()->values()->all());
            $this->get('/api/v1/helmet/runs/'.$runId.'/evidence')->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')->assertStreamedContent($input);
            $event = TrafficEvent::firstOrFail();
            $this->get('/van-hanh/canh-bao?type=no_helmet')->assertOk()->assertSee('Không đội mũ');
            $this->get('/van-hanh/canh-bao/'.$event->id)->assertOk()
                ->assertSee('NO HELMET AI')->assertSee('91%')->assertSee('không phải accuracy toàn model');
            $this->post('/van-hanh/canh-bao/'.$event->id.'/xac-minh', ['status' => 'confirmed'])
                ->assertRedirect('/van-hanh/canh-bao/'.$event->id);
            $this->assertSame('confirmed', $event->fresh()->status);
            $this->getJson('/api/v1/helmet/events')->assertOk()->assertJsonPath('count', 2)
                ->assertJsonPath('count_24h', 2)->assertJsonPath('pending', 1);
            $this->getJson('/api/v1/red-light/events')->assertOk()->assertJsonPath('count', 0);

            $this->postJson('/api/v1/helmet/runs', ['source' => 'sample'])->assertOk()->assertJsonPath('id', $runId);
            $this->assertDatabaseCount('traffic_events', 2);
        } finally {
            @unlink($sample);
        }
    }

    public function test_live_session_starts_on_an_assigned_camera_and_ingests_only_worker_events(): void
    {
        Storage::fake('local');
        config(['helmet.url' => 'http://helmet.test', 'helmet.token' => 'secret', 'helmet.events_token' => 'events-secret',
            // An HLS camera keeps yt-dlp out of the test; the stream address must come from the catalog.
            'camera_models.helmet.cameras' => [['id' => 'CMR-0398', 'reason' => 'test']]]);
        Http::preventStrayRequests();
        Http::fake([
            'helmet.test/live/start' => Http::response(['state' => 'starting', 'camera' => 'CMR-0398']),
            'helmet.test/live/status' => Http::response(['state' => 'running', 'camera' => 'CMR-0398', 'frames' => 12,
                'helmet' => 9, 'no_helmet_raw' => 3, 'verified' => 1, 'events' => 0, 'has_preview' => true, 'message' => '']),
            'helmet.test/live/stop' => Http::response(['state' => 'stopped']),
        ]);

        $this->postJson('/api/v1/helmet/live', ['camera' => 'CMR-0398'])->assertUnauthorized();
        $this->actingAs($this->operator());
        $this->postJson('/api/v1/helmet/live', ['camera' => 'CMR-0055'])->assertStatus(422);
        $this->postJson('/api/v1/helmet/live', ['camera' => 'CMR-0398'])->assertStatus(202);
        Http::assertSent(fn ($request) => $request->url() === 'http://helmet.test/live/start'
            && $request['camera'] === 'CMR-0398' && str_starts_with($request['url'], 'https://61e0c5d388c2e.streamlock.net/'));
        $this->getJson('/api/v1/helmet/live')->assertOk()->assertJsonPath('data.state', 'running')
            ->assertJsonPath('data.frames', 12)->assertJsonPath('data.verified', 1);
        $this->deleteJson('/api/v1/helmet/live')->assertOk();

        $event = [
            'camera' => 'CMR-0398', 'worker_event_id' => 'CMR-0398-1734', 'weights_sha256' => self::WEIGHTS,
            'profile' => self::PROFILE, 't' => 42.5, 'image_width' => 100, 'image_height' => 100,
            'confidence' => .41, 'verify_confidence' => .77, 'hits' => 2, 'window' => 3, 'xyxy' => [10, 10, 30, 30],
            'evidence_image' => base64_encode($this->jpeg()),
        ];
        $this->postJson('/api/v1/helmet/live/events', $event)->assertUnauthorized();
        $this->postJson('/api/v1/helmet/live/events', ['camera' => 'CMR-0055'] + $event, ['Authorization' => 'Bearer events-secret'])->assertStatus(422);
        $run = $this->postJson('/api/v1/helmet/live/events', $event, ['Authorization' => 'Bearer events-secret'])
            ->assertCreated()->json('data.run');
        $this->postJson('/api/v1/helmet/live/events', $event, ['Authorization' => 'Bearer events-secret'])->assertOk();
        $this->assertDatabaseCount('traffic_events', 1);
        $stored = TrafficEvent::firstOrFail();
        $this->assertSame(['no_helmet', 'live', 'CMR-0398'], [$stored->event_type, $stored->source_kind, $stored->camera]);
        $this->assertEqualsWithDelta(.77, (float) $stored->vehicle_confidence, 1e-6);
        $this->assertNotNull($run);
        $this->get('/van-hanh/canh-bao/'.$stored->id.'/anh')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/van-hanh/canh-bao/'.$stored->id)->assertOk()->assertSee('77%')
            ->assertSee('Camera trực tiếp')->assertSee('2/3 khung')->assertDontSee('Ảnh tải lên');
    }

    public function test_upload_validation_privacy_and_worker_report_checks(): void
    {
        Storage::fake('local');
        $input = $this->jpeg();
        $this->fakeWorker($input);
        $owner = $this->operator();
        $other = $this->operator('other-helmet@example.test');

        $this->postJson('/api/v1/helmet/runs', [])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/api/v1/helmet/runs', [])->assertForbidden();
        $this->actingAs($owner);
        $this->post('/api/v1/helmet/runs', [
            'source' => 'upload',
            'camera' => 'CAM-HLM-01',
            'file' => UploadedFile::fake()->createWithContent('frame.jpg', $input),
        ], ['Accept' => 'application/json'])->assertOk();
        $run = HelmetRun::sole();
        $this->actingAs($other)->getJson('/api/v1/helmet/runs/'.$run->id)->assertNotFound();
        $this->getJson('/api/v1/helmet/runs/'.$run->id.'/evidence')->assertNotFound();

        $this->actingAs($owner)->post('/api/v1/helmet/runs', [
            'source' => 'upload',
            'file' => UploadedFile::fake()->createWithContent('not-image.txt', 'bad'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_live_start_401_and_stop_failures_are_rejected_without_confirming_stop(): void
    {
        config([
            'helmet.url' => 'http://helmet.test',
            'helmet.token' => 'secret',
            'camera_models.helmet.cameras' => [['id' => 'CMR-0398', 'reason' => 'test']],
        ]);
        Http::preventStrayRequests();
        $this->actingAs($this->operator());

        $step = 0;
        Http::fake([
            'helmet.test/live/start' => Http::response(['error' => 'unauthorized'], 401),
            'helmet.test/live/stop' => function () use (&$step) {
                return match ($step++) {
                    0 => Http::response(['state' => 'running']),
                    1 => Http::response(['state' => 'error', 'message' => 'stream closed']),
                    default => throw new \Illuminate\Http\Client\ConnectionException('refused'),
                };
            },
        ]);

        $this->postJson('/api/v1/helmet/live', ['camera' => 'CMR-0398'])
            ->assertStatus(502)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'HELMET_API_TOKEN'));

        $this->deleteJson('/api/v1/helmet/live')->assertStatus(502);
        $this->deleteJson('/api/v1/helmet/live')->assertOk();
        $this->deleteJson('/api/v1/helmet/live')->assertStatus(503);
    }
}
