<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NusaPark IoT Device Management & Communication Configuration
    |--------------------------------------------------------------------------
    */

    'heartbeat_timeout_seconds' => (int) env('NUSAPARK_IOT_HEARTBEAT_TIMEOUT', 120),

    'degraded_threshold_seconds' => (int) env('NUSAPARK_IOT_DEGRADED_THRESHOLD', 90),

    'default_heartbeat_interval_seconds' => (int) env('NUSAPARK_IOT_HEARTBEAT_INTERVAL', 30),

    'device_types' => [
        // Phase 6 Standardized Hardware Types
        'esp32_controller' => [
            'label' => 'ESP32 Controller',
            'category' => 'controller',
            'hardware_group' => 'ESP32',
        ],
        'esp32_camera' => [
            'label' => 'ESP32 Camera (OV5640)',
            'category' => 'camera_controller',
            'hardware_group' => 'ESP32-S3 CAM',
        ],
        'anpr_camera' => [
            'label' => 'ANPR Camera',
            'category' => 'camera',
            'hardware_group' => 'ANPR',
        ],
        'qr_scanner' => [
            'label' => 'QR Scanner',
            'category' => 'scanner',
            'hardware_group' => 'QR',
        ],
        'lcd_display' => [
            'label' => 'LCD Display (ST7789)',
            'category' => 'display',
            'hardware_group' => 'LCD',
        ],
        'magnetic_sensor' => [
            'label' => 'Magnetic Sensor',
            'category' => 'sensor',
            'hardware_group' => 'Sensor',
        ],
        'servo_controller' => [
            'label' => 'Servo Controller (SG90)',
            'category' => 'actuator',
            'hardware_group' => 'Servo',
        ],
        'iot_gateway' => [
            'label' => 'IoT Gateway',
            'category' => 'gateway',
            'hardware_group' => 'Gateway',
        ],

        // Legacy Phase 2–4 Compatible Hardware Codes
        'esp32_cam_ov5640' => [
            'label' => 'ESP32-S3 CAM OV5640',
            'category' => 'camera_controller',
            'hardware_group' => 'ESP32-S3 CAM',
        ],
        'servo_sg90' => [
            'label' => 'Servo SG90 Barrier Actuator',
            'category' => 'actuator',
            'hardware_group' => 'Servo',
        ],
        'lcd_st7789' => [
            'label' => 'LCD ST7789 Payment Display',
            'category' => 'display',
            'hardware_group' => 'LCD',
        ],
        'local_gateway' => [
            'label' => 'Desktop Local Gateway Node',
            'category' => 'gateway',
            'hardware_group' => 'Gateway',
        ],
        'mikrotik_router' => [
            'label' => 'MikroTik Site Router',
            'category' => 'network',
            'hardware_group' => 'Network',
        ],
        'barrier_controller' => [
            'label' => 'Barrier Gate Controller',
            'category' => 'controller',
            'hardware_group' => 'PLC',
        ],
        'slot_sensor' => [
            'label' => 'Parking Slot Sensor',
            'category' => 'sensor',
            'hardware_group' => 'Sensor',
        ],
        'guidance_display' => [
            'label' => 'Guidance Display',
            'category' => 'display',
            'hardware_group' => 'Display',
        ],
        'payment_kiosk' => [
            'label' => 'Payment Kiosk',
            'category' => 'kiosk',
            'hardware_group' => 'Kiosk',
        ],
        'edge_gateway' => [
            'label' => 'Edge Telemetry Gateway',
            'category' => 'gateway',
            'hardware_group' => 'Gateway',
        ],
        'loop_detector' => [
            'label' => 'Loop Detector',
            'category' => 'sensor',
            'hardware_group' => 'Sensor',
        ],
        'safety_beam' => [
            'label' => 'Safety Beam Sensor',
            'category' => 'sensor',
            'hardware_group' => 'Sensor',
        ],
    ],

    'telemetry_types' => [
        'magnetic_sensor',
        'servo_status',
        'camera_status',
        'qr_scanner_status',
        'lcd_status',
        'temperature',
        'voltage',
        'network',
        'heartbeat_snapshot',
        'custom',
    ],

    'gate_control' => [
        'default_command_ttl_seconds' => (int) env('NUSAPARK_GATE_COMMAND_TTL', 30),
        'anpr_min_confidence' => (float) env('NUSAPARK_ANPR_MIN_CONFIDENCE', 85.0),
        'auto_close_delay_seconds' => (int) env('NUSAPARK_GATE_AUTO_CLOSE_DELAY', 5),
        'sensor_clear_timeout_seconds' => (int) env('NUSAPARK_GATE_SENSOR_TIMEOUT', 45),
        'anpr_driver' => env('NUSAPARK_ANPR_DRIVER', 'simulated'),
    ],
];
