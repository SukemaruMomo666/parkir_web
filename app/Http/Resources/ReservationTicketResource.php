<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationTicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reservation_id' => $this->id,
            'reservation_code' => $this->reservation_code,
            'reservation_type' => $this->reservation_type ?? ($this->parking_slot_id ? 'specific_slot' : 'area_capacity'),
            'status' => $this->status?->value ?? (string) $this->status,
            'payment_status' => $this->payment_status,
            'qr_token' => $this->qr_token,
            'qr_payload' => $this->qr_payload,
            'qr_expires_at' => $this->qr_expires_at?->toIso8601String(),
            'qr_used_at' => $this->qr_used_at?->toIso8601String(),
            'qr_cancelled_at' => $this->qr_cancelled_at?->toIso8601String(),
            'qr_usable' => $this->isQrUsable(),
            'scheduled_start_at' => $this->scheduled_start_at?->toIso8601String(),
            'scheduled_end_at' => $this->scheduled_end_at?->toIso8601String(),
            'location' => $this->whenLoaded('location', fn () => $this->location ? [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
                'address' => $this->location->address,
                'city' => $this->location->city,
            ] : null),
            'parking_area' => $this->whenLoaded('parkingArea', fn () => $this->parkingArea ? [
                'id' => $this->parkingArea->id,
                'code' => $this->parkingArea->code,
                'name' => $this->parkingArea->name,
            ] : null),
            'parking_slot' => $this->whenLoaded('parkingSlot', fn () => $this->parkingSlot ? [
                'id' => $this->parkingSlot->id,
                'slot_code' => $this->parkingSlot->slot_code,
                'slot_number' => $this->parkingSlot->slot_number,
            ] : null),
        ];
    }
}
