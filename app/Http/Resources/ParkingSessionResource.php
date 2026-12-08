<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParkingSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'session_code' => $this->session_code,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'parking_area_id' => $this->parking_area_id,
            'parking_slot_id' => $this->parking_slot_id,
            'entry_gate_id' => $this->entry_gate_id,
            'exit_gate_id' => $this->exit_gate_id,
            'user_id' => $this->user_id,
            'vehicle_id' => $this->vehicle_id,
            'parking_rate_id' => $this->parking_rate_id,
            'reservation_id' => $this->reservation_id,
            'plate_number' => $this->plate_number,
            'anpr_raw_plate' => $this->anpr_raw_plate,
            'anpr_confidence' => $this->anpr_confidence,
            'plate_corrected_at' => $this->plate_corrected_at?->toIso8601String(),
            'vehicle_type' => $this->vehicle_type,
            'entry_method' => $this->entry_method,
            'entry_image_path' => $this->entry_image_path,
            'exit_image_path' => $this->exit_image_path,
            'entered_at' => $this->entered_at?->toIso8601String(),
            'exited_at' => $this->exited_at?->toIso8601String(),
            'exit_authorized_at' => $this->exit_authorized_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'calculated_fee' => (int) $this->calculated_fee,
            'discount_amount' => (int) $this->discount_amount,
            'total_fee' => (int) $this->total_fee,
            'status' => $this->status?->value ?? (string) $this->status,
            'payment_status' => $this->payment_status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'rate_snapshot' => $this->rate_snapshot_json,
            'location' => $this->whenLoaded('location', fn () => $this->location ? [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
                'city' => $this->location->city,
                'timezone' => $this->location->timezone ?? 'Asia/Jakarta',
            ] : null),
            'parking_area' => $this->whenLoaded('parkingArea', fn () => $this->parkingArea ? [
                'id' => $this->parkingArea->id,
                'code' => $this->parkingArea->code,
                'name' => $this->parkingArea->name,
            ] : null),
            'parking_slot' => $this->whenLoaded('parkingSlot', fn () => $this->parkingSlot ? [
                'id' => $this->parkingSlot->id,
                'slot_code' => $this->parkingSlot->slot_code,
                'occupancy_status' => $this->parkingSlot->occupancy_status,
            ] : null),
            'entry_gate' => $this->whenLoaded('entryGate', fn () => $this->entryGate ? [
                'id' => $this->entryGate->id,
                'code' => $this->entryGate->code,
                'name' => $this->entryGate->name,
            ] : null),
            'exit_gate' => $this->whenLoaded('exitGate', fn () => $this->exitGate ? [
                'id' => $this->exitGate->id,
                'code' => $this->exitGate->code,
                'name' => $this->exitGate->name,
            ] : null),
            'ticket' => $this->whenLoaded('ticket', fn () => $this->ticket ? (new ParkingTicketResource($this->ticket))->resolve($request) : null),
            'transactions' => $this->whenLoaded('transactions', fn () => TransactionResource::collection($this->transactions)->resolve($request)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
