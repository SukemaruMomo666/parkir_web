<?php

namespace App\Services\Payment;

use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\TransactionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AuditLog;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookLog;
use App\Models\Reservation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IoT\GateControlService;
use App\Services\Notification\EventCenterService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingPricingEngine;
use App\Support\Auth\RoleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ParkingPaymentService
{
    public function __construct(
        protected ParkingPricingEngine $pricingEngine,
        protected PaymentGatewayManager $gatewayManager,
    ) {}

    /**
     * Initiate a payment attempt for a parking session.
     * Preserves failed payment history by always creating a distinct Payment attempt row.
     * NEVER marks payment as paid directly (only verified gateway webhooks may settle payments).
     *
     * @return array{payment: Payment, transaction: Transaction, session: ParkingSession, idempotent_replay: bool}
     */
    public function initiatePayment(User $actor, ParkingSession $session, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Payment::withoutVendorScope()
                ->with(['transaction', 'parkingSession.location', 'paymentMethod'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                Gate::forUser($actor)->authorize('view', $existing);

                return [
                    'payment' => $existing,
                    'transaction' => $existing->transaction,
                    'session' => $existing->parkingSession ?? $session,
                    'idempotent_replay' => true,
                ];
            }
        }

        Gate::forUser($actor)->authorize('create', [Payment::class, $session]);

        return DB::transaction(function () use ($actor, $session, $data, $idempotencyKey): array {
            $lockedSession = ParkingSession::withoutVendorScope()
                ->with('location')
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status === ParkingSessionStatus::Cancelled) {
                throw new DomainConflictException('Cannot pay for a cancelled parking session.', 'SESSION_CANCELLED');
            }

            if ($lockedSession->status === ParkingSessionStatus::Completed && $lockedSession->isPaid()) {
                throw new DomainConflictException('This parking session is already paid and completed.', 'SESSION_ALREADY_PAID');
            }

            if ($lockedSession->isPaid()) {
                throw new DomainConflictException('Payment has already been completed for this parking session.', 'DOUBLE_PAYMENT_BLOCKED');
            }

            $alreadyPaidTx = Transaction::withoutVendorScope()
                ->where('parking_session_id', $lockedSession->id)
                ->where('status', TransactionStatus::Paid)
                ->lockForUpdate()
                ->first();

            if ($alreadyPaidTx) {
                throw new DomainConflictException(
                    "Transaction '{$alreadyPaidTx->transaction_reference}' is already settled for this session.",
                    'DOUBLE_PAYMENT_BLOCKED'
                );
            }

            $now = now();
            $calc = $this->pricingEngine->calculateFinal($lockedSession, $now);
            $payableAmount = (int) $calc['total_fee'];

            if ($payableAmount <= 0) {
                throw ValidationException::withMessages([
                    'parking_session_id' => ['No payment is required because the session is currently within the free grace period.'],
                ]);
            }

            $methodCode = isset($data['payment_method_code']) && trim((string) $data['payment_method_code']) !== ''
                ? strtolower(trim((string) $data['payment_method_code']))
                : 'qris';

            $paymentMethod = PaymentMethod::withoutVendorScope()
                ->where('code', $methodCode)
                ->where(function ($q) use ($lockedSession) {
                    $q->where('vendor_id', $lockedSession->vendor_id)->orWhereNull('vendor_id');
                })
                ->orderByRaw('CASE WHEN vendor_id IS NULL THEN 1 ELSE 0 END')
                ->first();

            $gatewayCode = isset($data['gateway_provider']) && trim((string) $data['gateway_provider']) !== ''
                ? strtolower(trim((string) $data['gateway_provider']))
                : (string) config('payments.default_gateway', 'sandbox');

            $gateway = $this->gatewayManager->driver($gatewayCode);

            // Reuse existing open parent Transaction or create a new parent Transaction
            $transaction = Transaction::withoutVendorScope()
                ->where('parking_session_id', $lockedSession->id)
                ->whereIn('status', [TransactionStatus::Pending, TransactionStatus::Failed, TransactionStatus::Expired])
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($transaction) {
                $transaction->update([
                    'payment_method_id' => $paymentMethod?->id ?? $transaction->payment_method_id,
                    'gross_amount' => $payableAmount,
                    'vendor_net_amount' => $payableAmount,
                    'status' => TransactionStatus::Pending,
                    'metadata_json' => array_merge($transaction->metadata_json ?? [], [
                        'rate_name' => $calc['rate_name'],
                        'duration_minutes' => $calc['duration_minutes'],
                        'recalculated_at' => $now->toIso8601String(),
                    ]),
                ]);
            } else {
                $transaction = Transaction::withoutVendorScope()->create([
                    'transaction_reference' => $this->generateUniqueReference('TRX'),
                    'idempotency_key' => $idempotencyKey ? "tx:{$idempotencyKey}" : null,
                    'vendor_id' => $lockedSession->vendor_id,
                    'location_id' => $lockedSession->location_id,
                    'user_id' => $lockedSession->user_id ?? $actor->id,
                    'parking_session_id' => $lockedSession->id,
                    'reservation_id' => $lockedSession->reservation_id,
                    'payment_method_id' => $paymentMethod?->id,
                    'transaction_type' => 'parking_session',
                    'gross_amount' => $payableAmount,
                    'platform_fee_amount' => 0,
                    'vendor_net_amount' => $payableAmount,
                    'currency' => config('payments.currency', 'IDR'),
                    'status' => TransactionStatus::Pending,
                    'metadata_json' => [
                        'session_code' => $lockedSession->session_code,
                        'plate_number' => $lockedSession->plate_number,
                        'rate_name' => $calc['rate_name'],
                        'duration_minutes' => $calc['duration_minutes'],
                    ],
                ]);
            }

            // Create a dedicated Payment attempt row (preserves failed/expired attempts history)
            $payment = Payment::withoutVendorScope()->create([
                'payment_reference' => $this->generateUniqueReference('PAY'),
                'idempotency_key' => $idempotencyKey ?? ('auto:' . Str::uuid()->toString()),
                'vendor_id' => $lockedSession->vendor_id,
                'transaction_id' => $transaction->id,
                'parking_session_id' => $lockedSession->id,
                'payment_method_id' => $paymentMethod?->id,
                'gateway_provider' => $gateway->providerCode(),
                'amount' => $payableAmount,
                'refunded_amount' => 0,
                'currency' => config('payments.currency', 'IDR'),
                'status' => PaymentStatus::Pending,
                'verified_by_webhook' => false,
            ]);

            $charge = $gateway->createCharge($payment, $transaction, $lockedSession);

            $payment->update([
                'external_payment_id' => $charge['external_payment_id'],
                'qr_payload' => $charge['qr_payload'],
                'checkout_url' => $charge['checkout_url'],
                'expires_at' => $charge['expires_at'],
            ]);

            $lockedSession->update([
                'duration_minutes' => $calc['duration_minutes'],
                'calculated_fee' => $calc['calculated_fee'],
                'total_fee' => $payableAmount,
                'payment_status' => 'pending',
                'status' => $lockedSession->status === ParkingSessionStatus::Active
                    ? ParkingSessionStatus::PaymentPending
                    : $lockedSession->status,
            ]);

            $this->writeAuditLog(
                $actor,
                (int) $lockedSession->vendor_id,
                'payment.initiated',
                Payment::class,
                $payment->id,
                null,
                [
                    'payment_reference' => $payment->payment_reference,
                    'transaction_reference' => $transaction->transaction_reference,
                    'session_code' => $lockedSession->session_code,
                    'amount' => $payableAmount,
                    'gateway_provider' => $payment->gateway_provider,
                ]
            );

            return [
                'payment' => $payment->fresh(['transaction', 'parkingSession', 'paymentMethod']),
                'transaction' => $transaction->fresh(),
                'session' => $lockedSession->fresh(['ticket', 'location']),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Initiate a payment attempt for a Reservation (Phase 9).
     * Never marks reservation or payment as paid directly; awaits verified webhook.
     *
     * @return array{payment: Payment, transaction: Transaction, reservation: Reservation, idempotent_replay: bool}
     */
    public function initiateReservationPayment(User $actor, Reservation $reservation, array $data = []): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Payment::withoutVendorScope()
                ->with(['transaction', 'reservation.location', 'paymentMethod'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                Gate::forUser($actor)->authorize('view', $existing);

                return [
                    'payment' => $existing,
                    'transaction' => $existing->transaction,
                    'reservation' => $existing->reservation ?? $reservation,
                    'idempotent_replay' => true,
                ];
            }
        }

        Gate::forUser($actor)->authorize('create', [Payment::class, $reservation]);

        return DB::transaction(function () use ($actor, $reservation, $data, $idempotencyKey): array {
            $lockedReservation = Reservation::withoutVendorScope()
                ->with(['location', 'parkingArea', 'parkingSlot'])
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->status->isTerminal()) {
                throw new DomainConflictException(
                    "Cannot pay for reservation in '{$lockedReservation->status->value}' state.",
                    'RESERVATION_TERMINAL'
                );
            }

            if ($lockedReservation->isPaid() || $lockedReservation->status === ReservationStatus::Confirmed) {
                throw new DomainConflictException('This reservation has already been paid.', 'DOUBLE_PAYMENT_BLOCKED');
            }

            if ($lockedReservation->payment_expires_at && $lockedReservation->payment_expires_at->isPast()) {
                $lockedReservation->update([
                    'status' => ReservationStatus::Expired,
                    'payment_status' => 'expired',
                    'expired_at' => now(),
                    'qr_cancelled_at' => $lockedReservation->qr_cancelled_at ?? now(),
                ]);
                if ($lockedReservation->parking_slot_id) {
                    app(ParkingAvailabilityService::class)->releaseSlotIfUnused((int) $lockedReservation->parking_slot_id, now());
                }

                throw new DomainConflictException('Reservation payment window has expired.', 'RESERVATION_PAYMENT_EXPIRED');
            }

            $alreadyPaidTx = Transaction::withoutVendorScope()
                ->where('reservation_id', $lockedReservation->id)
                ->where('status', TransactionStatus::Paid)
                ->lockForUpdate()
                ->first();

            if ($alreadyPaidTx) {
                throw new DomainConflictException(
                    "Transaction '{$alreadyPaidTx->transaction_reference}' is already settled for this reservation.",
                    'DOUBLE_PAYMENT_BLOCKED'
                );
            }

            $payableAmount = (int) $lockedReservation->total_amount;
            if ($payableAmount <= 0) {
                throw ValidationException::withMessages([
                    'reservation_id' => ['No payment is required for a zero-fee reservation.'],
                ]);
            }

            $methodCode = isset($data['payment_method_code']) && trim((string) $data['payment_method_code']) !== ''
                ? strtolower(trim((string) $data['payment_method_code']))
                : 'qris';

            $paymentMethod = PaymentMethod::withoutVendorScope()
                ->where('code', $methodCode)
                ->where(function ($q) use ($lockedReservation) {
                    $q->where('vendor_id', $lockedReservation->vendor_id)->orWhereNull('vendor_id');
                })
                ->orderByRaw('CASE WHEN vendor_id IS NULL THEN 1 ELSE 0 END')
                ->first();

            $gatewayCode = isset($data['gateway_provider']) && trim((string) $data['gateway_provider']) !== ''
                ? strtolower(trim((string) $data['gateway_provider']))
                : (string) config('payments.default_gateway', 'sandbox');

            $gateway = $this->gatewayManager->driver($gatewayCode);
            $now = now();

            $transaction = Transaction::withoutVendorScope()
                ->where('reservation_id', $lockedReservation->id)
                ->whereIn('status', [TransactionStatus::Pending, TransactionStatus::Failed, TransactionStatus::Expired])
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($transaction) {
                $transaction->update([
                    'payment_method_id' => $paymentMethod?->id ?? $transaction->payment_method_id,
                    'gross_amount' => $payableAmount,
                    'vendor_net_amount' => $payableAmount,
                    'status' => TransactionStatus::Pending,
                    'metadata_json' => array_merge($transaction->metadata_json ?? [], [
                        'reservation_code' => $lockedReservation->reservation_code,
                        'reinitiated_at' => $now->toIso8601String(),
                    ]),
                ]);
            } else {
                $transaction = Transaction::withoutVendorScope()->create([
                    'transaction_reference' => $this->generateUniqueReference('TRX'),
                    'idempotency_key' => $idempotencyKey ? "rsv-tx:{$idempotencyKey}" : null,
                    'vendor_id' => $lockedReservation->vendor_id,
                    'location_id' => $lockedReservation->location_id,
                    'user_id' => $lockedReservation->user_id ?? $actor->id,
                    'reservation_id' => $lockedReservation->id,
                    'payment_method_id' => $paymentMethod?->id,
                    'transaction_type' => 'reservation',
                    'gross_amount' => $payableAmount,
                    'platform_fee_amount' => 0,
                    'vendor_net_amount' => $payableAmount,
                    'currency' => config('payments.currency', 'IDR'),
                    'status' => TransactionStatus::Pending,
                    'metadata_json' => [
                        'reservation_code' => $lockedReservation->reservation_code,
                        'plate_number' => $lockedReservation->plate_number,
                    ],
                ]);
            }

            $payment = Payment::withoutVendorScope()->create([
                'payment_reference' => $this->generateUniqueReference('PAY'),
                'idempotency_key' => $idempotencyKey ?? ('rsv-auto:' . Str::uuid()->toString()),
                'vendor_id' => $lockedReservation->vendor_id,
                'transaction_id' => $transaction->id,
                'reservation_id' => $lockedReservation->id,
                'payment_method_id' => $paymentMethod?->id,
                'gateway_provider' => $gateway->providerCode(),
                'amount' => $payableAmount,
                'refunded_amount' => 0,
                'currency' => config('payments.currency', 'IDR'),
                'status' => PaymentStatus::Pending,
                'verified_by_webhook' => false,
            ]);

            $charge = $gateway->createCharge($payment, $transaction, $lockedReservation);
            $expiresAt = $charge['expires_at'];
            if ($lockedReservation->payment_expires_at && $expiresAt->gt($lockedReservation->payment_expires_at)) {
                $expiresAt = $lockedReservation->payment_expires_at;
            }

            $payment->update([
                'external_payment_id' => $charge['external_payment_id'],
                'qr_payload' => $charge['qr_payload'],
                'checkout_url' => $charge['checkout_url'],
                'expires_at' => $expiresAt,
            ]);

            $lockedReservation->update([
                'status' => ReservationStatus::AwaitingPayment,
                'payment_status' => 'pending',
            ]);

            $this->writeAuditLog(
                $actor,
                (int) $lockedReservation->vendor_id,
                'payment.reservation_initiated',
                Payment::class,
                $payment->id,
                null,
                [
                    'payment_reference' => $payment->payment_reference,
                    'transaction_reference' => $transaction->transaction_reference,
                    'reservation_code' => $lockedReservation->reservation_code,
                    'amount' => $payableAmount,
                    'gateway_provider' => $payment->gateway_provider,
                ]
            );

            return [
                'payment' => $payment->fresh(['transaction', 'reservation', 'paymentMethod']),
                'transaction' => $transaction->fresh(),
                'reservation' => $lockedReservation->fresh(['location', 'parkingArea', 'parkingSlot']),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Create or reuse an authentic pending gateway payment QR for an exit gate device (no fake QR allowed).
     *
     * @return array{payment: Payment, transaction: Transaction, session: ParkingSession, reused: bool}
     */
    public function initiatePaymentForDevice(ParkingSession $session, ParkingGate $exitGate, ?string $methodCode = 'qris'): array
    {
        return DB::transaction(function () use ($session, $exitGate, $methodCode): array {
            $lockedSession = ParkingSession::withoutVendorScope()
                ->with(['location', 'ticket'])
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status === ParkingSessionStatus::Cancelled) {
                throw new DomainConflictException('Cannot pay for a cancelled parking session.', 'SESSION_CANCELLED');
            }

            if ($lockedSession->isPaid()) {
                throw new DomainConflictException('Payment has already been settled for this session.', 'SESSION_ALREADY_PAID');
            }

            $now = now();
            $calc = $this->pricingEngine->calculateFinal($lockedSession, $now);
            $payableAmount = (int) $calc['total_fee'];

            if ($payableAmount <= 0) {
                throw ValidationException::withMessages([
                    'parking_session_id' => ['Session is within grace period; no payment required.'],
                ]);
            }

            $existingPending = Payment::withoutVendorScope()
                ->with(['transaction', 'paymentMethod'])
                ->where('parking_session_id', $lockedSession->id)
                ->where('status', PaymentStatus::Pending->value)
                ->where('amount', $payableAmount)
                ->whereNotNull('qr_payload')
                ->where(function ($q) use ($now) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->latest('id')
                ->first();

            if ($existingPending) {
                $lockedSession->update([
                    'exit_gate_id' => $exitGate->id,
                    'duration_minutes' => $calc['duration_minutes'],
                    'calculated_fee' => $calc['calculated_fee'],
                    'total_fee' => $payableAmount,
                    'payment_status' => 'pending',
                    'status' => $lockedSession->status === ParkingSessionStatus::Active
                        ? ParkingSessionStatus::PaymentPending
                        : $lockedSession->status,
                ]);

                return [
                    'payment' => $existingPending,
                    'transaction' => $existingPending->transaction,
                    'session' => $lockedSession->fresh(['ticket', 'location']),
                    'reused' => true,
                ];
            }

            $cleanMethod = strtolower(trim((string) ($methodCode ?: 'qris')));
            $paymentMethod = PaymentMethod::withoutVendorScope()
                ->where('code', $cleanMethod)
                ->where(function ($q) use ($lockedSession) {
                    $q->where('vendor_id', $lockedSession->vendor_id)->orWhereNull('vendor_id');
                })
                ->orderByRaw('CASE WHEN vendor_id IS NULL THEN 1 ELSE 0 END')
                ->first();

            $gatewayCode = (string) config('payments.default_gateway', 'sandbox');
            $gateway = $this->gatewayManager->driver($gatewayCode);

            $transaction = Transaction::withoutVendorScope()
                ->where('parking_session_id', $lockedSession->id)
                ->whereIn('status', [TransactionStatus::Pending, TransactionStatus::Failed, TransactionStatus::Expired])
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($transaction) {
                $transaction->update([
                    'payment_method_id' => $paymentMethod?->id ?? $transaction->payment_method_id,
                    'gross_amount' => $payableAmount,
                    'vendor_net_amount' => $payableAmount,
                    'status' => TransactionStatus::Pending,
                ]);
            } else {
                $transaction = Transaction::withoutVendorScope()->create([
                    'transaction_reference' => $this->generateUniqueReference('TRX'),
                    'idempotency_key' => 'gate-tx:' . $lockedSession->id . ':' . Str::uuid(),
                    'vendor_id' => $lockedSession->vendor_id,
                    'location_id' => $lockedSession->location_id,
                    'user_id' => $lockedSession->user_id,
                    'parking_session_id' => $lockedSession->id,
                    'reservation_id' => $lockedSession->reservation_id,
                    'payment_method_id' => $paymentMethod?->id,
                    'transaction_type' => 'parking_session',
                    'gross_amount' => $payableAmount,
                    'platform_fee_amount' => 0,
                    'vendor_net_amount' => $payableAmount,
                    'currency' => config('payments.currency', 'IDR'),
                    'status' => TransactionStatus::Pending,
                    'metadata_json' => [
                        'session_code' => $lockedSession->session_code,
                        'exit_gate_id' => $exitGate->id,
                        'rate_name' => $calc['rate_name'],
                    ],
                ]);
            }

            $payment = Payment::withoutVendorScope()->create([
                'payment_reference' => $this->generateUniqueReference('PAY'),
                'idempotency_key' => 'gate-pay:' . Str::uuid(),
                'vendor_id' => $lockedSession->vendor_id,
                'transaction_id' => $transaction->id,
                'parking_session_id' => $lockedSession->id,
                'payment_method_id' => $paymentMethod?->id,
                'gateway_provider' => $gateway->providerCode(),
                'amount' => $payableAmount,
                'refunded_amount' => 0,
                'currency' => config('payments.currency', 'IDR'),
                'status' => PaymentStatus::Pending,
                'verified_by_webhook' => false,
            ]);

            $charge = $gateway->createCharge($payment, $transaction, $lockedSession);
            $payment->update([
                'external_payment_id' => $charge['external_payment_id'],
                'qr_payload' => $charge['qr_payload'],
                'checkout_url' => $charge['checkout_url'],
                'expires_at' => $charge['expires_at'],
            ]);

            $lockedSession->update([
                'exit_gate_id' => $exitGate->id,
                'duration_minutes' => $calc['duration_minutes'],
                'calculated_fee' => $calc['calculated_fee'],
                'total_fee' => $payableAmount,
                'payment_status' => 'pending',
                'status' => $lockedSession->status === ParkingSessionStatus::Active
                    ? ParkingSessionStatus::PaymentPending
                    : $lockedSession->status,
            ]);

            $this->writeAuditLog(
                null,
                (int) $lockedSession->vendor_id,
                'payment.gate_qr_initiated',
                Payment::class,
                $payment->id,
                null,
                [
                    'payment_reference' => $payment->payment_reference,
                    'session_code' => $lockedSession->session_code,
                    'exit_gate_id' => $exitGate->id,
                    'amount' => $payableAmount,
                    'gateway_provider' => $payment->gateway_provider,
                ]
            );

            return [
                'payment' => $payment->fresh(['transaction', 'parkingSession', 'paymentMethod']),
                'transaction' => $transaction->fresh(),
                'session' => $lockedSession->fresh(['ticket', 'location']),
                'reused' => false,
            ];
        });
    }

    /**
     * Handle and cryptographically verify incoming payment gateway webhooks.
     *
     * @return array{
     *   http_status: int,
     *   status: string,
     *   message: string,
     *   duplicate: bool,
     *   payment: ?Payment,
     *   transaction: ?Transaction,
     *   session: ?ParkingSession,
     *   webhook_log: ?PaymentWebhookLog
     * }
     */
    public function handleWebhook(
        string $provider,
        string $rawBody,
        array $payload,
        ?string $signature,
        array $headers = [],
    ): array {
        $providerKey = strtolower(trim($provider));

        try {
            $gateway = $this->gatewayManager->driver($providerKey);
        } catch (InvalidArgumentException $e) {
            return [
                'http_status' => 404,
                'status' => 'error',
                'message' => $e->getMessage(),
                'duplicate' => false,
                'payment' => null,
                'transaction' => null,
                'session' => null,
                'webhook_log' => null,
            ];
        }

        $parsed = $gateway->parseWebhookPayload($payload);
        $rawEventId = $parsed['event_id'];

        // 1. Validate HMAC signature BEFORE trusting any payload data
        if (! $gateway->verifyWebhookSignature($rawBody, $signature, $headers)) {
            $rejectedLog = PaymentWebhookLog::create([
                'provider' => $providerKey,
                'event_id' => $rawEventId !== '' ? 'rejected:' . $rawEventId . ':' . Str::random(6) : 'rejected:' . Str::uuid()->toString(),
                'signature_valid' => false,
                'http_status' => 401,
                'processing_status' => 'rejected',
                'rejection_reason' => 'Invalid or missing webhook HMAC signature.',
                'payload_json' => $payload,
                'headers_json' => $this->sanitizeHeaders($headers),
                'processed_at' => now(),
            ]);

            return [
                'http_status' => 401,
                'status' => 'error',
                'message' => 'Invalid webhook signature.',
                'duplicate' => false,
                'payment' => null,
                'transaction' => null,
                'session' => null,
                'webhook_log' => $rejectedLog,
            ];
        }

        // 2. Require event_id for replay protection
        if ($rawEventId === '') {
            return [
                'http_status' => 422,
                'status' => 'error',
                'message' => 'Webhook payload is missing required event_id.',
                'duplicate' => false,
                'payment' => null,
                'transaction' => null,
                'session' => null,
                'webhook_log' => null,
            ];
        }

        // 3. Fast duplicate replay detection on (provider, event_id)
        $existingLog = PaymentWebhookLog::where('provider', $providerKey)
            ->where('event_id', $rawEventId)
            ->first();

        if ($existingLog) {
            $existingPayment = $existingLog->payment_id
                ? Payment::withoutVendorScope()->with(['transaction', 'parkingSession'])->find($existingLog->payment_id)
                : null;

            return [
                'http_status' => 200,
                'status' => 'success',
                'message' => 'Duplicate webhook event ignored idempotently.',
                'duplicate' => true,
                'payment' => $existingPayment,
                'transaction' => $existingPayment?->transaction,
                'session' => $existingPayment?->parkingSession,
                'webhook_log' => $existingLog,
            ];
        }

        return DB::transaction(function () use ($providerKey, $parsed, $payload, $headers, $rawEventId): array {
            $paymentQuery = Payment::withoutVendorScope()->lockForUpdate();

            if (! empty($parsed['payment_reference'])) {
                $paymentQuery->where('payment_reference', $parsed['payment_reference']);
            } elseif (! empty($parsed['external_payment_id'])) {
                $paymentQuery->where('external_payment_id', $parsed['external_payment_id']);
            } else {
                $paymentQuery->whereRaw('1 = 0');
            }

            $payment = $paymentQuery->first();

            if (! $payment) {
                $log = PaymentWebhookLog::create([
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'signature_valid' => true,
                    'http_status' => 404,
                    'processing_status' => 'rejected',
                    'rejection_reason' => 'Referenced payment record was not found.',
                    'payload_json' => $payload,
                    'headers_json' => $this->sanitizeHeaders($headers),
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 404,
                    'status' => 'error',
                    'message' => 'Payment record not found.',
                    'duplicate' => false,
                    'payment' => null,
                    'transaction' => null,
                    'session' => null,
                    'webhook_log' => $log,
                ];
            }

            // 4. Enforce tenant/vendor boundary on webhook if vendor_id is asserted
            if ($parsed['vendor_id'] !== null && (int) $parsed['vendor_id'] !== (int) $payment->vendor_id) {
                $log = PaymentWebhookLog::create([
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'vendor_id' => $payment->vendor_id,
                    'transaction_id' => $payment->transaction_id,
                    'payment_id' => $payment->id,
                    'signature_valid' => true,
                    'http_status' => 403,
                    'processing_status' => 'rejected',
                    'rejection_reason' => 'Vendor boundary mismatch on webhook payload.',
                    'payload_json' => $payload,
                    'headers_json' => $this->sanitizeHeaders($headers),
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 403,
                    'status' => 'error',
                    'message' => 'Forbidden: webhook vendor_id does not match payment tenant.',
                    'duplicate' => false,
                    'payment' => null,
                    'transaction' => null,
                    'session' => null,
                    'webhook_log' => $log,
                ];
            }

            $transaction = Transaction::withoutVendorScope()
                ->whereKey($payment->transaction_id)
                ->lockForUpdate()
                ->first();

            $sessionId = $payment->parking_session_id ?? $transaction?->parking_session_id;
            $session = $sessionId
                ? ParkingSession::withoutVendorScope()->whereKey($sessionId)->lockForUpdate()->first()
                : null;

            $reservationId = $payment->reservation_id ?? $transaction?->reservation_id;
            $reservation = $reservationId
                ? Reservation::withoutVendorScope()->whereKey($reservationId)->lockForUpdate()->first()
                : null;

            $eventStatus = $parsed['status'];
            $now = now();

            // 5. Handle already-settled payments idempotently
            if ($eventStatus === 'paid' && (($payment->status->isPaid() && $payment->verified_by_webhook) || ($transaction && $transaction->status === TransactionStatus::Paid))) {
                $log = PaymentWebhookLog::create([
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'vendor_id' => $payment->vendor_id,
                    'transaction_id' => $transaction?->id,
                    'payment_id' => $payment->id,
                    'signature_valid' => true,
                    'http_status' => 200,
                    'processing_status' => 'duplicate',
                    'rejection_reason' => 'Transaction already settled.',
                    'payload_json' => $payload,
                    'headers_json' => $this->sanitizeHeaders($headers),
                    'processed_at' => $now,
                ]);

                return [
                    'http_status' => 200,
                    'status' => 'success',
                    'message' => 'Payment already settled; webhook processed idempotently.',
                    'duplicate' => true,
                    'payment' => $payment->fresh(),
                    'transaction' => $transaction?->fresh(),
                    'session' => $session?->fresh(),
                    'webhook_log' => $log,
                ];
            }

            // 6. Validate amount strictly on settlement events
            if ($eventStatus === 'paid' && ($parsed['amount'] === null || (int) $parsed['amount'] !== (int) $payment->amount)) {
                $log = PaymentWebhookLog::create([
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'vendor_id' => $payment->vendor_id,
                    'transaction_id' => $transaction?->id,
                    'payment_id' => $payment->id,
                    'signature_valid' => true,
                    'http_status' => 422,
                    'processing_status' => 'rejected',
                    'rejection_reason' => "Webhook amount ({$parsed['amount']}) does not match expected payment amount ({$payment->amount}).",
                    'payload_json' => $payload,
                    'headers_json' => $this->sanitizeHeaders($headers),
                    'processed_at' => $now,
                ]);

                return [
                    'http_status' => 422,
                    'status' => 'error',
                    'message' => 'Payment amount verification failed.',
                    'duplicate' => false,
                    'payment' => null,
                    'transaction' => null,
                    'session' => null,
                    'webhook_log' => $log,
                ];
            }

            // 7. Apply verified state transition
            if ($eventStatus === 'paid') {
                $payment->update([
                    'external_payment_id' => $parsed['external_payment_id'] ?: $payment->external_payment_id,
                    'status' => PaymentStatus::Paid,
                    'verified_by_webhook' => true,
                    'webhook_verified_at' => $now,
                    'webhook_payload_json' => $payload,
                    'paid_at' => $now,
                ]);

                if ($transaction) {
                    $transaction->update([
                        'status' => TransactionStatus::Paid,
                        'paid_at' => $now,
                    ]);
                }

                if ($session) {
                    $nextSessionStatus = in_array($session->status, [
                        ParkingSessionStatus::Active,
                        ParkingSessionStatus::PaymentPending,
                        ParkingSessionStatus::AwaitingPayment,
                    ], true)
                        ? ParkingSessionStatus::ExitAuthorized
                        : $session->status;

                    $session->update([
                        'payment_status' => 'paid',
                        'paid_at' => $now,
                        'exit_authorized_at' => $session->exit_authorized_at ?? $now,
                        'status' => $nextSessionStatus,
                    ]);

                    if ($session->exit_gate_id) {
                        app(GateControlService::class)->onPaymentSettledForSession($session->fresh(['ticket', 'exitGate']));
                    }
                }

                if ($reservation && ! $reservation->isPaid()) {
                    $reservationUpdate = [
                        'payment_status' => 'paid',
                        'paid_at' => $now,
                    ];
                    if ($reservation->status->isAwaitingPayment()) {
                        $reservationUpdate['status'] = ReservationStatus::Confirmed;
                    }
                    $reservation->update($reservationUpdate);
                }
            } elseif ($eventStatus === 'failed') {
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'failure_reason' => $parsed['failure_reason'] ?: 'Payment declined by gateway.',
                    'webhook_verified_at' => $now,
                    'webhook_payload_json' => $payload,
                ]);

                if ($transaction && $transaction->status !== TransactionStatus::Paid) {
                    $transaction->update(['status' => TransactionStatus::Failed]);
                }

                if ($session && ! $session->isPaid()) {
                    $session->update(['payment_status' => 'failed']);
                }

                if ($reservation && ! $reservation->isPaid()) {
                    $reservation->update(['payment_status' => 'failed']);
                }
            } elseif ($eventStatus === 'expired') {
                $payment->update([
                    'status' => PaymentStatus::Expired,
                    'failure_reason' => $parsed['failure_reason'] ?: 'Payment intent expired.',
                    'webhook_verified_at' => $now,
                    'webhook_payload_json' => $payload,
                ]);

                if ($transaction && $transaction->status !== TransactionStatus::Paid) {
                    $transaction->update(['status' => TransactionStatus::Expired]);
                }

                if ($session && ! $session->isPaid()) {
                    $session->update(['payment_status' => 'expired']);
                }

                if ($reservation && ! $reservation->isPaid() && $reservation->status->isAwaitingPayment()) {
                    $reservation->update([
                        'status' => ReservationStatus::Expired,
                        'payment_status' => 'expired',
                        'expired_at' => $now,
                        'qr_cancelled_at' => $reservation->qr_cancelled_at ?? $now,
                    ]);
                    if ($reservation->parking_slot_id) {
                        app(ParkingAvailabilityService::class)->releaseSlotIfUnused((int) $reservation->parking_slot_id, $now);
                    }
                }
            } elseif ($eventStatus === 'refunded') {
                $refundAmount = $parsed['amount'] !== null ? min((int) $parsed['amount'], (int) $payment->amount) : (int) $payment->amount;
                $isPartial = $refundAmount < (int) $payment->amount;

                $payment->update([
                    'status' => $isPartial ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
                    'refunded_amount' => $refundAmount,
                    'webhook_verified_at' => $now,
                    'webhook_payload_json' => $payload,
                ]);

                if ($transaction) {
                    $transaction->update([
                        'status' => $isPartial ? TransactionStatus::PartiallyRefunded : TransactionStatus::Refunded,
                    ]);
                }

                if ($session) {
                    $session->update([
                        'payment_status' => $isPartial ? 'partially_refunded' : 'refunded',
                    ]);
                }

                if ($reservation) {
                    $reservation->update([
                        'payment_status' => $isPartial ? 'partially_refunded' : 'refunded',
                        'refund_status' => 'refunded',
                        'refund_amount' => $refundAmount,
                    ]);
                }
            } else {
                $log = PaymentWebhookLog::create([
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'vendor_id' => $payment->vendor_id,
                    'transaction_id' => $transaction?->id,
                    'payment_id' => $payment->id,
                    'signature_valid' => true,
                    'http_status' => 422,
                    'processing_status' => 'rejected',
                    'rejection_reason' => "Unsupported webhook status [{$eventStatus}].",
                    'payload_json' => $payload,
                    'headers_json' => $this->sanitizeHeaders($headers),
                    'processed_at' => $now,
                ]);

                return [
                    'http_status' => 422,
                    'status' => 'error',
                    'message' => "Unsupported webhook status [{$eventStatus}].",
                    'duplicate' => false,
                    'payment' => null,
                    'transaction' => null,
                    'session' => null,
                    'webhook_log' => $log,
                ];
            }

            $log = PaymentWebhookLog::create([
                'provider' => $providerKey,
                'event_id' => $rawEventId,
                'vendor_id' => $payment->vendor_id,
                'transaction_id' => $transaction?->id,
                'payment_id' => $payment->id,
                'signature_valid' => true,
                'http_status' => 200,
                'processing_status' => 'processed',
                'payload_json' => $payload,
                'headers_json' => $this->sanitizeHeaders($headers),
                'processed_at' => $now,
            ]);

            $this->writeAuditLog(
                null,
                (int) $payment->vendor_id,
                "payment.webhook_{$eventStatus}",
                Payment::class,
                $payment->id,
                null,
                [
                    'provider' => $providerKey,
                    'event_id' => $rawEventId,
                    'payment_reference' => $payment->payment_reference,
                    'status' => $eventStatus,
                    'amount' => $payment->amount,
                ]
            );

            $locationId = $session?->location_id ?? $reservation?->location_id ?? $transaction?->location_id;
            $locName = $locationId
                ? (\App\Models\Location::withoutVendorScope()->whereKey($locationId)->value('name') ?? 'Parking Location')
                : 'Parking Location';
            $driverUserId = $session?->user_id ?? $reservation?->user_id ?? $transaction?->user_id;
            $refCode = $reservation?->reservation_code ?? ($session?->session_code ?? $payment->payment_reference);

            if ($eventStatus === 'paid') {
                app(EventCenterService::class)->recordAndDispatch('PAYMENT_COMPLETED', 'payment_webhook', [
                    'category' => 'payment',
                    'priority' => 'success',
                    'vendor_id' => $payment->vendor_id,
                    'location_id' => $locationId,
                    'related_type' => Payment::class,
                    'related_id' => (string) $payment->id,
                    'dedupe_key' => 'pay-paid:' . $payment->id,
                    'payload' => [
                        'driver_user_id' => $driverUserId,
                        'location_name' => $locName,
                        'reference_code' => $refCode,
                        'payment_reference' => $payment->payment_reference,
                        'reservation_code' => $reservation?->reservation_code,
                        'session_code' => $session?->session_code,
                        'amount' => (int) $payment->amount,
                    ],
                ]);

                if ($reservation) {
                    app(EventCenterService::class)->recordAndDispatch('RESERVATION_CONFIRMED', 'payment_webhook', [
                        'category' => 'reservation',
                        'priority' => 'success',
                        'vendor_id' => $reservation->vendor_id,
                        'location_id' => $reservation->location_id,
                        'related_type' => Reservation::class,
                        'related_id' => (string) $reservation->id,
                        'dedupe_key' => 'rsv-confirmed:' . $reservation->id,
                        'payload' => [
                            'driver_user_id' => $reservation->user_id,
                            'location_name' => $locName,
                            'reference_code' => $reservation->reservation_code,
                            'plate_number' => $reservation->plate_number,
                            'reservation_code' => $reservation->reservation_code,
                        ],
                    ]);
                }
            } elseif ($eventStatus === 'failed') {
                app(EventCenterService::class)->recordAndDispatch('PAYMENT_FAILED', 'payment_webhook', [
                    'category' => 'payment',
                    'priority' => 'warning',
                    'vendor_id' => $payment->vendor_id,
                    'location_id' => $locationId,
                    'related_type' => Payment::class,
                    'related_id' => (string) $payment->id,
                    'dedupe_key' => 'pay-fail:' . $payment->id,
                    'payload' => [
                        'driver_user_id' => $driverUserId,
                        'location_name' => $locName,
                        'reference_code' => $refCode,
                        'payment_reference' => $payment->payment_reference,
                        'reservation_code' => $reservation?->reservation_code,
                        'reason' => $payment->failure_reason,
                    ],
                ]);
            }

            return [
                'http_status' => 200,
                'status' => 'success',
                'message' => "Webhook event [{$eventStatus}] processed cleanly.",
                'duplicate' => false,
                'payment' => $payment->fresh(['transaction', 'parkingSession', 'reservation']),
                'transaction' => $transaction?->fresh(),
                'session' => $session?->fresh(['ticket', 'location']),
                'reservation' => $reservation?->fresh(['location', 'parkingArea', 'parkingSlot']),
                'webhook_log' => $log,
            ];
        });
    }

    private function generateUniqueReference(string $prefix): string
    {
        return $prefix . '-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(6));
    }

    private function sanitizeHeaders(array $headers): array
    {
        $allowed = ['content-type', 'x-nusapark-signature', 'user-agent'];
        $clean = [];
        foreach ($headers as $key => $value) {
            $lk = strtolower((string) $key);
            if (in_array($lk, $allowed, true)) {
                $clean[$lk] = is_array($value) ? ($value[0] ?? null) : $value;
            }
        }

        return $clean;
    }

    private function writeAuditLog(
        ?User $actor,
        int $vendorId,
        string $action,
        string $auditableType,
        int $auditableId,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        AuditLog::withoutVendorScope()->create([
            'vendor_id' => $vendorId,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor ? (RoleRegistry::normalizeRoleSlug($actor->role, $actor->account_type) ?? $actor->role) : 'webhook',
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }
}
