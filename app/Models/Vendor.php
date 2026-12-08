<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'legal_name',
        'slug',
        'tax_id',
        'contact_email',
        'contact_phone',
        'address',
        'city',
        'province',
        'status',
        'platform_fee_bps',
        'settings_json',
    ];

    protected function casts(): array
    {
        return [
            'platform_fee_bps' => 'integer',
            'settings_json' => 'array',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'vendor_user')
            ->withPivot([
                'role_id',
                'role_slug',
                'is_primary',
                'status',
                'assigned_location_ids',
                'invited_at',
                'joined_at',
            ])
            ->withTimestamps();
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function parkingGates(): HasMany
    {
        return $this->hasMany(ParkingGate::class);
    }

    public function iotDevices(): HasMany
    {
        return $this->hasMany(IoTDevice::class);
    }

    public function parkingSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function vendorBillings(): HasMany
    {
        return $this->hasMany(VendorBilling::class);
    }

    public function externalIntegrations(): HasMany
    {
        return $this->hasMany(ExternalIntegration::class);
    }
}
