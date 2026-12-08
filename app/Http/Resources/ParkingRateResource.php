<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'parking_area_id' => $this->parking_area_id,
            'location' => $this->whenLoaded('location', fn () => [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
            ]),
            'parking_area' => $this->whenLoaded('parkingArea', fn () => $this->parkingArea ? [
                'id' => $this->parkingArea->id,
                'code' => $this->parkingArea->code,
                'name' => $this->parkingArea->name,
            ] : null),
            'name' => $this->name,
            'description' => $this->description,
            'vehicle_category' => $this->vehicle_type,
            'pricing_model' => $this->pricing_model,
            'base_duration_minutes' => (int) $this->base_duration_minutes,
            'base_fee' => (int) $this->base_fee,
            'hourly_fee' => (int) $this->hourly_fee,
            'daily_max_fee' => $this->daily_max_fee !== null ? (int) $this->daily_max_fee : null,
            'grace_period_minutes' => (int) $this->grace_period_minutes,
            'reservation_fee' => (int) $this->reservation_fee,
            'applicable_days' => $this->applicable_days,
            'rules_json' => $this->rules_json,
            'is_active' => (bool) $this->is_active,
            'effective_from' => $this->effective_from?->toIso8601String(),
            'effective_until' => $this->effective_until?->toIso8601String(),
            'histories_count' => $this->when(isset($this->histories_count), (int) $this->histories_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
