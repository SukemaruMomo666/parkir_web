<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceTelemetryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'iot_device_id' => $this->iot_device_id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'gate_id' => $this->gate_id,
            'idempotency_key' => $this->idempotency_key,
            'metric_type' => $this->metric_type,
            'metric_value' => $this->metric_value,
            'cpu_temp' => $this->cpu_temp !== null ? (float) $this->cpu_temp : null,
            'free_heap' => $this->free_heap,
            'rssi' => $this->rssi,
            'voltage' => $this->voltage !== null ? (float) $this->voltage : null,
            'sensor_state' => $this->sensor_state,
            'servo_angle' => $this->servo_angle,
            'payload' => $this->payload_json ?? [],
            'recorded_at' => $this->recorded_at?->toIso8601String(),
            'device_measured_at' => $this->device_measured_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
