<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParkingSessionEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'entry_gate_id' => ['nullable', 'integer', 'exists:parking_gates,id'],
            'parking_area_id' => ['nullable', 'integer', 'exists:parking_areas,id'],
            'parking_slot_id' => ['nullable', 'integer', 'exists:parking_slots,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'parking_rate_id' => ['nullable', 'integer', 'exists:parking_rates,id'],
            'reservation_id' => ['nullable', 'integer', 'exists:reservations,id'],
            'plate_number' => ['required_without:vehicle_id', 'string', 'min:2', 'max:20'],
            'vehicle_type' => ['nullable', 'string', 'max:32'],
            'entry_method' => ['nullable', 'string', Rule::in(['manual', 'anpr', 'qr', 'rfid', 'reservation'])],
            'anpr_confidence' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'anpr_raw_plate' => ['nullable', 'string', 'max:20'],
            'entry_image_path' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'allow_guest' => ['nullable', 'boolean'],
        ];
    }
}
