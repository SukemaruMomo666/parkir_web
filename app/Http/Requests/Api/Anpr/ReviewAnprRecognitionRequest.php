<?php

namespace App\Http\Requests\Api\Anpr;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewAnprRecognitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['approve', 'correct', 'reject'])],
            'corrected_plate' => ['required_if:action,correct', 'nullable', 'string', 'min:2', 'max:24'],
            'review_notes' => ['required', 'string', 'min:4', 'max:255'],
            'trigger_entry' => ['nullable', 'boolean'],
        ];
    }
}
