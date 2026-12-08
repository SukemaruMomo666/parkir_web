<?php

namespace App\Services\Payment\Adapters;

use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Transaction;
use App\Services\Payment\Contracts\PaymentGatewayInterface;
use Illuminate\Support\Str;

/**
 * Explicitly labeled Sandbox / Mock Payment Gateway Adapter.
 * Uses HMAC-SHA256 webhook signature verification (`X-NusaPark-Signature`).
 */
final class SandboxPaymentGatewayAdapter implements PaymentGatewayInterface
{
    public function __construct(
        private readonly string $provider = 'sandbox',
        private readonly ?string $secret = null,
    ) {}

    public function providerCode(): string
    {
        return $this->provider;
    }

    public function isSandbox(): bool
    {
        return true;
    }

    public function createCharge(Payment $payment, Transaction $transaction, ParkingSession|Reservation|null $payable = null): array
    {
        $externalId = 'SBX-' . strtoupper(Str::random(12));
        $expiryMinutes = max(5, (int) config('payments.payment_expiry_minutes', 15));
        $expiresAt = now()->addMinutes($expiryMinutes);

        $qrPayload = sprintf(
            '00020101021226NUSAPARKSANDBOX520475235303360540%d5802ID5908NUSAPARK62%s',
            $payment->amount,
            $payment->payment_reference
        );

        $type = $payable instanceof Reservation ? 'reservation' : 'session';
        $ref = $payable instanceof Reservation
            ? $payable->reservation_code
            : ($payable instanceof ParkingSession ? $payable->session_code : $transaction->transaction_reference);

        return [
            'external_payment_id' => $externalId,
            'qr_payload' => $qrPayload,
            'checkout_url' => url("/payment?type={$type}&ref={$ref}&payment_ref={$payment->payment_reference}&mode=sandbox"),
            'expires_at' => $expiresAt,
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signature, array $headers = []): bool
    {
        $sig = trim((string) $signature);
        if ($sig === '') {
            return false;
        }

        // Allow optional "sha256=" prefix
        if (str_starts_with($sig, 'sha256=')) {
            $sig = substr($sig, 7);
        }

        $expected = $this->signPayload($rawPayload);

        return hash_equals($expected, $sig);
    }

    public function signPayload(string $rawPayload): string
    {
        $secret = $this->resolveSecret();

        return hash_hmac('sha256', $rawPayload, $secret);
    }

    public function parseWebhookPayload(array $payload): array
    {
        $rawStatus = strtolower(trim((string) ($payload['status'] ?? $payload['event_status'] ?? '')));

        $normalizedStatus = match ($rawStatus) {
            'paid', 'settled', 'settlement', 'capture', 'succeeded', 'success' => 'paid',
            'failed', 'deny', 'cancel', 'cancelled', 'failure' => 'failed',
            'expired', 'expire' => 'expired',
            'refunded', 'refund' => 'refunded',
            default => $rawStatus,
        };

        return [
            'event_id' => trim((string) ($payload['event_id'] ?? $payload['id'] ?? '')),
            'payment_reference' => isset($payload['payment_reference']) ? trim((string) $payload['payment_reference']) : null,
            'external_payment_id' => isset($payload['external_payment_id']) ? trim((string) $payload['external_payment_id']) : null,
            'status' => $normalizedStatus,
            'amount' => isset($payload['amount']) ? (int) $payload['amount'] : null,
            'vendor_id' => isset($payload['vendor_id']) && $payload['vendor_id'] !== '' ? (int) $payload['vendor_id'] : null,
            'failure_reason' => isset($payload['failure_reason']) ? (string) $payload['failure_reason'] : null,
        ];
    }

    private function resolveSecret(): string
    {
        if ($this->secret !== null && $this->secret !== '') {
            return $this->secret;
        }

        $configSecret = config("payments.gateways.{$this->provider}.webhook_secret")
            ?? config('payments.gateways.sandbox.webhook_secret', 'nusapark-sandbox-webhook-secret');

        return (string) $configSecret;
    }
}
