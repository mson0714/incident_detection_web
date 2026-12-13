<?php

return [
    // Fail closed until a private worker token has been configured. The live worker (AI repo,
    // scripts/flood/live_worker.py) uses the same token both ways: web -> worker commands, worker -> POST /api/v1/flood/events.
    'api_token' => env('FLOOD_API_TOKEN'),
    'worker_url' => env('FLOOD_WORKER_URL', 'http://127.0.0.1:8094'),
    'max_evidence_kb' => (int) env('FLOOD_EVIDENCE_MAX_KB', 3072),
];
