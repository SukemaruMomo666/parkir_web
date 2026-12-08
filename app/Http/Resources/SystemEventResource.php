<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SystemEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_uuid' => $this->event_uuid,
            'event_type' => $this->event_type,
            'source' => $this->source,
            'category' => $this->category?->value ?? (string) $this->category,
            'priority' => $this->priority?->value ?? (string) $this->priority,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'iot_device_id' => $this->iot_device_id,
            'related_type' => $this->related_type,
            'related_id' => $this->related_id,
            'payload' => $this->payload_json ?? [],
            'processing_status' => $this->processing_status?->value ?? (string) $this->processing_status,
            'attempts' => (int) $this->attempts,
            'last_error' => $this->last_error,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
