<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingSlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'parking_area_id' => $this->parking_area_id,
            'parking_area' => $this->whenLoaded('parkingArea', fn () => [
                'id' => $this->parkingArea->id,
                'code' => $this->parkingArea->code,
                'name' => $this->parkingArea->name,
                'floor_level' => $this->parkingArea->floor_label,
            ]),
            'slot_code' => $this->slot_code,
            'slot_number' => $this->slot_number ?? $this->slot_code,
            'vehicle_category' => $this->vehicle_type,
            'slot_status' => $this->occupancy_status,
            'occupancy_status' => $this->occupancy_status,
            'is_active' => (bool) $this->is_active,
            'is_reservable' => (bool) $this->is_reservable,
            'iot_device_id' => $this->iot_device_id,
            'sensor' => $this->whenLoaded('sensor', fn () => $this->sensor ? [
                'id' => $this->sensor->id,
                'device_code' => $this->sensor->device_code,
                'connection_status' => $this->sensor->connection_status?->value ?? (string) $this->sensor->connection_status,
            ] : null),
            'maintenance_note' => $this->maintenance_note,
            'coord_x' => $this->coord_x,
            'coord_y' => $this->coord_y,
            'last_status_changed_at' => $this->last_status_changed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
