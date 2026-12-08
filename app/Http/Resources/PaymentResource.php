<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_reference' => $this->payment_reference,
            'idempotency_key' => $this->idempotency_key,
            'vendor_id' => $this->vendor_id,
            'transaction_id' => $this->transaction_id,
            'parking_session_id' => $this->parking_session_id,
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod ? [
                'id' => $this->paymentMethod->id,
                'code' => $this->paymentMethod->code,
                'name' => $this->paymentMethod->name,
            ] : null),
            'gateway_provider' => $this->gateway_provider,
            'external_payment_id' => $this->external_payment_id,
            'amount' => (int) $this->amount,
            'refunded_amount' => (int) ($this->refunded_amount ?? 0),
            'currency' => $this->currency,
            'status' => $this->status?->value ?? (string) $this->status,
            'failure_reason' => $this->failure_reason,
            'qr_payload' => $this->qr_payload,
            'checkout_url' => $this->checkout_url,
            'verified_by_webhook' => (bool) $this->verified_by_webhook,
            'webhook_verified_at' => $this->webhook_verified_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
