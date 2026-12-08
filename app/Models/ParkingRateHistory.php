<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParkingRateHistory extends Model
{
    use BelongsToVendor;

    public const UPDATED_AT = null;

    protected $fillable = [
        'parking_rate_id',
        'vendor_id',
        'location_id',
        'changed_by_user_id',
        'action',
        'snapshot_json',
        'change_reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function parkingRate(): BelongsTo
    {
        return $this->belongsTo(ParkingRate::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
