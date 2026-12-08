<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark Core Parking Configuration (Extensible Catalog)
    |--------------------------------------------------------------------------
    */

    'vehicle_categories' => [
        'motorcycle' => 'Motorcycle',
        'car' => 'Standard Car',
        'suv' => 'SUV / MPV',
        'truck' => 'Truck / Commercial',
        'ev' => 'Electric Vehicle (EV)',
    ],

    'location_statuses' => [
        'operational' => 'Operational',
        'attention' => 'Attention Required',
        'maintenance' => 'Maintenance',
        'inactive' => 'Inactive',
        'suspended' => 'Suspended',
    ],

    'area_statuses' => [
        'active' => 'Active',
        'maintenance' => 'Maintenance',
        'inactive' => 'Inactive',
    ],

    'slot_statuses' => [
        'available' => 'Available',
        'occupied' => 'Occupied',
        'reserved' => 'Reserved',
        'maintenance' => 'Maintenance',
        'disabled' => 'Disabled',
    ],

    'gate_types' => [
        'entry' => 'Entry',
        'exit' => 'Exit',
        'bidirectional' => 'Bidirectional',
    ],

    'gate_operational_statuses' => [
        'operational' => 'Operational',
        'maintenance' => 'Maintenance',
        'fault' => 'Fault Detected',
        'emergency_open' => 'Emergency Open',
        'inactive' => 'Inactive',
    ],

    'gate_connection_statuses' => [
        'online' => 'Online',
        'offline' => 'Offline',
        'degraded' => 'Degraded',
    ],

    'pricing_models' => [
        'flat' => 'Flat Rate',
        'hourly' => 'Hourly Rate',
        'progressive' => 'Progressive Tiered',
    ],

    'days_of_week' => [
        'mon',
        'tue',
        'wed',
        'thu',
        'fri',
        'sat',
        'sun',
    ],

    'photo_upload' => [
        'disk' => 'public',
        'directory' => 'locations',
        'max_kb' => 2048,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
    ],
];
