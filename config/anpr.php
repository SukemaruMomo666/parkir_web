<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark ANPR, Camera Capture & Vehicle Recognition Configuration
    |--------------------------------------------------------------------------
    */

    'default_provider' => env('NUSAPARK_ANPR_PROVIDER', 'mock'),

    'storage_disk' => env('NUSAPARK_ANPR_DISK', 'local'),

    'max_file_size_kb' => (int) env('NUSAPARK_ANPR_MAX_KB', 2048),

    'allowed_mimes' => ['jpeg', 'jpg', 'png', 'webp'],

    'retention_days' => (int) env('NUSAPARK_ANPR_RETENTION_DAYS', 30),

    'duplicate_window_seconds' => (int) env('NUSAPARK_ANPR_DUPLICATE_WINDOW', 60),

    'queue_processing' => (bool) env('NUSAPARK_ANPR_QUEUE', false),

    'external_timeout_seconds' => (int) env('NUSAPARK_ANPR_TIMEOUT', 8),

    'external_endpoint' => env('NUSAPARK_ANPR_EXTERNAL_URL', ''),

    'external_api_key' => env('NUSAPARK_ANPR_EXTERNAL_KEY', ''),

    // Policy for vehicles whose normalized plate does not exist in `vehicles` table:
    // allow_guest | manual_review | deny
    'unregistered_vehicle_policy' => env('NUSAPARK_ANPR_UNREGISTERED_POLICY', 'allow_guest'),

    'confidence_thresholds' => [
        'default' => [
            'high' => (float) env('NUSAPARK_ANPR_CONF_HIGH', 85.0),
            'medium' => (float) env('NUSAPARK_ANPR_CONF_MEDIUM', 65.0),
        ],
        'mock' => [
            'high' => (float) env('NUSAPARK_ANPR_MOCK_HIGH', 85.0),
            'medium' => (float) env('NUSAPARK_ANPR_MOCK_MEDIUM', 65.0),
        ],
        'http_external' => [
            'high' => (float) env('NUSAPARK_ANPR_EXTERNAL_HIGH', 88.0),
            'medium' => (float) env('NUSAPARK_ANPR_EXTERNAL_MEDIUM', 70.0),
        ],
    ],

    'plate_validation' => [
        'region' => env('NUSAPARK_PLATE_REGION', 'ID'),
        'patterns' => [
            // Indonesian TNKB: 1-2 area letters, 1-4 digits, optional 1-3 series letters
            'ID' => '/^[A-Z]{1,2}\s?[0-9]{1,4}(\s?[A-Z]{1,3})?$/',
            'GENERIC' => '/^[A-Z0-9\s\-]{3,16}$/',
        ],
    ],
];
