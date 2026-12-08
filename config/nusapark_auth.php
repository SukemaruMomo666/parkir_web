<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark Central Authentication & Token Configuration
    |--------------------------------------------------------------------------
    */
    'token_ttl_minutes' => [
        'default' => (int) env('NUSAPARK_TOKEN_TTL_MINUTES', 60 * 24 * 30),
        'web' => (int) env('NUSAPARK_WEB_TOKEN_TTL_MINUTES', 60 * 24),
        'desktop' => (int) env('NUSAPARK_DESKTOP_TOKEN_TTL_MINUTES', 60 * 24 * 14),
        'flutter' => (int) env('NUSAPARK_FLUTTER_TOKEN_TTL_MINUTES', 60 * 24 * 7),
        'external' => (int) env('NUSAPARK_EXTERNAL_TOKEN_TTL_MINUTES', 60 * 24 * 90),
    ],

    'password_reset_expire_minutes' => (int) env('NUSAPARK_RESET_EXPIRE_MINUTES', 60),
];
