<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocationResource extends JsonResource
{
    public function __construct($resource, protected ?array $availabilitySummary = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'code' => $this->vendor->code,
                'name' => $this->vendor->name,
            ]),
            'location_code' => $this->code,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'address' => $this->address,
            'city' => $this->city,
            'province' => $this->province,
            'postal_code' => $this->postal_code,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'timezone' => $this->timezone ?? 'Asia/Jakarta',
            'opening_time' => $this->opening_time,
            'closing_time' => $this->closing_time,
            'operating_hours' => $this->operatingHoursLabel(),
            'operational_days' => $this->operational_days,
            'contact_phone' => $this->contact_phone,
            'contact_person' => $this->contact_person,
            'facility_type' => $this->facility_type,
            'is_24_hours' => (bool) $this->is_24_hours,
            'supports_reservation' => (bool) $this->supports_reservation,
            'supports_anpr' => (bool) $this->supports_anpr,
            'supports_ev_charging' => (bool) $this->supports_ev_charging,
            'total_capacity' => (int) $this->total_capacity,
            'status' => $this->status,
            'status_note' => $this->status_note,
            'photo_url' => $this->photoUrl(),
            'areas_count' => $this->when(isset($this->parking_areas_count), (int) $this->parking_areas_count),
            'gates_count' => $this->when(isset($this->parking_gates_count), (int) $this->parking_gates_count),
            'iot_devices_count' => $this->when(isset($this->iot_devices_count), (int) $this->iot_devices_count),
            'availability' => $this->when($this->availabilitySummary !== null, $this->availabilitySummary),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
