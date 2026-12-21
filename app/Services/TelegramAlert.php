<?php

namespace App\Services;

use App\Http\Controllers\CctvController;
use App\Models\TrafficEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Sends a stored accident or flood event to a Telegram chat: the evidence photo with a short caption (or the caption alone when
 * there is no photo). One-way only, no bot commands. A failure is logged and swallowed, because an alert must never break
 * saving the event. The HTTP client's own error text contains the bot token in the URL, so it is never logged.
 */
class TelegramAlert
{
    private const KINDS = [
        'traffic_accident' => ['🚨', 'Phát hiện nghi vấn tai nạn giao thông', 'Độ tin cậy'],
        'flood' => ['🌊', 'Phát hiện nghi vấn ngập lụt', 'P(ngập) cao nhất'],
    ];

    public function enabled(): bool
    {
        return filled(config('telegram.token')) && filled(config('telegram.chat_id'));
    }

    public function sendForEvent(string $eventId): bool
    {
        $event = TrafficEvent::find($eventId);
        if (! $event || ! isset(self::KINDS[$event->event_type]) || ! $this->enabled()) {
            return false;
        }
        $gap = max(0, (int) config('telegram.min_gap_sec'));
        if ($gap > 0 && ! Cache::add('telegram-alert:'.$event->event_type.':'.$event->camera, 1, $gap)) {
            return false;
        }

        try {
            $caption = $this->caption($event);
            $base = 'https://api.telegram.org/bot'.config('telegram.token');
            $path = Storage::disk('local')->path($event->evidencePath());
            $request = Http::timeout((int) config('telegram.timeout'));
            $response = is_file($path)
                ? $request->attach('photo', file_get_contents($path), 'evidence.jpg')->post($base.'/sendPhoto', ['chat_id' => config('telegram.chat_id'), 'caption' => $caption])
                : $request->post($base.'/sendMessage', ['chat_id' => config('telegram.chat_id'), 'text' => $caption]);
            if (! $response->successful()) {
                Log::warning('Telegram alert not sent', ['event' => $event->id, 'status' => $response->status(), 'error' => $response->json('description')]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Telegram alert failed', ['event' => $event->id, 'type' => $exception::class]);

            return false;
        }
    }

    public function caption(TrafficEvent $event): string
    {
        [$icon, $title, $scoreLabel] = self::KINDS[$event->event_type];
        $live = $event->source_kind === 'live';
        $camera = $this->cameraInfo($event->camera);
        $zone = (string) config('telegram.timezone');
        $at = $event->created_at?->copy()->setTimezone($zone);
        $lines = [
            $icon.' '.$title,
            'Camera: '.$event->camera.($camera ? ' · '.$camera['name'] : ''),
        ];
        if ($camera && $camera['region'] !== '') {
            $lines[] = 'Vị trí: '.$camera['region'];
        }
        $lines[] = 'Lúc: '.($at ? $at->format('H:i:s d/m/Y').' (giờ '.($zone === 'Asia/Ho_Chi_Minh' ? 'Việt Nam' : $zone).')' : 'không rõ');
        $lines[] = ($live ? 'Sau ' : 'Giây ').number_format($event->video_time_ms / 1000, 1, ',', '').($live ? ' giây theo dõi' : ' trong video');
        $lines[] = $scoreLabel.': '.round($event->vehicle_confidence * 100).'%';
        $lines[] = 'Nguồn: '.$event->sourceLabel();
        $lines[] = 'Mô hình chỉ báo nghi vấn, cần người xem lại trước khi xác nhận.';
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($host && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            $lines[] = url('/van-hanh/canh-bao/'.$event->id);
        }

        return implode("\n", $lines);
    }

    /** Name and place of a camera from the live catalog; null for ids that are not in it (for example a video-test clip). */
    private function cameraInfo(string $id): ?array
    {
        try {
            $row = collect(app(CctvController::class)->catalog())->firstWhere('id', $id);
        } catch (Throwable) {
            return null;
        }

        return $row ? ['name' => (string) ($row['name'] ?? ''), 'region' => (string) ($row['region'] ?? '')] : null;
    }
}
