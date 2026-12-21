<?php

namespace Tests\Feature;

use App\Models\TrafficEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramAlertTest extends TestCase
{
    use RefreshDatabase;

    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('local');
        config(['accident.api_token' => 'secret', 'flood.api_token' => 'secret', 'telegram.token' => 'TESTTOKEN', 'telegram.chat_id' => '123']);
    }

    private function accident(array $override = [])
    {
        $data = array_merge([
            'worker_event_id' => 'live:1', 'camera' => 'CMR-0398', 'source_kind' => 'live',
            'timestamp_start' => 20, 'timestamp_end' => 24.5, 'incident_score' => 0.986,
            'evidence' => UploadedFile::fake()->createWithContent('evidence.jpg', base64_decode(self::JPEG, true)),
        ], $override);

        return $this->withToken('secret')->post('/api/v1/accident/events', array_filter($data, fn ($value) => $value !== false), ['Accept' => 'application/json']);
    }

    public function test_a_new_accident_sends_the_photo_with_a_caption(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->accident()->assertCreated();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/botTESTTOKEN/sendPhoto')
            && str_contains(collect($request->data())->firstWhere('name', 'caption')['contents'] ?? '', 'CMR-0398'));
    }

    public function test_the_caption_names_the_camera_its_place_and_the_time(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-21 03:50:12', 'UTC'));

        $this->accident(['evidence' => false])->assertCreated();

        Http::assertSent(fn ($request) => str_contains($request['text'], 'Camera: CMR-0398 · Fairview Ave & Denny Way EW')
            && str_contains($request['text'], 'Vị trí: Seattle')
            && str_contains($request['text'], 'Lúc: 10:50:12 21/12/2026 (giờ Việt Nam)'));
    }

    public function test_without_a_photo_it_sends_a_text_message(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->accident(['evidence' => false])->assertCreated();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && str_contains($request['text'], '99%'));
    }

    public function test_nothing_is_sent_when_telegram_is_not_configured(): void
    {
        Http::fake();
        config(['telegram.token' => null]);

        $this->accident()->assertCreated();

        Http::assertNothingSent();
        $this->assertSame(1, TrafficEvent::count());
    }

    public function test_a_retried_event_is_not_sent_again(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->accident()->assertCreated();
        $this->accident()->assertOk()->assertJson(['created' => false]);

        Http::assertSentCount(1);
    }

    public function test_a_telegram_failure_never_breaks_saving_the_event(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $this->accident()->assertCreated();

        $this->assertSame(1, TrafficEvent::count());
    }

    public function test_the_same_camera_is_not_messaged_twice_within_the_gap(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->accident()->assertCreated();
        $this->accident(['worker_event_id' => 'live:2'])->assertCreated();

        Http::assertSentCount(1);
        $this->assertSame(2, TrafficEvent::count());
    }

    public function test_a_flood_event_is_sent_too(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

        $this->withToken('secret')->postJson('/api/v1/flood/events', [
            'worker_event_id' => 'live:f1', 'camera' => 'CMR-0392', 'source_kind' => 'live',
            'timestamp_start' => 30, 'incident_score' => 0.95,
        ])->assertCreated();

        Http::assertSent(fn ($request) => str_contains($request['text'], 'ngập lụt') && str_contains($request['text'], 'CMR-0392'));
    }
}
