<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ParkingSessionExitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket_token' => ['nullable', 'string', 'max:200'],
            'plate_number' => ['nullable', 'string', 'max:20'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'exit_gate_id' => ['nullable', 'integer', 'exists:parking_gates,id'],
            'confirm_exit' => ['nullable', 'boolean'],
            'exit_idempotency_key' => ['nullable', 'string', 'max:100'],
            'exit_image_path' => ['nullable', 'string', 'max:255'],
        ];
    }
}
