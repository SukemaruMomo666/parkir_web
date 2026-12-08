<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\Concerns\BelongsToVendor;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Payment extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'payment_reference',
        'idempotency_key',
        'vendor_id',
        'transaction_id',
        'parking_session_id',
        'reservation_id',
        'payment_method_id',
        'gateway_provider',
        'external_payment_id',
        'amount',
        'refunded_amount',
        'currency',
        'status',
        'failure_reason',
        'qr_payload',
        'checkout_url',
        'verified_by_webhook',
        'webhook_verified_at',
        'webhook_payload_json',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'refunded_amount' => 'integer',
            'status' => PaymentStatus::class,
            'verified_by_webhook' => 'boolean',
            'webhook_verified_at' => 'datetime',
            'webhook_payload_json' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Frontend claims alone must never settle a payment without server/gateway verification.
     */
    public function rejectUntrustedClientSettlement(): never
    {
        throw new DomainException('Payments cannot be marked as settled from an unverified client payload.');
    }

    /**
     * Idempotently settle payment and its parent transaction upon verified gateway webhook.
     */
    public function markSettledFromWebhook(string $externalPaymentId, array $webhookPayload = []): self
    {
        if (trim($externalPaymentId) === '') {
            throw new DomainException('External gateway payment ID is required for webhook settlement.');
        }

        return DB::transaction(function () use ($externalPaymentId, $webhookPayload): self {
            $locked = static::withoutVendorScope()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($locked->status instanceof PaymentStatus && $locked->status->isPaid() && $locked->verified_by_webhook) {
                return $locked;
            }

            $now = now();

            $locked->update([
                'external_payment_id' => $externalPaymentId,
                'status' => PaymentStatus::Settled,
                'verified_by_webhook' => true,
                'webhook_verified_at' => $now,
                'webhook_payload_json' => $webhookPayload,
                'paid_at' => $now,
            ]);

            $transaction = Transaction::withoutVendorScope()->whereKey($locked->transaction_id)->lockForUpdate()->first();
            if ($transaction && $transaction->status !== TransactionStatus::Paid) {
                $transaction->update([
                    'status' => TransactionStatus::Paid,
                    'paid_at' => $now,
                ]);
            }

            return $locked->fresh();
        });
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(PaymentWebhookLog::class);
    }
}
