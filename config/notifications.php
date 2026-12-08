<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark Centralized Notification & Event Center Configuration
    |--------------------------------------------------------------------------
    */

    'categories' => [
        'parking',
        'payment',
        'reservation',
        'vehicle',
        'gate',
        'iot',
        'security',
        'system',
        'maintenance',
    ],

    'priorities' => [
        'info',
        'success',
        'warning',
        'critical',
    ],

    // Critical security notifications cannot be opted out by user preferences
    'mandatory_categories' => [
        'security',
    ],

    // Cooldown window (seconds) to deduplicate repeating identical alert events
    'dedupe_cooldown_seconds' => (int) env('NUSAPARK_NOTIFICATION_DEDUPE_SECONDS', 300),

    // Supported values: 'sync' or 'queue'
    'dispatch_mode' => env('NUSAPARK_NOTIFICATION_DISPATCH', 'sync'),

    'queue_name' => env('NUSAPARK_NOTIFICATION_QUEUE', 'notifications'),

    'max_retries' => (int) env('NUSAPARK_NOTIFICATION_MAX_RETRIES', 3),

    // Polling interval in seconds (WebSocket server not enabled by default)
    'polling_interval_seconds' => (int) env('NUSAPARK_NOTIFICATION_POLLING_SECONDS', 15),
];
