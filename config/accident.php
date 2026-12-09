<?php

return [
    // Fail closed until a private worker token has been configured (the AI service posts events with it).
    'api_token' => env('ACCIDENT_API_TOKEN'),
    'max_evidence_kb' => (int) env('ACCIDENT_EVIDENCE_MAX_KB', 3072),
];
