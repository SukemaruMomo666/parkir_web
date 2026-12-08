<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CorrectSessionPlateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plate_number' => ['required', 'string', 'min:2', 'max:20'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
