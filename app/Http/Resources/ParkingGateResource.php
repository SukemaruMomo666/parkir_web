<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingGateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'parking_area_id' => $this->parking_area_id,
            'gate_code' => $this->code,
            'gate_name' => $this->name,
            'gate_type' => $this->direction,
            'lane_name' => $this->lane_name,
            'barrier_type' => $this->barrier_type,
            'description' => $this->description,
            'operational_status' => $this->operational_status,
            'connection_status' => $this->connection_status ?? 'offline',
            'barrier_state' => $this->barrier_state,
            'associated_device_id' => $this->associated_device_id,
            'associated_device' => $this->whenLoaded('associatedDevice', fn () => $this->associatedDevice ? [
                'id' => $this->associatedDevice->id,
                'device_code' => $this->associatedDevice->device_code,
                'device_name' => $this->associatedDevice->device_name,
                'connection_status' => $this->associatedDevice->connection_status?->value ?? (string) $this->associatedDevice->connection_status,
            ] : null),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'last_command_at' => $this->last_command_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
