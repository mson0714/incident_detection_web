<?php

namespace Tests\Feature;

use App\Models\TrafficEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccidentEventsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'worker_event_id' => 'test2:1',
            'camera' => 'test2',
            'source_kind' => 'sample',
            'timestamp_start' => 7.5,
            'timestamp_end' => 10.5,
            'incident_score' => 0.956,
            'bbox' => ['x1' => 231, 'y1' => 120, 'x2' => 471, 'y2' => 360],
            'rule' => ['reason' => 'verified', 'keep_ratio' => 1.0],
        ], $override);
    }

    private function operator(): User
    {
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        return $user;
    }

    private function ingest(?array $data = null, string $token = 'secret')
    {
        config(['accident.api_token' => 'secret']);

        return $this->withToken($token)->postJson('/api/v1/accident/events', $data ?? $this->payload());
    }

    public function test_ingest_fails_closed_without_or_with_a_wrong_token(): void
    {
        config(['accident.api_token' => null]);
        $this->postJson('/api/v1/accident/events', $this->payload())->assertStatus(503);
        $this->ingest(token: 'wrong')->assertUnauthorized();
        $this->assertDatabaseCount('traffic_events', 0);
    }

    public function test_a_confirmed_accident_is_stored_once_per_camera_and_worker_event(): void
    {
        $first = $this->ingest()->assertCreated()->assertJsonPath('created', true);
        $again = $this->ingest()->assertOk()->assertJsonPath('created', false);
        $this->assertSame($first->json('id'), $again->json('id'));

        $event = TrafficEvent::sole();
        $this->assertSame('traffic_accident', $event->event_type);
        $this->assertSame('suspected', $event->status);
        $this->assertSame(10500, $event->video_time_ms);
        $this->assertEquals(0.956, (float) $event->vehicle_confidence);
        $this->assertSame(7.5, $event->detail['timestamp_start']);
        $this->assertNull($event->acknowledged_at);

        $this->ingest($this->payload(['camera' => 'test3']))->assertCreated();
        $this->assertDatabaseCount('traffic_events', 2);
    }

    public function test_invalid_events_are_rejected(): void
    {
        $this->ingest($this->payload(['incident_score' => 1.4]))->assertUnprocessable();
        $this->ingest($this->payload(['timestamp_end' => 3]))->assertUnprocessable();
        $this->ingest($this->payload(['source_kind' => 'tv']))->assertUnprocessable();
        $this->ingest($this->payload(['bbox' => ['x1' => 1]]))->assertUnprocessable();
        $this->assertDatabaseCount('traffic_events', 0);
    }

    public function test_evidence_image_is_kept_privately_and_served_to_operators_only(): void
    {
        Storage::fake('local');
        config(['accident.api_token' => 'secret']);
        $jpeg = UploadedFile::fake()->createWithContent('evidence.jpg', base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true));
        $id = $this->withToken('secret')->post('/api/v1/accident/events', $this->payload() + ['evidence' => $jpeg], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        Storage::disk('local')->assertExists('accident/'.$id.'/evidence.jpg');

        $this->get('/van-hanh/canh-bao/'.$id.'/anh')->assertRedirect('/dang-nhap');
        $this->actingAs($this->operator())->get('/van-hanh/canh-bao/'.$id.'/anh')->assertOk();
    }

    public function test_events_feed_lists_unseen_alerts_and_an_operator_can_mark_one_seen(): void
    {
        $id = $this->ingest()->json('id');
        $this->getJson('/api/v1/accident/events')->assertUnauthorized();

        $operator = $this->operator();
        $this->actingAs($operator)->getJson('/api/v1/accident/events')->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('count_24h', 1)->assertJsonPath('pending', 1)
            ->assertJsonCount(1, 'unseen')->assertJsonPath('unseen.0.id', $id);

        $this->actingAs($operator)->postJson('/api/v1/accident/events/'.$id.'/seen')->assertOk();
        $this->actingAs($operator)->getJson('/api/v1/accident/events')->assertJsonCount(0, 'unseen')
            ->assertJsonPath('pending', 1);
        $this->assertNotNull(TrafficEvent::find($id)->acknowledged_at);
    }

    public function test_only_accident_events_can_be_marked_seen_through_this_route(): void
    {
        $id = str_repeat('a', 64);
        $this->actingAs($this->operator())->postJson('/api/v1/accident/events/'.$id.'/seen')->assertNotFound();
    }

    public function test_the_review_screens_handle_an_accident(): void
    {
        $id = $this->ingest()->json('id');
        $operator = $this->operator();
        $this->actingAs($operator)->get('/van-hanh/canh-bao')->assertOk()->assertSee('Tai nạn')
            ->assertSee('TAI NẠN · MŨ BẢO HIỂM · VƯỢT ĐÈN ĐỎ · NGẬP LỤT')->assertSee('Xác nhận ở giây')->assertSee('/dashboard#incident-accident', false);
        $this->actingAs($operator)->get('/van-hanh/canh-bao?type=traffic_accident')->assertOk()->assertSee('Xác nhận ở giây');
        $this->actingAs($operator)->get('/van-hanh/canh-bao/'.$id)->assertOk()
            ->assertSee('ACCIDENT AI')->assertSee('Vùng nghi vấn');
        $this->actingAs($operator)->post('/van-hanh/canh-bao/'.$id.'/xac-minh', ['status' => 'confirmed'])
            ->assertRedirect();
        $this->assertSame('confirmed', TrafficEvent::find($id)->status);
    }

    public function test_detail_page_shows_vn_intake_time_and_rejects_overlong_filter_and_notes_without_truncating(): void
    {
        $id = $this->ingest()->json('id');
        $event = TrafficEvent::findOrFail($id);
        $event->forceFill(['created_at' => \Carbon\Carbon::parse('2026-12-15 15:34:11', 'UTC')])->save();
        $operator = $this->operator();

        $this->actingAs($operator)->get('/van-hanh/canh-bao/'.$id)
            ->assertOk()
            ->assertSee('15/12/2026 22:34:11 (VN)')
            ->assertSee('data-max-length="1000"', false)
            ->assertDontSee('maxlength="1000"', false);

        $this->actingAs($operator)->get('/van-hanh/canh-bao')
            ->assertOk()
            ->assertSee('data-max-length="200"', false)
            ->assertDontSee('maxlength="200"', false);

        $over200 = str_repeat('C', 201);
        $this->actingAs($operator)->getJson('/van-hanh/canh-bao?camera='.$over200)
            ->assertStatus(422)->assertJsonValidationErrors('camera');

        $over1000 = str_repeat('N', 1000).'Z';
        $this->actingAs($operator)->postJson('/van-hanh/canh-bao/'.$id.'/xac-minh', [
            'status' => 'false_positive',
            'note' => $over1000,
        ])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->actingAs($operator)->postJson('/van-hanh/canh-bao/'.$id.'/ghi-chu', [
            'note' => $over1000,
        ])->assertStatus(422)->assertJsonValidationErrors('note');

        $event->refresh();
        $this->assertSame('suspected', $event->status);
        $this->assertSame(0, $event->actions()->count());

        $multilineExact1000 = str_repeat('N', 990).str_repeat("\r\n", 5).str_repeat('M', 5);
        $this->actingAs($operator)->post('/van-hanh/canh-bao/'.$id.'/ghi-chu', [
            'note' => $multilineExact1000,
        ])->assertRedirect();
        $this->assertSame(1, $event->actions()->count());
    }
}
