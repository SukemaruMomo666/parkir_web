<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnprCaptureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'capture_uuid' => $this->capture_uuid,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'gate_id' => $this->gate_id,
            'iot_device_id' => $this->iot_device_id,
            'image_mime' => $this->image_mime,
            'image_size_bytes' => $this->image_size_bytes,
            'processing_status' => $this->processing_status?->value ?? $this->processing_status,
            'captured_at' => $this->captured_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'image_purged' => $this->deleted_file_at !== null,
        ];
    }
}
