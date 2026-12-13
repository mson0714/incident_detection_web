<?php

return [
    // Fail closed until a private worker token has been configured. The live worker (ml/flood/live_worker.py,
    // scripts/run-flood-worker.ps1) uses the same token both ways: web -> worker commands, worker -> POST /api/v1/flood/events.
    'api_token' => env('FLOOD_API_TOKEN'),
    'worker_url' => env('FLOOD_WORKER_URL', 'http://127.0.0.1:8094'),
    'max_evidence_kb' => (int) env('FLOOD_EVIDENCE_MAX_KB', 3072),
];
