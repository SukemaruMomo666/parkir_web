<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IoTDeviceResource extends JsonResource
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
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'gate_id' => $this->gate_id,
            'device_type_id' => $this->device_type_id,
            'parent_device_id' => $this->parent_device_id,
            'device_code' => $this->device_code,
            'device_name' => $this->device_name,
            'description' => $this->description,
            'device_type' => $this->device_type,
            'serial_number' => $this->serial_number,
            'connection_status' => $this->computedConnectionStatus()->value,
            'reported_connection_status' => $this->connection_status?->value,
            'operational_status' => $this->operational_status?->value,
            'is_online' => $this->isOnline(),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_heartbeat_at' => $this->last_heartbeat_at?->toIso8601String(),
            'heartbeat_interval_seconds' => $this->heartbeat_interval_seconds,
            'firmware_version' => $this->firmware_version,
            'uptime_seconds' => $this->uptime_seconds,
            'local_ip' => $this->local_ip,
            'mac_address' => $this->mac_address,
            'config_version' => $this->config_version,
            'last_error_message' => $this->last_error_message,
            'metadata' => $this->metadata_json ?? [],
            'config' => $this->config_json ?? [],
            'vendor' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name ?? $this->vendor->company_name ?? null,
            ]),
            'location' => $this->whenLoaded('location', fn () => [
                'id' => $this->location->id,
                'name' => $this->location->name,
                'code' => $this->location->code,
            ]),
            'gate' => $this->whenLoaded('gate', fn () => [
                'id' => $this->gate->id,
                'code' => $this->gate->code,
                'name' => $this->gate->name,
                'direction' => $this->gate->direction,
            ]),
            'type' => $this->whenLoaded('type', fn () => [
                'id' => $this->type->id,
                'code' => $this->type->code,
                'name' => $this->type->name,
                'category' => $this->type->category,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
