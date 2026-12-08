<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

abstract class BaseParkingSlotRequest extends ApiFormRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }

    public function rules(): array
    {
        $req = $this->isUpdate() ? 'sometimes' : 'required';
        $categories = array_keys(config('parking.vehicle_categories', []));
        $slotStatuses = array_keys(config('parking.slot_statuses', []));

        return [
            'parking_area_id' => [$this->isUpdate() ? 'sometimes' : 'required', 'integer', 'exists:parking_areas,id'],
            'slot_code' => [$req, 'string', 'max:32'],
            'slot_number' => ['nullable', 'string', 'max:32'],
            'vehicle_category' => ['nullable', 'string', Rule::in($categories)],
            'vehicle_type' => ['nullable', 'string', Rule::in($categories)],
            'slot_status' => ['nullable', 'string', Rule::in($slotStatuses)],
            'occupancy_status' => ['nullable', 'string', Rule::in($slotStatuses)],
            'iot_device_id' => ['nullable', 'integer', 'exists:iot_devices,id'],
            'is_reservable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'maintenance_note' => ['nullable', 'string', 'max:1000'],
            'coord_x' => ['nullable', 'integer'],
            'coord_y' => ['nullable', 'integer'],
        ];
    }
}
