<?php

return [
    // Alerts to a Telegram chat (accident and flood events only, the two types that raise a popup). Leave the token or the chat id
    // empty and nothing is sent. Both values live in the web .env, never in the repo.
    'token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
    // Seconds to wait for api.telegram.org: a slow network must not hold up anything else.
    'timeout' => (int) env('TELEGRAM_TIMEOUT', 5),
    // At most one message per event type and camera in this many seconds (the old intrusion bot used 15 s).
    'min_gap_sec' => (int) env('TELEGRAM_MIN_GAP_SEC', 10),
    // Time zone of the "Lúc" line in the message (the app itself stores UTC).
    'timezone' => env('TELEGRAM_TIMEZONE', 'Asia/Ho_Chi_Minh'),
];
