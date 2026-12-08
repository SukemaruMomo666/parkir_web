<?php

namespace Database\Seeders;

use App\Models\DeviceType;
use Illuminate\Database\Seeder;

class DeviceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            // Phase 6 Standardized Hardware Types
            [
                'code' => 'esp32_controller',
                'name' => 'ESP32 Controller',
                'category' => 'controller',
                'capabilities_json' => ['gpio', 'pwm', 'wifi', 'http_telemetry', 'command_ack'],
                'is_active' => true,
            ],
            [
                'code' => 'esp32_camera',
                'name' => 'ESP32 Camera',
                'category' => 'camera_controller',
                'capabilities_json' => ['vehicle_detection', 'image_capture', 'qr_scan', 'http_telemetry'],
                'is_active' => true,
            ],
            [
                'code' => 'anpr_camera',
                'name' => 'ANPR Camera',
                'category' => 'camera',
                'capabilities_json' => ['plate_ocr', 'snapshot_upload', 'gate_trigger'],
                'is_active' => true,
            ],
            [
                'code' => 'qr_scanner',
                'name' => 'QR Scanner',
                'category' => 'scanner',
                'capabilities_json' => ['qr_decode', 'ticket_validation'],
                'is_active' => true,
            ],
            [
                'code' => 'lcd_display',
                'name' => 'LCD Display',
                'category' => 'display',
                'capabilities_json' => ['spi_display', 'qris_render', 'status_text'],
                'is_active' => true,
            ],
            [
                'code' => 'magnetic_sensor',
                'name' => 'Magnetic Sensor',
                'category' => 'sensor',
                'capabilities_json' => ['vehicle_presence', 'pass_confirmation', 'safety_interlock'],
                'is_active' => true,
            ],
            [
                'code' => 'servo_controller',
                'name' => 'Servo Controller',
                'category' => 'actuator',
                'capabilities_json' => ['pwm_barrier_control', 'angle_feedback', 'auto_close'],
                'is_active' => true,
            ],
            [
                'code' => 'iot_gateway',
                'name' => 'IoT Gateway',
                'category' => 'gateway',
                'capabilities_json' => ['local_bridge', 'offline_buffer', 'device_aggregation'],
                'is_active' => true,
            ],

            // Existing Phase 2 Hardware Types (preserved)
            [
                'code' => 'esp32_cam_ov5640',
                'name' => 'ESP32-S3 CAM OV5640',
                'category' => 'camera_controller',
                'capabilities_json' => ['vehicle_detection', 'image_capture', 'anpr', 'qr_scan', 'mqtt', 'ota'],
                'is_active' => true,
            ],
            [
                'code' => 'servo_sg90',
                'name' => 'Servo SG90 Barrier Actuator',
                'category' => 'actuator',
                'capabilities_json' => ['pwm_barrier_control', 'auto_close'],
                'is_active' => true,
            ],
            [
                'code' => 'lcd_st7789',
                'name' => 'LCD ST7789 Payment Display',
                'category' => 'display',
                'capabilities_json' => ['spi_display', 'qris_render', 'status_text'],
                'is_active' => true,
            ],
            [
                'code' => 'local_gateway',
                'name' => 'Desktop Local Gateway Node',
                'category' => 'gateway',
                'capabilities_json' => ['local_mqtt', 'offline_sync', 'external_bridge'],
                'is_active' => true,
            ],
            [
                'code' => 'mikrotik_router',
                'name' => 'MikroTik Site Router',
                'category' => 'network',
                'capabilities_json' => ['vlan_isolation', 'wireguard_vpn', 'routeros_api'],
                'is_active' => true,
            ],
        ];

        foreach ($types as $type) {
            DeviceType::updateOrCreate(['code' => $type['code']], $type);
        }
    }
}
