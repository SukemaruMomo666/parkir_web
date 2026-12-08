<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceLog extends Model
{
    use BelongsToVendor;

    public const UPDATED_AT = null;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'iot_device_id',
        'gate_id',
        'idempotency_key',
        'log_level',
        'event_type',
        'message',
        'context_json',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'context_json' => 'array',
            'logged_at' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class, 'iot_device_id');
    }

    public function gate(): BelongsTo
    {
        return $this->belongsTo(ParkingGate::class, 'gate_id');
    }
}
