<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $latestTx = $this->relationLoaded('transactions')
            ? $this->transactions->sortByDesc('id')->first()
            : null;
        $latestPayment = ($latestTx && $latestTx->relationLoaded('payments'))
            ? $latestTx->payments->sortByDesc('id')->first()
            : null;

        return [
            'id' => $this->id,
            'reservation_code' => $this->reservation_code,
            'reservation_type' => $this->reservation_type ?? ($this->parking_slot_id ? 'specific_slot' : 'area_capacity'),
            'status' => $this->status?->value ?? (string) $this->status,
            'payment_status' => $this->payment_status ?? ($this->isPaid() ? 'paid' : 'unpaid'),
            'payment_expires_at' => $this->payment_expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'vendor_id' => $this->vendor_id,
            'user_id' => $this->user_id,
            'plate_number' => $this->plate_number,
            'vehicle_type' => $this->vehicle_type,
            'scheduled_start_at' => $this->scheduled_start_at?->toIso8601String(),
            'scheduled_end_at' => $this->scheduled_end_at?->toIso8601String(),
            'parking_fee' => (int) $this->parking_fee,
            'reservation_fee' => (int) $this->reservation_fee,
            'total_amount' => (int) $this->total_amount,
            'formatted_total_amount' => 'Rp ' . number_format((int) $this->total_amount, 0, ',', '.'),
            'qr_usable' => $this->isQrUsable(),
            'qr_expires_at' => $this->qr_expires_at?->toIso8601String(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'checked_in_method' => $this->checked_in_method,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'no_show_at' => $this->no_show_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by_user_id' => $this->cancelled_by_user_id,
            'cancellation_reason' => $this->cancellation_reason,
            'refund_status' => $this->refund_status,
            'refund_amount' => (int) ($this->refund_amount ?? 0),
            'location' => $this->whenLoaded('location', fn () => $this->location ? [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
                'address' => $this->location->address,
                'city' => $this->location->city,
                'timezone' => $this->location->timezone ?? 'Asia/Jakarta',
            ] : null),
            'parking_area' => $this->whenLoaded('parkingArea', fn () => $this->parkingArea ? [
                'id' => $this->parkingArea->id,
                'code' => $this->parkingArea->code,
                'name' => $this->parkingArea->name,
                'floor_label' => $this->parkingArea->floor_label,
                'vehicle_category' => $this->parkingArea->vehicle_category,
            ] : null),
            'parking_slot' => $this->whenLoaded('parkingSlot', fn () => $this->parkingSlot ? [
                'id' => $this->parkingSlot->id,
                'slot_code' => $this->parkingSlot->slot_code,
                'slot_number' => $this->parkingSlot->slot_number,
                'occupancy_status' => $this->parkingSlot->occupancy_status,
            ] : null),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle ? [
                'id' => $this->vehicle->id,
                'plate_number' => $this->vehicle->plate_number,
                'brand' => $this->vehicle->brand,
                'model' => $this->vehicle->model,
                'vehicle_type' => $this->vehicle->vehicle_type,
            ] : null),
            'driver' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'parking_session' => $this->whenLoaded('parkingSession', fn () => $this->parkingSession ? [
                'id' => $this->parkingSession->id,
                'session_code' => $this->parkingSession->session_code,
                'status' => $this->parkingSession->status?->value ?? (string) $this->parkingSession->status,
                'entered_at' => $this->parkingSession->entered_at?->toIso8601String(),
                'exited_at' => $this->parkingSession->exited_at?->toIso8601String(),
                'discount_amount' => (int) ($this->parkingSession->discount_amount ?? 0),
                'total_fee' => (int) ($this->parkingSession->total_fee ?? 0),
            ] : null),
            'latest_payment' => $latestPayment ? [
                'id' => $latestPayment->id,
                'payment_reference' => $latestPayment->payment_reference,
                'transaction_reference' => $latestTx?->transaction_reference,
                'gateway_provider' => $latestPayment->gateway_provider,
                'status' => $latestPayment->status?->value ?? (string) $latestPayment->status,
                'amount' => (int) $latestPayment->amount,
                'qr_payload' => $latestPayment->qr_payload,
                'checkout_url' => $latestPayment->checkout_url,
                'expires_at' => $latestPayment->expires_at?->toIso8601String(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
