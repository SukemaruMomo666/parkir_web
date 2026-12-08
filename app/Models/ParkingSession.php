<?php

namespace App\Models;

use App\Enums\ParkingSessionStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ParkingSession extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'session_code',
        'idempotency_key',
        'exit_idempotency_key',
        'vendor_id',
        'location_id',
        'parking_area_id',
        'parking_slot_id',
        'entry_gate_id',
        'exit_gate_id',
        'user_id',
        'vehicle_id',
        'parking_rate_id',
        'reservation_id',
        'plate_number',
        'anpr_raw_plate',
        'anpr_confidence',
        'plate_corrected_at',
        'plate_corrected_by',
        'vehicle_type',
        'entry_method',
        'entry_image_path',
        'exit_image_path',
        'entered_at',
        'exited_at',
        'exit_authorized_at',
        'duration_minutes',
        'rate_snapshot_json',
        'calculated_fee',
        'discount_amount',
        'total_fee',
        'status',
        'payment_status',
        'paid_at',
        'flag_reason',
        'resolved_notes',
    ];

    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
            'exit_authorized_at' => 'datetime',
            'plate_corrected_at' => 'datetime',
            'paid_at' => 'datetime',
            'anpr_confidence' => 'float',
            'duration_minutes' => 'integer',
            'rate_snapshot_json' => 'array',
            'calculated_fee' => 'integer',
            'discount_amount' => 'integer',
            'total_fee' => 'integer',
            'status' => ParkingSessionStatus::class,
        ];
    }

    public static function captureRateSnapshot(ParkingRate $rate): array
    {
        return $rate->toSnapshot();
    }

    public function isPaid(): bool
    {
        return in_array(strtolower((string) $this->payment_status), ['paid', 'settled', 'waived'], true);
    }

    public function scopeOwnedByDriver(Builder $query, int|User $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->withoutVendorScope()->where('user_id', $userId);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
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

    public function entryGate(): BelongsTo
    {
        return $this->belongsTo(ParkingGate::class, 'entry_gate_id');
    }

    public function exitGate(): BelongsTo
    {
        return $this->belongsTo(ParkingGate::class, 'exit_gate_id');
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

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function plateCorrectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'plate_corrected_by');
    }

    public function ticket(): HasOne
    {
        return $this->hasOne(ParkingTicket::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function gateEvents(): HasMany
    {
        return $this->hasMany(GateEvent::class);
    }
}
