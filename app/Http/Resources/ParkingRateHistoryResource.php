<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingRateHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parking_rate_id' => $this->parking_rate_id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'changed_by_user_id' => $this->changed_by_user_id,
            'changed_by' => $this->whenLoaded('changedBy', fn () => $this->changedBy ? [
                'id' => $this->changedBy->id,
                'name' => $this->changedBy->name,
                'email' => $this->changedBy->email,
            ] : null),
            'action' => $this->action,
            'snapshot_json' => $this->snapshot_json,
            'change_reason' => $this->change_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
