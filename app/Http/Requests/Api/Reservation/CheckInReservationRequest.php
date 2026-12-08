<?php

namespace App\Http\Requests\Api\Reservation;

use Illuminate\Foundation\Http\FormRequest;

class CheckInReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'entry_gate_id' => ['nullable', 'integer', 'exists:parking_gates,id'],
            'plate_number' => ['nullable', 'string', 'max:20'],
            'entry_method' => ['nullable', 'string', 'in:qr_reservation,anpr,operator_manual'],
            'force_override' => ['nullable', 'boolean'],
            'open_gate' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
