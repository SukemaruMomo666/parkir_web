<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GateEvent extends Model
{
    use BelongsToVendor;

    public const UPDATED_AT = null;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'gate_id',
        'iot_device_id',
        'parking_session_id',
        'event_type',
        'plate_number',
        'confidence_score',
        'image_path',
        'payload_json',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence_score' => 'decimal:2',
            'payload_json' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function gate(): BelongsTo
    {
        return $this->belongsTo(ParkingGate::class, 'gate_id');
    }

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class, 'iot_device_id');
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class);
    }
}
