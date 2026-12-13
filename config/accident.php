<?php

return [
    // Fail closed until a private worker token has been configured (the AI service posts events with it).
    'api_token' => env('ACCIDENT_API_TOKEN'),
    // Live worker (ml/accident/live_worker.py, scripts/run-accident-worker.ps1): the web asks it to watch one camera; it authenticates with the same token.
    'worker_url' => env('ACCIDENT_WORKER_URL', 'http://127.0.0.1:8093'),
    'max_evidence_kb' => (int) env('ACCIDENT_EVIDENCE_MAX_KB', 3072),
];
