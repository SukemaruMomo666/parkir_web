<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingAreaResource extends JsonResource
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
            'location_id' => $this->location_id,
            'location' => $this->whenLoaded('location', fn () => [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
            ]),
            'area_code' => $this->code,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'vehicle_category' => $this->vehicle_category ?? 'car',
            'total_capacity' => (int) $this->capacity,
            'capacity' => (int) $this->capacity,
            'floor_level' => $this->floor_label,
            'floor_label' => $this->floor_label,
            'area_type' => $this->zone_type,
            'zone_type' => $this->zone_type,
            'gates_assigned' => $this->gates_assigned,
            'status' => $this->status,
            'managed_slots_count' => $this->when(isset($this->parking_slots_count), (int) $this->parking_slots_count),
            'availability' => $this->when($this->availabilitySummary !== null, $this->availabilitySummary),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
