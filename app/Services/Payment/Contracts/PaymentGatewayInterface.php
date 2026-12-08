<?php

namespace App\Services\Payment\Contracts;

use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Transaction;

interface PaymentGatewayInterface
{
    public function providerCode(): string;

    public function isSandbox(): bool;

    /**
     * Create a payment charge / QR intent with the gateway.
     *
     * @return array{
     *   external_payment_id: string,
     *   qr_payload: string,
     *   checkout_url: ?string,
     *   expires_at: \Carbon\CarbonInterface
     * }
     */
    public function createCharge(Payment $payment, Transaction $transaction, ParkingSession|Reservation|null $payable = null): array;

    /**
     * Verify HMAC/gateway cryptographic signature on raw request body.
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signature, array $headers = []): bool;

    /**
     * Compute gateway HMAC signature for a raw payload (used for webhook signing & sandbox simulation).
     */
    public function signPayload(string $rawPayload): string;

    /**
     * Parse and normalize provider webhook payload into internal settlement fields.
     *
     * @return array{
     *   event_id: string,
     *   payment_reference: ?string,
     *   external_payment_id: ?string,
     *   status: string,
     *   amount: ?int,
     *   vendor_id: ?int,
     *   failure_reason: ?string
     * }
     */
    public function parseWebhookPayload(array $payload): array;
}
