<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;

class DeviceTelemetryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gate_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'metric_type' => ['nullable', 'string', 'max:50'],
            'data_type' => ['nullable', 'string', 'max:50'],
            'metric_value' => ['nullable', 'string', 'max:120'],
            'value' => ['nullable'],
            'measured_at' => ['nullable', 'date'],
            'device_measured_at' => ['nullable', 'date'],
            'cpu_temp' => ['nullable', 'numeric', 'between:-40,150'],
            'free_heap' => ['nullable', 'integer', 'min:0'],
            'rssi' => ['nullable', 'integer', 'between:-120,0'],
            'voltage' => ['nullable', 'numeric', 'between:0,48'],
            'sensor_state' => ['nullable', 'string', 'max:32'],
            'servo_angle' => ['nullable', 'integer', 'min:0', 'max:180'],
            'payload' => ['nullable', 'array'],
            'readings' => ['nullable', 'array'],
        ];
    }
}
