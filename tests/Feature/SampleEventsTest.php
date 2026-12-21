<?php

namespace Tests\Feature;

use App\Models\TrafficEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Video-test clips replayed by a signed-in operator are stored like camera events (source "Clip mẫu"). */
class SampleEventsTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('local');
        config(['telegram.token' => 'TESTTOKEN', 'telegram.chat_id' => '123']);
    }

    private function operator(): User
    {
        $user = User::factory()->create(['password' => 'only-a-test-password']);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();

        return $user;
    }

    private function accident(array $override = [])
    {
        $data = array_merge([
            'clip' => 'test1', 'run' => 'run-0001-abcd', 'alarm_index' => 0, 't' => 7.0, 'first_hit' => 4.5, 'score' => 0.99,
            'bbox' => ['x1' => 10, 'y1' => 20, 'x2' => 110, 'y2' => 120],
            'evidence' => UploadedFile::fake()->createWithContent('evidence.jpg', base64_decode(self::JPEG, true)),
        ], $override);

        return $this->actingAs($this->operator())->post('/api/v1/accident/events/sample', array_filter($data, fn ($v) => $v !== false), ['Accept' => 'application/json']);
    }

    public function test_a_replayed_accident_clip_is_saved_as_a_sample_event_and_sent_to_telegram(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $id = $this->accident()->assertCreated()->json('id');

        $event = TrafficEvent::findOrFail($id);
        $this->assertSame(['traffic_accident', 'test1', 'sample', 'suspected', 7000], [$event->event_type, $event->camera, $event->source_kind, $event->status, $event->video_time_ms]);
        Storage::disk('local')->assertExists('accident/'.$id.'/evidence.jpg');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto'));
    }

    public function test_the_same_playback_never_creates_a_second_event_but_a_new_run_does(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->accident()->assertCreated();
        $this->accident()->assertOk()->assertJson(['created' => false]);
        $this->accident(['run' => 'run-0002-abcd'])->assertCreated();

        $this->assertSame(2, TrafficEvent::count());
    }

    public function test_only_signed_in_operators_can_save_sample_events(): void
    {
        $this->postJson('/api/v1/accident/events/sample', ['clip' => 'test1'])->assertUnauthorized();
        $this->postJson('/api/v1/flood/events/sample', ['clip' => 'x'])->assertUnauthorized();
        $this->assertSame(0, TrafficEvent::count());
    }

    public function test_bad_input_is_rejected(): void
    {
        $this->accident(['clip' => '../etc'])->assertStatus(422);
        $this->accident(['first_hit' => 9.0])->assertStatus(422);
        $this->accident(['score' => 1.5])->assertStatus(422);
        $this->assertSame(0, TrafficEvent::count());
    }

    public function test_a_replayed_flood_clip_is_saved_with_the_confirmation_second(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $id = $this->actingAs($this->operator())->postJson('/api/v1/flood/events/sample', [
            'clip' => 'storm-sewer-flood-clip1', 'run' => 'run-0001-abcd', 'alarm_index' => 0, 't' => 10.0, 'first_hit' => 4.0, 'score' => 0.989,
            'rule' => ['threshold' => 0.9, 'open_k' => 3, 'open_n' => 4, 'model' => 'clip'],
        ])->assertCreated()->json('id');

        $event = TrafficEvent::findOrFail($id);
        $this->assertSame(['flood', 'sample', 10000], [$event->event_type, $event->source_kind, $event->video_time_ms]);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'ngập lụt'));
    }
}
