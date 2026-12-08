<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GateCommandResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'command_uuid' => $this->command_uuid,
            'idempotency_key' => $this->idempotency_key,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'gate_id' => $this->gate_id,
            'iot_device_id' => $this->iot_device_id,
            'parking_session_id' => $this->parking_session_id,
            'command_type' => $this->command_type,
            'source' => $this->source,
            'reason' => $this->reason,
            'payload' => $this->payload_json ?? [],
            'status' => $this->status?->value ?? $this->status,
            'ack_payload' => $this->ack_payload_json,
            'result_payload' => $this->result_payload_json,
            'error_message' => $this->error_message,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'executed_at' => $this->executed_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'expires_at_epoch' => $this->expires_at?->timestamp,
        ];
    }
}
