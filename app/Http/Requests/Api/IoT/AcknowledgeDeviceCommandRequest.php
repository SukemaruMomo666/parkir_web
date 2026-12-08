<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcknowledgeDeviceCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['acknowledged', 'executing', 'failed'])],
            'message' => ['nullable', 'string', 'max:255'],
            'ack_payload' => ['nullable', 'array'],
        ];
    }
}
