<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;

class GateAnprResultRequest extends FormRequest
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
            'plate_number' => ['nullable', 'string', 'max:20'],
            'confidence_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vehicle_type' => ['nullable', 'string', 'max:32'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'parking_area_id' => ['nullable', 'integer'],
            'parking_slot_id' => ['nullable', 'integer'],
        ];
    }
}
