<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

abstract class BaseParkingRateRequest extends ApiFormRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }

    public function rules(): array
    {
        $req = $this->isUpdate() ? 'sometimes' : 'required';
        $categories = array_keys(config('parking.vehicle_categories', []));
        $models = array_keys(config('parking.pricing_models', []));
        $days = config('parking.days_of_week', []);

        return [
            'location_id' => [$this->isUpdate() ? 'sometimes' : 'required', 'integer', 'exists:locations,id'],
            'parking_area_id' => ['nullable', 'integer', 'exists:parking_areas,id'],
            'name' => [$req, 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'vehicle_category' => ['nullable', 'string', Rule::in($categories)],
            'vehicle_type' => ['nullable', 'string', Rule::in($categories)],
            'pricing_model' => [$req, 'string', Rule::in($models)],
            'base_duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'base_fee' => [$req, 'integer', 'min:0', 'max:100000000'],
            'hourly_fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'daily_max_fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'grace_period_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
            'reservation_fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'applicable_days' => ['nullable', 'array'],
            'applicable_days.*' => ['string', Rule::in($days)],
            'rules_json' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date'],
            'change_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
