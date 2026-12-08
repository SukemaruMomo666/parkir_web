<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIoTDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validTypes = array_keys(config('iot.device_types', []));

        return [
            'location_id' => ['sometimes', 'integer', 'exists:locations,id'],
            'gate_id' => ['nullable', 'integer', 'exists:parking_gates,id'],
            'device_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'device_type' => ['sometimes', 'string', Rule::in($validTypes)],
            'operational_status' => ['sometimes', 'string', Rule::in(['active', 'inactive', 'maintenance', 'disabled', 'fault'])],
            'firmware_version' => ['nullable', 'string', 'max:32'],
            'heartbeat_interval_seconds' => ['sometimes', 'integer', 'min:5', 'max:3600'],
            'local_ip' => ['nullable', 'ip'],
            'mac_address' => ['nullable', 'string', 'max:20'],
            'config_json' => ['nullable', 'array'],
            'metadata_json' => ['nullable', 'array'],
        ];
    }
}
