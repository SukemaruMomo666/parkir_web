<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class InitiatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parking_session_id' => ['required_without:reservation_id', 'nullable', 'integer', 'exists:parking_sessions,id'],
            'reservation_id' => ['required_without:parking_session_id', 'nullable', 'integer', 'exists:reservations,id'],
            'payment_method_code' => ['nullable', 'string', 'max:32'],
            'gateway_provider' => ['nullable', 'string', 'max:40'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
