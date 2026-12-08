<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Reservation extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'reservation_code',
        'reservation_type',
        'idempotency_key',
        'vendor_id',
        'location_id',
        'parking_area_id',
        'parking_slot_id',
        'user_id',
        'vehicle_id',
        'parking_rate_id',
        'plate_number',
        'vehicle_type',
        'scheduled_start_at',
        'scheduled_end_at',
        'parking_fee',
        'reservation_fee',
        'total_amount',
        'rate_snapshot_json',
        'qr_checkin_code',
        'qr_token',
        'qr_payload',
        'qr_expires_at',
        'qr_used_at',
        'qr_cancelled_at',
        'status',
        'payment_status',
        'payment_expires_at',
        'paid_at',
        'checked_in_at',
        'checked_in_by_user_id',
        'checked_in_method',
        'completed_at',
        'expired_at',
        'no_show_at',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
        'refund_status',
        'refund_amount',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'parking_fee' => 'integer',
            'reservation_fee' => 'integer',
            'total_amount' => 'integer',
            'refund_amount' => 'integer',
            'rate_snapshot_json' => 'array',
            'metadata_json' => 'array',
            'status' => ReservationStatus::class,
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'qr_expires_at' => 'datetime',
            'qr_used_at' => 'datetime',
            'qr_cancelled_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
            'expired_at' => 'datetime',
            'no_show_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeOwnedByDriver(Builder $query, int|User $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->withoutVendorScope()->where('user_id', $userId);
    }

    public function isPaid(): bool
    {
        return in_array(strtolower((string) $this->payment_status), ['paid', 'settled', 'waived'], true);
    }

    public function isSpecificSlot(): bool
    {
        return $this->reservation_type === 'specific_slot' || $this->parking_slot_id !== null;
    }

    public function isQrUsable(?CarbonInterface $at = null): bool
    {
        $now = $at ?? now();

        return $this->status === ReservationStatus::Confirmed
            && $this->qr_token !== null
            && $this->qr_used_at === null
            && $this->qr_cancelled_at === null
            && ($this->qr_expires_at === null || $this->qr_expires_at->isFuture() || $this->qr_expires_at->gte($now));
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function parkingArea(): BelongsTo
    {
        return $this->belongsTo(ParkingArea::class);
    }

    public function parkingSlot(): BelongsTo
    {
        return $this->belongsTo(ParkingSlot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function parkingRate(): BelongsTo
    {
        return $this->belongsTo(ParkingRate::class);
    }

    public function checkedInByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_user_id');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function parkingSession(): HasOne
    {
        return $this->hasOne(ParkingSession::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
