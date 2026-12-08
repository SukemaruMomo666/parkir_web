<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportDeviceCommandResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['executed', 'failed'])],
            'error_message' => ['nullable', 'string', 'max:255'],
            'result_payload' => ['nullable', 'array'],
        ];
    }
}
