<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use BelongsToVendor, HasFactory, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'code',
        'name',
        'slug',
        'description',
        'address',
        'city',
        'province',
        'postal_code',
        'latitude',
        'longitude',
        'timezone',
        'opening_time',
        'closing_time',
        'operational_days',
        'contact_phone',
        'contact_person',
        'facility_type',
        'zone',
        'operating_hours_json',
        'is_24_hours',
        'supports_reservation',
        'supports_anpr',
        'supports_ev_charging',
        'reservation_policy_json',
        'total_capacity',
        'status',
        'status_note',
        'image_path',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'operational_days' => 'array',
            'operating_hours_json' => 'array',
            'is_24_hours' => 'boolean',
            'supports_reservation' => 'boolean',
            'supports_anpr' => 'boolean',
            'supports_ev_charging' => 'boolean',
            'reservation_policy_json' => 'array',
            'total_capacity' => 'integer',
        ];
    }

    public function reservationPolicy(?string $key = null, mixed $default = null): mixed
    {
        $policy = is_array($this->reservation_policy_json) ? $this->reservation_policy_json : [];

        if ($key === null) {
            return $policy;
        }

        return $policy[$key] ?? $default;
    }

    public function hasValidCoordinates(): bool
    {
        return $this->latitude !== null
            && $this->longitude !== null
            && (float) $this->latitude >= -90.0
            && (float) $this->latitude <= 90.0
            && (float) $this->longitude >= -180.0
            && (float) $this->longitude <= 180.0;
    }

    public function photoUrl(): ?string
    {
        if (empty($this->image_path)) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http://') || str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }

        return '/storage/' . ltrim($this->image_path, '/');
    }

    public function operatingHoursLabel(): string
    {
        if ($this->is_24_hours) {
            return '24 Hours';
        }

        if (! empty($this->opening_time) && ! empty($this->closing_time)) {
            return $this->opening_time . ' - ' . $this->closing_time;
        }

        return $this->operating_hours_json['display'] ?? '06:00 - 22:00';
    }

    public function scopePubliclyDiscoverable(Builder $query): Builder
    {
        return $query->withoutVendorScope()->where('status', 'operational');
    }

    public function parkingAreas(): HasMany
    {
        return $this->hasMany(ParkingArea::class);
    }

    public function parkingGates(): HasMany
    {
        return $this->hasMany(ParkingGate::class);
    }

    public function parkingSlots(): HasMany
    {
        return $this->hasMany(ParkingSlot::class);
    }

    public function parkingRates(): HasMany
    {
        return $this->hasMany(ParkingRate::class);
    }

    public function parkingSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function iotDevices(): HasMany
    {
        return $this->hasMany(IoTDevice::class);
    }
}
