<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeRedlight;
use App\Models\RedlightRun;
use App\Models\TrafficEvent;
use App\Models\User;
use App\Services\RedlightWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RedlightOperationsTest extends TestCase
{
    use RefreshDatabase;

    private string $workerClip = 'sample-clip';

    private function operator(string $email = 'son@example.test'): User
    {
        return User::factory()->create(['email' => $email, 'name' => 'Son', 'password' => 'only-a-test-password', 'role' => 'operator']);
    }

    private function login(User $user): void
    {
        $this->post('/dang-nhap', ['email' => $user->email, 'password' => 'only-a-test-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    private function runFor(string $owner, string $video = 'sample-clip'): RedlightRun
    {
        return RedlightRun::create(['owner' => hash('sha256', $owner), 'camera' => 'silva_day_through',
            'source_kind' => 'sample', 'video_sha256' => hash('sha256', $video), 'max_frames' => 200,
            'filename' => 'clip.mp4', 'status' => 'queued']);
    }

    private function fakeWorker(?callable $alterReport = null): void
    {
        config(['redlight.url' => 'http://worker.test']);
        $id = 'silva-day-through-through-10-57';
        Http::preventStrayRequests();
        Http::fake([
            'worker.test/health' => Http::response(['ready' => true, 'cameras' => ['silva_day_through']]),
            'worker.test/analyze' => function () use ($id, $alterReport) {
                $report = [
                    'job_id' => 'job1', 'camera_id' => 'silva-day-through', 'video_sha256' => hash('sha256', $this->workerClip),
                    'frames_processed' => 100, 'frames_total' => 251, 'duration_s' => 3.33, 'violations' => 1,
                    'events' => [['type' => 'red_light_violation', 'event_id' => $id, 'camera_id' => 'silva-day-through',
                        'approach_id' => 'through', 'frame_idx' => 57, 't' => 1.9, 'light_state' => 'red',
                        'vehicle_class' => 'car', 'vehicle_conf' => 0.93, 'light_conf' => 0.91,
                        'evidence_image' => 'evidence/'.$id.'.jpg', 'evidence_sha256' => hash('sha256', 'test-photo')]],
                ];
                return Http::response($alterReport ? $alterReport($report) : $report);
            },
            'worker.test/evidence/*' => Http::response('test-photo', 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    private function finishRun(RedlightRun $run, string $input = 'sample-clip'): void
    {
        Storage::disk('local')->put($run->folder().'/input', $input);
        (new AnalyzeRedlight($run->id))->handle(app(RedlightWorker::class));
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_clip_to_shared_inbox_evidence_review_and_relogin(): void
    {
        Storage::fake('local');
        $this->fakeWorker();
        $son = $this->operator();
        $peer = $this->operator('peer@example.test');
        $peer->update(['name' => 'Lanh']);
        $this->get('/van-hanh/canh-bao')->assertRedirect('/dang-nhap');
        $this->login($son);
        // A registered clip is still identified as a sample when submitted by two accounts.
        $sample = tempnam(sys_get_temp_dir(), 'airscope-test-');
        try {
            file_put_contents($sample, 'sample-clip');
            config(['redlight.samples' => ['silva_day_through' => [$sample, hash_file('sha256', $sample), 'Silva', 'Mẫu']]]);
            Bus::fake([AnalyzeRedlight::class]);
            $request = ['source' => 'sample', 'camera' => 'silva_day_through'];
            $id = $this->postJson('/api/v1/red-light/runs', $request)->assertAccepted()->json('id');
            Bus::assertDispatched(AnalyzeRedlight::class);
            (new AnalyzeRedlight($id))->handle(app(RedlightWorker::class));
            $this->postJson('/api/v1/red-light/runs', $request)->assertOk()->assertJsonPath('id', $id);
            $event = TrafficEvent::sole();
            $page = '/van-hanh/canh-bao/'.$event->id;
            $this->getJson('/api/v1/red-light/runs/'.$id)->assertJsonPath('report.events.0.traffic_event_id', $event->id);
            $this->get('/van-hanh/canh-bao')->assertOk()->assertSee('silva-day-through');
            $this->get($page)->assertOk()->assertSee('through')->assertSee('1,90');
            $this->get($page.'/anh')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertStreamedContent('test-photo');
            $this->post($page.'/ghi-chu', ['note' => ' '])->assertSessionHasErrors('note');
            $this->post($page.'/ghi-chu', ['note' => 'Đã đối chiếu vạch.'])->assertRedirect($page);
            $this->post($page.'/xac-minh', ['status' => 'false_positive', 'note' => '  '])->assertSessionHasErrors('note');
            $this->post($page.'/xac-minh', ['status' => 'false_positive', 'note' => 'Xe chưa qua vạch.'])->assertRedirect($page);
            $this->post('/dang-xuat')->assertRedirect('/dang-nhap');
            $this->assertGuest();
            $this->getJson($page.'/anh')->assertUnauthorized();
            $this->getJson('/api/v1/red-light/runs/'.$id.'/evidence/0')->assertUnauthorized();
            $this->login($peer);
            $other = $this->postJson('/api/v1/red-light/runs', $request)->assertAccepted()->json('id');
            $this->assertNotSame($id, $other);
            (new AnalyzeRedlight($other))->handle(app(RedlightWorker::class));
            $this->assertDatabaseCount('traffic_events', 1);
            $this->get($page)->assertOk()->assertSee('Báo nhầm')->assertSee('Son')->assertSee('Xe chưa qua vạch.')->assertSee('Đã đối chiếu vạch.');
            $this->getJson('/api/v1/red-light/runs/'.$id)->assertNotFound();
            $this->post($page.'/xac-minh', ['status' => 'confirmed'])->assertStatus(409);
            $this->assertDatabaseCount('traffic_event_actions', 2);
            $this->get('/van-hanh/canh-bao?status=suspected')->assertDontSee($event->worker_event_id);
            $this->get('/van-hanh/canh-bao?status=false_positive')->assertSee($event->worker_event_id);
            $this->post('/dang-xuat');
            $this->login($son);
            $this->get($page)->assertSee('Xe chưa qua vạch.')->assertSee('Son');
        } finally {
            unlink($sample);
        }
    }

    public function test_guests_disabled_and_non_operators_cannot_process_or_read_private_data(): void
    {
        $this->get('/dang-nhap')->assertOk();
        $this->getJson('/api/v1/red-light/events')->assertUnauthorized();
        $this->postJson('/api/v1/red-light/runs', [])->assertUnauthorized();
        $this->postJson('/api/v1/red-light/live', [])->assertUnauthorized();
        $user = $this->operator();
        $this->post('/dang-nhap', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $user->forceFill(['is_active' => false])->save();
        $this->post('/dang-nhap', ['email' => $user->email, 'password' => 'only-a-test-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->get('/van-hanh/canh-bao')->assertForbidden();
        $this->getJson('/api/v1/red-light/events')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/van-hanh/canh-bao')->assertForbidden();
        $this->getJson('/api/v1/red-light/events')->assertForbidden();
    }

    public function test_worker_ids_are_clip_scoped_and_legacy_private_runs_remain_private(): void
    {
        Storage::fake('local');
        $this->fakeWorker();
        $this->finishRun($this->runFor('first'));
        $legacy = $this->runFor('old-session');
        $legacy->update(['source_kind' => null]);
        $this->finishRun($legacy);
        $this->assertDatabaseCount('traffic_events', 1);
        $this->workerClip = 'other-clip';
        $this->finishRun($this->runFor('second', 'other-clip'), 'other-clip');
        $this->assertDatabaseCount('traffic_events', 2);
    }

    public function test_no_events_or_only_yellow_candidates_do_not_open_a_red_light_case(): void
    {
        Storage::fake('local');
        $this->fakeWorker(function ($report) {
            if ($this->workerClip === 'no-event') {
                $report['events'] = [];
                $report['violations'] = 0;
            } else {
                $report['events'][0]['light_state'] = 'yellow';
            }
            return $report;
        });
        $this->finishRun($this->runFor('yellow'));
        $this->workerClip = 'no-event';
        $this->finishRun($this->runFor('none', 'no-event'), 'no-event');
        $this->assertDatabaseCount('traffic_events', 0);
    }

    public function test_invalid_evidence_is_never_published_as_a_case(): void
    {
        Storage::fake('local');
        $this->fakeWorker(function ($report) {
            $report['events'][0]['evidence_sha256'] = str_repeat('0', 64);
            return $report;
        });
        $run = $this->runFor('bad-photo');
        $job = new AnalyzeRedlight($run->id);
        Storage::disk('local')->put($run->folder().'/input', 'sample-clip');
        try {
            $job->handle(app(RedlightWorker::class));
            $this->fail('An invalid photo must fail the run.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('digest mismatch', $e->getMessage());
            $job->failed($e);
        }
        $this->assertDatabaseCount('traffic_events', 0);
        $this->assertSame('failed', $run->fresh()->status);
    }

    public function test_confirmation_missing_photo_and_revoked_operator_session(): void
    {
        Storage::fake('local');
        $this->fakeWorker();
        $run = $this->runFor('confirm');
        $this->finishRun($run);
        $event = TrafficEvent::sole();
        $page = '/van-hanh/canh-bao/'.$event->id;
        $user = $this->operator();
        $this->login($user);
        $this->post($page.'/xac-minh', ['status' => 'confirmed'])->assertRedirect($page);
        $this->assertDatabaseHas('traffic_event_actions', ['event_id' => $event->id, 'actor_id' => $user->id, 'from_status' => 'suspected', 'to_status' => 'confirmed']);
        Storage::disk('local')->delete($event->evidencePath());
        $this->get($page)->assertOk()->assertSee('Ảnh bằng chứng hiện không khả dụng')->assertSee('Đã xác nhận');
        $this->get($page.'/anh')->assertNotFound();
        $user->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson($page)->assertForbidden();
    }

    public function test_operator_dashboard_feed_contains_only_persisted_red_light_events(): void
    {
        $this->fakeWorker();
        $run = $this->runFor('feed');
        Storage::fake('local');
        $this->finishRun($run);
        $operator = $this->operator();
        $this->login($operator);
        $this->getJson('/api/v1/red-light/events')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('count_24h', 1)
            ->assertJsonPath('pending', 1)
            ->assertJsonPath('events.0.id', TrafficEvent::sole()->id)
            ->assertJsonPath('events.0.status', 'suspected')
            ->assertJsonPath('events.0.source_kind', 'sample');
    }

    public function test_live_candidates_reach_the_history_and_saved_lines_replace_the_suggestion(): void
    {
        Storage::fake('local');
        $jpeg = base64_encode(base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true));
        $key = str_repeat('a', 32);
        $event = ['id' => 'sdot_cmr0003-A-7-120', 'vehicle' => 'car', 't' => 8.4, 'track' => 7, 'image' => $jpeg,
            'approach' => 'A', 'light' => 'red', 'vehicle_conf' => .88, 'red_duration_s' => 3.2];
        config(['redlight.url' => 'http://worker.test']);
        Http::fake([
            'worker.test/live/cameras' => Http::response(['CMR-0003' => ['name' => 'x', 'source' => 'SDOT', 'points' => [[0.1, 0.1], [0.2, 0.1], [0.15, 0.3], [0.5, 0.1], [0.55, 0.2]]]]),
            'worker.test/live' => Http::response(['id' => $key]),
            'worker.test/live/'.$key.'*' => Http::response(['phase' => 'running', 'camera' => 'CMR-0003', 'version' => 3, 'count' => 2,
                'events' => [$event, ['light' => 'yellow'] + $event + ['id' => 'x']]]),
        ]);
        $this->login($this->operator());
        $this->postJson('/api/v1/red-light/live', ['camera' => 'CMR-0003'])->assertCreated();
        // A session is owned by the browser session id, which the test client does not keep between requests:
        // feed the poll result to the recorder directly, twice, as the worker repeats its latest events.
        $record = fn (array $events) => (fn () => $this->record($key, 'CMR-0003', $events))->call(app(\App\Http\Controllers\RedlightLiveController::class));
        $record([$event, ['light' => 'yellow', 'id' => 'x'] + $event]);
        $record([$event]);
        $this->assertDatabaseCount('traffic_events', 1);
        $stored = TrafficEvent::firstOrFail();
        $this->assertSame(['red_light_violation', 'live', 'CMR-0003', 8400], [$stored->event_type, $stored->source_kind, $stored->camera, (int) $stored->video_time_ms]);
        $this->get('/van-hanh/canh-bao/'.$stored->id)->assertOk()->assertSee('Camera trực tiếp')->assertSee('từ lúc mở camera trực tiếp');
        $this->get('/van-hanh/canh-bao/'.$stored->id.'/anh')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $points = [[0.3, 0.4], [0.6, 0.4], [0.45, 0.7], [0.7, 0.1], [0.74, 0.18]];
        $this->postJson('/api/v1/red-light/live/lines/NOT-A-CAMERA', ['points' => $points])->assertNotFound();
        $this->postJson('/api/v1/red-light/live/lines/CMR-0003', ['points' => [[0.3, 0.4]]])->assertStatus(422);
        $this->postJson('/api/v1/red-light/live/lines/CMR-0003', ['points' => $points])->assertOk()->assertJsonPath('data.by', 'Son');
        $this->getJson('/api/v1/red-light/live/cameras')->assertOk()
            ->assertJsonPath('CMR-0003.points', $points)->assertJsonPath('CMR-0003.saved.by', 'Son');
    }

    public function test_internal_accounts_are_provisioned_without_public_registration(): void
    {
        $this->artisan('airscope:operator', ['email' => 'NEW@example.test', '--name' => 'Người duyệt'])
            ->expectsQuestion('Mật khẩu nội bộ (ít nhất 12 ký tự, không hiển thị)', 'only-a-test-password')
            ->expectsQuestion('Nhập lại mật khẩu', 'only-a-test-password')->assertSuccessful();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertTrue($user->canOperate());
        $this->assertNotSame('only-a-test-password', $user->password);
        $this->login($user);
        $this->get('/dashboard')->assertSee('data-operator="yes"', false);
        $this->post('/dang-xuat');
        $this->get('/dashboard')->assertSee('data-operator="no"', false);
    }
}
