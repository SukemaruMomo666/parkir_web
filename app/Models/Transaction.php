<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'transaction_reference',
        'idempotency_key',
        'vendor_id',
        'location_id',
        'user_id',
        'parking_session_id',
        'reservation_id',
        'payment_method_id',
        'transaction_type',
        'gross_amount',
        'platform_fee_amount',
        'vendor_net_amount',
        'currency',
        'status',
        'paid_at',
        'reconciled_at',
        'reconciled_by',
        'reconciliation_notes',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'platform_fee_amount' => 'integer',
            'vendor_net_amount' => 'integer',
            'status' => TransactionStatus::class,
            'paid_at' => 'datetime',
            'reconciled_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function scopeOwnedByDriver(Builder $query, int|User $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->withoutVendorScope()->where('user_id', $userId);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public function reconciledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
