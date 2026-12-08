<?php

return [
    'url' => env('HELMET_WORKER_URL', 'http://127.0.0.1:8092'),
    'token' => env('HELMET_API_TOKEN', ''),
    'max_mb' => (int) env('HELMET_WEB_MAX_MB', 12),
    'timeout' => (int) env('HELMET_WORKER_TIMEOUT', 60),
    'sample' => [
        'path' => env('HELMET_DEMO_IMAGE', base_path('../helmet_ai/Helmet_CCTV_Expanded_20261117/images/val/cctv_v8_p01_00884d199ce25fbd21e0.jpg')),
        'sha256' => '4e46739d9c599e42a99c236a5c5b02e7e4aa78f1d898758bc3e72edf19133bb9',
        'camera' => 'DEMO-HLM-01',
        'source' => 'Helmet CCTV validation',
        'note' => 'Ảnh mẫu cục bộ để kiểm tra luồng demo; không phải camera trực tiếp.',
    ],
];
