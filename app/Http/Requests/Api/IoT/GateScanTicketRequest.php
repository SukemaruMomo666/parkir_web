<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;

class GateScanTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gate_id' => ['nullable', 'integer'],
            'qr_token' => ['required', 'string', 'max:255'],
            'payment_method_code' => ['nullable', 'string', 'max:32'],
        ];
    }
}
