<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_reference' => $this->transaction_reference,
            'vendor_id' => $this->vendor_id,
            'location_id' => $this->location_id,
            'user_id' => $this->user_id,
            'parking_session_id' => $this->parking_session_id,
            'reservation_id' => $this->reservation_id,
            'transaction_type' => $this->transaction_type,
            'gross_amount' => (int) $this->gross_amount,
            'platform_fee_amount' => (int) $this->platform_fee_amount,
            'vendor_net_amount' => (int) $this->vendor_net_amount,
            'currency' => $this->currency,
            'status' => $this->status?->value ?? (string) $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'reconciled_at' => $this->reconciled_at?->toIso8601String(),
            'metadata_json' => $this->metadata_json,
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)->resolve($request)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
