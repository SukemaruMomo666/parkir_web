<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'log_level' => ['nullable', 'string', Rule::in(['debug', 'info', 'warning', 'error', 'critical'])],
            'event_type' => ['required', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:500'],
            'context' => ['nullable', 'array'],
            'logged_at' => ['nullable', 'date'],
        ];
    }
}
