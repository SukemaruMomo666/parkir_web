<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParkingSlot extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'parking_area_id',
        'iot_device_id',
        'slot_code',
        'slot_number',
        'vehicle_type',
        'occupancy_status',
        'is_reservable',
        'is_active',
        'maintenance_note',
        'coord_x',
        'coord_y',
        'last_status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_reservable' => 'boolean',
            'is_active' => 'boolean',
            'coord_x' => 'integer',
            'coord_y' => 'integer',
            'last_status_changed_at' => 'datetime',
        ];
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class, 'iot_device_id');
    }

    public function activeSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class)->where('status', 'active');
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

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
