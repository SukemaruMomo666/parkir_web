<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'system_event_id' => $this->system_event_id,
            'portal_scope' => $this->portal_scope,
            'category' => $this->category?->value ?? (string) $this->category,
            'priority' => $this->priority?->value ?? (string) $this->priority,
            'title' => $this->title,
            'message' => $this->message,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'action_url' => $this->action_url,
            'is_read' => (bool) $this->is_read,
            'delivery_channel' => $this->delivery_channel ?? 'in_app',
            'delivery_status' => $this->delivery_status ?? 'delivered',
            'read_at' => $this->read_at?->toIso8601String(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'metadata' => $this->metadata_json ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
