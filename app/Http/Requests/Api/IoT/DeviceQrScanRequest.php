<?php

namespace App\Http\Requests\Api\IoT;

use Illuminate\Foundation\Http\FormRequest;

class DeviceQrScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'qr_token' => ['required', 'string', 'max:200'],
        ];
    }
}
