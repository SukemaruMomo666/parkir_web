<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

abstract class BaseParkingGateRequest extends ApiFormRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }

    public function rules(): array
    {
        $req = $this->isUpdate() ? 'sometimes' : 'required';
        $gateTypes = array_keys(config('parking.gate_types', []));
        $opStatuses = array_keys(config('parking.gate_operational_statuses', []));
        $connStatuses = array_keys(config('parking.gate_connection_statuses', []));

        return [
            'location_id' => [$this->isUpdate() ? 'sometimes' : 'required', 'integer', 'exists:locations,id'],
            'parking_area_id' => ['nullable', 'integer', 'exists:parking_areas,id'],
            'associated_device_id' => ['nullable', 'integer', 'exists:iot_devices,id'],
            'gate_code' => ['nullable', 'string', 'max:32'],
            'code' => ['nullable', 'string', 'max:32'],
            'gate_name' => [$this->isUpdate() ? 'sometimes' : 'required_without:name', 'string', 'max:100'],
            'name' => [$this->isUpdate() ? 'sometimes' : 'required_without:gate_name', 'string', 'max:100'],
            'gate_type' => [$this->isUpdate() ? 'sometimes' : 'required_without:direction', 'string', Rule::in($gateTypes)],
            'direction' => [$this->isUpdate() ? 'sometimes' : 'required_without:gate_type', 'string', Rule::in($gateTypes)],
            'lane_name' => ['nullable', 'string', 'max:100'],
            'barrier_type' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:1000'],
            'operational_status' => ['nullable', 'string', Rule::in($opStatuses)],
            'connection_status' => ['nullable', 'string', Rule::in($connStatuses)],
        ];
    }
}
