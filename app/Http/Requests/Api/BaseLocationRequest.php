<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

abstract class BaseLocationRequest extends ApiFormRequest
{
    protected function isUpdate(): bool
    {
        return false;
    }

    protected function sharedRules(): array
    {
        $req = $this->isUpdate() ? 'sometimes' : 'required';
        $photoMax = (int) config('parking.photo_upload.max_kb', 2048);
        $photoMimes = implode(',', config('parking.photo_upload.mimes', ['jpg', 'jpeg', 'png', 'webp']));
        $days = config('parking.days_of_week', ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']);

        return [
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'location_code' => ['nullable', 'string', 'max:32'],
            'code' => ['nullable', 'string', 'max:32'],
            'name' => [$req, 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => [$req, 'string', 'max:1000'],
            'city' => [$req, 'string', 'max:80'],
            'province' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['nullable', 'timezone'],
            'opening_time' => ['nullable', 'date_format:H:i'],
            'closing_time' => ['nullable', 'date_format:H:i'],
            'operating_hours' => ['nullable', 'string', 'max:100'],
            'operational_days' => ['nullable', 'array'],
            'operational_days.*' => ['string', Rule::in($days)],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'facility_type' => ['nullable', 'string', 'max:64'],
            'zone' => ['nullable', 'string', 'max:120'],
            'total_capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'status' => ['nullable', 'string', 'max:32'],
            'status_note' => ['nullable', 'string', 'max:1000'],
            'is_24_hours' => ['nullable', 'boolean'],
            'supports_reservation' => ['nullable', 'boolean'],
            'supports_anpr' => ['nullable', 'boolean'],
            'supports_ev_charging' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'file', 'image', "mimes:{$photoMimes}", "max:{$photoMax}"],
        ];
    }

    public function rules(): array
    {
        return $this->sharedRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $hasLat = $this->filled('latitude');
            $hasLng = $this->filled('longitude');
            if ($hasLat xor $hasLng) {
                $v->errors()->add('latitude', 'Latitude and longitude must both be provided together.');
            }
        });
    }
}
