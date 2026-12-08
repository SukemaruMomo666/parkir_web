<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\ParkingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceAuthApiController extends Controller
{
    public function heartbeat(Request $request): JsonResponse
    {
        /** @var IoTDevice $device */
        $device = $request->attributes->get('iot_device');

        $validated = $request->validate([
            'cpu_temp' => ['nullable', 'numeric'],
            'free_heap' => ['nullable', 'integer', 'min:0'],
            'rssi' => ['nullable', 'integer'],
            'voltage' => ['nullable', 'numeric'],
            'sensor_state' => ['nullable', 'string', 'max:32'],
            'servo_angle' => ['nullable', 'integer', 'min:0', 'max:180'],
        ]);

        $telemetry = DeviceTelemetry::create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'cpu_temp' => $validated['cpu_temp'] ?? null,
            'free_heap' => $validated['free_heap'] ?? null,
            'rssi' => $validated['rssi'] ?? null,
            'voltage' => $validated['voltage'] ?? null,
            'sensor_state' => $validated['sensor_state'] ?? null,
            'servo_angle' => $validated['servo_angle'] ?? null,
            'recorded_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Heartbeat recorded.',
            'data' => [
                'device_code' => $device->device_code,
                'telemetry_id' => $telemetry->id,
            ],
        ]);
    }

    public function recordEvent(Request $request): JsonResponse
    {
        /** @var IoTDevice $device */
        $device = $request->attributes->get('iot_device');

        $validated = $request->validate([
            'gate_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'event_type' => ['required', 'string', 'max:50'],
            'plate_number' => ['nullable', 'string', 'max:20'],
            'confidence_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        if (isset($validated['location_id']) && (int) $validated['location_id'] !== (int) $device->location_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: Device is not authorized for the specified location.',
            ], 403);
        }

        $targetGateId = $validated['gate_id'] ?? $device->gate_id;
        if ($targetGateId !== null) {
            $gate = ParkingGate::withoutVendorScope()->find((int) $targetGateId);
            if (! $gate || (int) $gate->vendor_id !== (int) $device->vendor_id || (int) $gate->location_id !== (int) $device->location_id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden: Device is not authorized for the specified gate.',
                ], 403);
            }
        }

        $event = GateEvent::create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'gate_id' => $targetGateId,
            'iot_device_id' => $device->id,
            'event_type' => $validated['event_type'],
            'plate_number' => $validated['plate_number'] ?? null,
            'confidence_score' => $validated['confidence_score'] ?? null,
            'occurred_at' => now(),
        ]);

        DeviceLog::create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $targetGateId,
            'log_level' => 'info',
            'event_type' => $validated['event_type'],
            'message' => "Gate event [{$validated['event_type']}] recorded by [{$device->device_code}].",
            'logged_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $event,
        ], 201);
    }
}
