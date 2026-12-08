<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GateSensorEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gate_id' => ['nullable', 'integer'],
            'parking_session_id' => ['nullable', 'integer'],
            'event_type' => ['required', 'string', Rule::in([
                'vehicle_arrived',
                'vehicle_present',
                'vehicle_passed',
                'loop_triggered',
                'loop_cleared',
                'sensor_timeout_recovery',
            ])],
            'vehicle_present' => ['nullable', 'boolean'],
            'sensor_type' => ['nullable', 'string', 'max:50'],
        ];
    }
}
