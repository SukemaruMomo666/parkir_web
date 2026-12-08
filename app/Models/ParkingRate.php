<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParkingRate extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'parking_area_id',
        'name',
        'description',
        'vehicle_type',
        'pricing_model',
        'base_duration_minutes',
        'base_fee',
        'hourly_fee',
        'daily_max_fee',
        'grace_period_minutes',
        'reservation_fee',
        'applicable_days',
        'rules_json',
        'is_active',
        'effective_from',
        'effective_until',
    ];

    protected function casts(): array
    {
        return [
            'base_duration_minutes' => 'integer',
            'base_fee' => 'integer',
            'hourly_fee' => 'integer',
            'daily_max_fee' => 'integer',
            'grace_period_minutes' => 'integer',
            'reservation_fee' => 'integer',
            'applicable_days' => 'array',
            'rules_json' => 'array',
            'is_active' => 'boolean',
            'effective_from' => 'datetime',
            'effective_until' => 'datetime',
        ];
    }

    public function toSnapshot(): array
    {
        return [
            'parking_rate_id' => $this->id,
            'parking_area_id' => $this->parking_area_id,
            'name' => $this->name,
            'description' => $this->description,
            'vehicle_type' => $this->vehicle_type,
            'pricing_model' => $this->pricing_model,
            'base_duration_minutes' => $this->base_duration_minutes,
            'base_fee' => $this->base_fee,
            'hourly_fee' => $this->hourly_fee,
            'daily_max_fee' => $this->daily_max_fee,
            'grace_period_minutes' => $this->grace_period_minutes,
            'reservation_fee' => $this->reservation_fee,
            'applicable_days' => $this->applicable_days,
            'rules_json' => $this->rules_json,
            'is_active' => $this->is_active,
            'effective_from' => $this->effective_from?->toIso8601String(),
            'effective_until' => $this->effective_until?->toIso8601String(),
            'captured_at' => now()->toIso8601String(),
        ];
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ParkingRateHistory::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function parkingArea(): BelongsTo
    {
        return $this->belongsTo(ParkingArea::class);
    }

    public function parkingSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }
}
