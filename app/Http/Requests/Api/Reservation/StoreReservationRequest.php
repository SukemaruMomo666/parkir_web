<?php

namespace App\Http\Requests\Api\Reservation;

use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'parking_area_id' => ['nullable', 'integer', 'exists:parking_areas,id'],
            'parking_slot_id' => ['nullable', 'integer', 'exists:parking_slots,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'plate_number' => ['required_without:vehicle_id', 'nullable', 'string', 'max:20'],
            'vehicle_type' => ['nullable', 'string', 'max:32'],
            'scheduled_start_at' => ['required_without:scheduled_date', 'nullable', 'date'],
            'scheduled_end_at' => ['nullable', 'date'],
            'scheduled_date' => ['required_without:scheduled_start_at', 'nullable', 'date'],
            'arrival_time' => ['required_with:scheduled_date', 'nullable', 'string', 'max:10'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:24'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:1440'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'initiate_payment' => ['nullable', 'boolean'],
            'payment_method_code' => ['nullable', 'string', 'max:32'],
            'gateway_provider' => ['nullable', 'string', 'max:40'],
        ];
    }
}
