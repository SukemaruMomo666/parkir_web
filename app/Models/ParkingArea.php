<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParkingArea extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'code',
        'name',
        'description',
        'vehicle_category',
        'floor_label',
        'zone_type',
        'gates_assigned',
        'capacity',
        'status',
        'map_layout_json',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'map_layout_json' => 'array',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function parkingSlots(): HasMany
    {
        return $this->hasMany(ParkingSlot::class);
    }

    public function parkingGates(): HasMany
    {
        return $this->hasMany(ParkingGate::class);
    }

    public function parkingRates(): HasMany
    {
        return $this->hasMany(ParkingRate::class);
    }
}
