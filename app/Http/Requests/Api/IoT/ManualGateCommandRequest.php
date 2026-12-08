<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManualGateCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'command' => ['required', 'string', Rule::in([
                'OPEN_GATE', 'CLOSE_GATE', 'RESET_DEVICE', 'GET_DEVICE_STATUS',
                'open', 'close', 'raise', 'lower', 'reset', 'status', 'test_cycle',
            ])],
            'reason' => ['required', 'string', 'min:4', 'max:255'],
            'safety_acknowledged' => ['required', 'accepted'],
        ];
    }
}
