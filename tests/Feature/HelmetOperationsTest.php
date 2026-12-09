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
            $this->get('/van-hanh/no-helmet')->assertRedirect('/dashboard#incident-helmet');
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
}
