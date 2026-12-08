<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark Payment & Session Engine Configuration
    |--------------------------------------------------------------------------
    */

    'default_gateway' => env('NUSAPARK_PAYMENT_GATEWAY', 'sandbox'),

    'currency' => 'IDR',

    'payment_expiry_minutes' => (int) env('NUSAPARK_PAYMENT_EXPIRY_MINUTES', 15),

    'exit_grace_after_payment_minutes' => (int) env('NUSAPARK_EXIT_GRACE_AFTER_PAYMENT_MINUTES', 15),

    'allow_duplicate_active_sessions' => (bool) env('NUSAPARK_ALLOW_DUPLICATE_ACTIVE_SESSIONS', false),

    'allow_guest_vehicles_default' => (bool) env('NUSAPARK_ALLOW_GUEST_VEHICLES', true),

    'ticket_hmac_secret' => env('NUSAPARK_TICKET_SECRET', env('APP_KEY', 'nusapark-ticket-secret-key')),

    'gateways' => [
        'sandbox' => [
            'driver' => 'sandbox',
            'label' => 'NusaPark Sandbox Gateway (Mock)',
            'is_sandbox' => true,
            'webhook_secret' => env('NUSAPARK_SANDBOX_WEBHOOK_SECRET', 'nusapark-sandbox-webhook-secret'),
            'signature_header' => 'X-NusaPark-Signature',
        ],
        'qris_national' => [
            'driver' => 'sandbox',
            'label' => 'QRIS National (Sandbox Mode)',
            'is_sandbox' => true,
            'webhook_secret' => env('NUSAPARK_SANDBOX_WEBHOOK_SECRET', 'nusapark-sandbox-webhook-secret'),
            'signature_header' => 'X-NusaPark-Signature',
        ],
        'midtrans' => [
            'driver' => 'sandbox',
            'label' => 'Midtrans Adapter (Sandbox Mode)',
            'is_sandbox' => true,
            'webhook_secret' => env('NUSAPARK_MIDTRANS_WEBHOOK_SECRET', env('NUSAPARK_SANDBOX_WEBHOOK_SECRET', 'nusapark-sandbox-webhook-secret')),
            'signature_header' => 'X-NusaPark-Signature',
        ],
    ],
];
