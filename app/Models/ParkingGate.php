<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParkingGate extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'parking_area_id',
        'associated_device_id',
        'code',
        'name',
        'lane_name',
        'barrier_type',
        'direction',
        'description',
        'barrier_state',
        'operational_status',
        'connection_status',
        'vehicle_present',
        'last_sensor_event_at',
        'last_command_id',
        'servo_status',
        'sensor_status',
        'camera_status',
        'qr_scanner_status',
        'lcd_status',
        'last_command_at',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'vehicle_present' => 'boolean',
            'last_sensor_event_at' => 'datetime',
            'last_command_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function associatedDevice(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class, 'associated_device_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function parkingArea(): BelongsTo
    {
        return $this->belongsTo(ParkingArea::class);
    }

    public function iotDevices(): HasMany
    {
        return $this->hasMany(IoTDevice::class, 'gate_id');
    }

    public function gateCommands(): HasMany
    {
        return $this->hasMany(GateCommand::class, 'gate_id');
    }

    public function latestCommand(): HasOne
    {
        return $this->hasOne(GateCommand::class, 'gate_id')->latestOfMany('id');
    }

    public function gateEvents(): HasMany
    {
        return $this->hasMany(GateEvent::class, 'gate_id');
    }

    public function entrySessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class, 'entry_gate_id');
    }

    public function exitSessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class, 'exit_gate_id');
    }
}
