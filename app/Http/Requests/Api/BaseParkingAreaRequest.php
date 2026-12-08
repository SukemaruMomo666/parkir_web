<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

abstract class BaseParkingAreaRequest extends ApiFormRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }

    public function rules(): array
    {
        $req = $this->isUpdate() ? 'sometimes' : 'required';
        $categories = array_keys(config('parking.vehicle_categories', []));

        return [
            'location_id' => [$this->isUpdate() ? 'sometimes' : 'required', 'integer', 'exists:locations,id'],
            'area_code' => ['nullable', 'string', 'max:32'],
            'code' => ['nullable', 'string', 'max:32'],
            'name' => [$req, 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'vehicle_category' => [$req, 'string', Rule::in($categories)],
            'total_capacity' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'floor_level' => ['nullable', 'string', 'max:32'],
            'floor_label' => ['nullable', 'string', 'max:32'],
            'area_type' => ['nullable', 'string', 'max:64'],
            'zone_type' => ['nullable', 'string', 'max:64'],
            'gates_assigned' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:32'],
            'map_layout_json' => ['nullable', 'array'],
        ];
    }
}
