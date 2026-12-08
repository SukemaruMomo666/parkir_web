<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceHeartbeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_time' => ['nullable', 'date'],
            'firmware_version' => ['nullable', 'string', 'max:32'],
            'connection_status' => ['nullable', 'string', Rule::in(['online', 'degraded'])],
            'uptime_seconds' => ['nullable', 'integer', 'min:0'],
            'device_condition' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'ip'],
            'local_ip' => ['nullable', 'ip'],
            'network' => ['nullable', 'array'],
            'cpu_temp' => ['nullable', 'numeric', 'between:-40,150'],
            'free_heap' => ['nullable', 'integer', 'min:0'],
            'rssi' => ['nullable', 'integer', 'between:-120,0'],
            'voltage' => ['nullable', 'numeric', 'between:0,48'],
            'sensor_state' => ['nullable', 'string', 'max:32'],
            'servo_angle' => ['nullable', 'integer', 'min:0', 'max:180'],
        ];
    }
}
