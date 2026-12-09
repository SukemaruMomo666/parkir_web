<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Restrict CORS explicitly in production using CORS_ALLOWED_ORIGINS.
    | Never enable wildcards ('*') alongside supports_credentials = true.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'CORS_ALLOWED_ORIGINS',
            'http://localhost:1420,http://127.0.0.1:1420,tauri://localhost,http://tauri.localhost,https://nusapark.id,https://app.nusapark.id'
        ))
    ))),

    'allowed_origins_patterns' => env('APP_ENV', 'local') === 'local'
        ? ['#^http://(localhost|127\.0\.0\.1)(:\d+)?$#']
        : [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Origin',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-Device-Id',
        'X-Device-Secret',
        'X-Device-Signature',
        'X-Device-Timestamp',
        'X-Webhook-Signature',
        'Idempotency-Key',
    ],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => (bool) env('CORS_SUPPORTS_CREDENTIALS', false),

];
