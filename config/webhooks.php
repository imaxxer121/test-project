<?php

return [
    'accounts' => [
        'demo-account' => env('WEBHOOK_DEMO_SECRET'),
    ],
    'signature_window_seconds' => 300,
    'delivery_enabled' => env('WEBHOOK_DELIVERY_ENABLED', false),
    'demo_origin' => env('WEBHOOK_DEMO_ORIGIN', 'http://127.0.0.1:8080'),
];
