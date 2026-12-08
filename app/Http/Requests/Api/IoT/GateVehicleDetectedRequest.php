<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;

class GateVehicleDetectedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gate_id' => ['nullable', 'integer'],
            'sensor_type' => ['nullable', 'string', 'max:50'],
            'distance_cm' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'capture_status' => ['nullable', 'string', 'max:32'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'camera_status' => ['nullable', 'string', 'max:32'],
            'sensor_status' => ['nullable', 'string', 'max:32'],
            'simulated' => ['nullable', 'boolean'],
        ];
    }
}
