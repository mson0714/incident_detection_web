<?php

return [
    'url' => env('HELMET_WORKER_URL', 'http://127.0.0.1:8092'),
    'token' => env('HELMET_API_TOKEN', ''),
    'max_mb' => (int) env('HELMET_WEB_MAX_MB', 12),
    'timeout' => (int) env('HELMET_WORKER_TIMEOUT', 60),
    // Bearer token the worker sends with confirmed live events (POST /api/v1/helmet/live/events).
    // The worker reads the same HELMET_EVENTS_TOKEN from this .env.
    'events_token' => env('HELMET_EVENTS_TOKEN', ''),
    'sample' => [
        // Frame at 2.3 s of public/media/helmet-nohelmet-closeup.mp4 (Pexels 37247221): one rider without a helmet.
        'path' => env('HELMET_DEMO_IMAGE', base_path('ml/helmet_detection/samples/nohelmet-closeup.jpg')),
        'sha256' => env('HELMET_DEMO_SHA256', '71a12da1c2f28259ddf51786be74a0ae71bd9f14d6113a6d778a9d6bf350f59e'),
        'camera' => 'DEMO-HLM-01',
        'source' => 'Pexels 37247221 · khung 2,3 giây',
        'note' => 'Ảnh mẫu cục bộ để kiểm tra luồng demo; không phải camera trực tiếp.',
    ],
];
