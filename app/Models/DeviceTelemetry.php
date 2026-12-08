<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceTelemetry extends Model
{
    use BelongsToVendor;

    public const UPDATED_AT = null;

    protected $table = 'device_telemetry';

    protected $fillable = [
        'vendor_id',
        'location_id',
        'iot_device_id',
        'gate_id',
        'idempotency_key',
        'metric_type',
        'metric_value',
        'cpu_temp',
        'free_heap',
        'rssi',
        'voltage',
        'sensor_state',
        'servo_angle',
        'payload_json',
        'recorded_at',
        'device_measured_at',
    ];

    protected function casts(): array
    {
        return [
            'cpu_temp' => 'decimal:2',
            'free_heap' => 'integer',
            'rssi' => 'integer',
            'voltage' => 'decimal:2',
            'servo_angle' => 'integer',
            'payload_json' => 'array',
            'recorded_at' => 'datetime',
            'device_measured_at' => 'datetime',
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
