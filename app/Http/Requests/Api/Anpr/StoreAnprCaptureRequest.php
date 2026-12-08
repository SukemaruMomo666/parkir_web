<?php

namespace App\Http\Requests\Api\Anpr;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAnprCaptureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKb = max(1, (int) config('anpr.max_file_size_kb', 2048));
        $mimes = implode(',', config('anpr.allowed_mimes', ['jpeg', 'jpg', 'png', 'webp']));

        return [
            'image' => ['required', 'file', "mimes:{$mimes}", "max:{$maxKb}"],
            'gate_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'captured_at' => ['nullable', 'date'],
            'async' => ['nullable', 'boolean'],
            'sensor_trigger' => ['nullable', 'string', 'max:50'],
            'provider' => ['nullable', 'string', Rule::in(['mock', 'simulated', 'http_external'])],
            // Explicit simulation hint fields (only read by Mock/Simulated provider)
            'plate_number' => ['nullable', 'string', 'max:32'],
            'confidence_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vehicle_type' => ['nullable', 'string', 'max:32'],
            'parking_area_id' => ['nullable', 'integer'],
            'parking_slot_id' => ['nullable', 'integer'],
        ];
    }
}
