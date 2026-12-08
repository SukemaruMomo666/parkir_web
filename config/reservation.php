<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark Reservation & Real-Time Availability Configuration
    |--------------------------------------------------------------------------
    */

    'payment_timeout_minutes' => (int) env('NUSAPARK_RESERVATION_PAYMENT_TIMEOUT_MINUTES', 15),

    'max_advance_days' => (int) env('NUSAPARK_RESERVATION_MAX_ADVANCE_DAYS', 7),

    'min_duration_minutes' => (int) env('NUSAPARK_RESERVATION_MIN_DURATION_MINUTES', 60),

    'max_duration_minutes' => (int) env('NUSAPARK_RESERVATION_MAX_DURATION_MINUTES', 1440),

    'early_checkin_minutes' => (int) env('NUSAPARK_RESERVATION_EARLY_CHECKIN_MINUTES', 30),

    'late_checkin_grace_minutes' => (int) env('NUSAPARK_RESERVATION_LATE_GRACE_MINUTES', 30),

    // Supported values: 'operator_review', 'regular_parking', 'deny'
    'out_of_schedule_policy' => env('NUSAPARK_RESERVATION_OUT_OF_SCHEDULE_POLICY', 'operator_review'),

    'cancellation_cutoff_minutes' => (int) env('NUSAPARK_RESERVATION_CANCELLATION_CUTOFF_MINUTES', 60),

    'qr_hmac_secret' => env('NUSAPARK_RESERVATION_QR_SECRET', env('APP_KEY', 'nusapark-reservation-secret-key')),

    'polling_interval_seconds' => (int) env('NUSAPARK_AVAILABILITY_POLLING_SECONDS', 15),
];
