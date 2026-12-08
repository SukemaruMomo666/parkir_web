<?php

namespace App\Models;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class IoTDevice extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $table = 'iot_devices';

    protected $fillable = [
        'vendor_id',
        'location_id',
        'gate_id',
        'device_type_id',
        'parent_device_id',
        'device_code',
        'device_name',
        'description',
        'device_type',
        'serial_number',
        'connection_status',
        'operational_status',
        'last_seen_at',
        'last_heartbeat_at',
        'heartbeat_interval_seconds',
        'firmware_version',
        'uptime_seconds',
        'local_ip',
        'mac_address',
        'metadata_json',
        'config_json',
        'config_version',
        'last_error_message',
    ];

    protected function casts(): array
    {
        return [
            'connection_status' => DeviceConnectionStatus::class,
            'operational_status' => DeviceOperationalStatus::class,
            'last_seen_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'heartbeat_interval_seconds' => 'integer',
            'uptime_seconds' => 'integer',
            'metadata_json' => 'array',
            'config_json' => 'array',
            'config_version' => 'integer',
        ];
    }

    /**
     * Compute authoritative connection status from server timestamps vs configured timeout.
     */
    public function computedConnectionStatus(?CarbonInterface $asOf = null): DeviceConnectionStatus
    {
        $opStatus = $this->operational_status;
        if ($opStatus instanceof DeviceOperationalStatus && $opStatus->isBlockedFromAuth()) {
            return DeviceConnectionStatus::Offline;
        }

        $reference = $this->last_heartbeat_at ?? $this->last_seen_at;
        if (! $reference) {
            return DeviceConnectionStatus::Unknown;
        }

        $timeout = max(10, (int) config('iot.heartbeat_timeout_seconds', 120));
        $now = $asOf ?? now();
        $elapsed = (int) $reference->diffInSeconds($now, false);

        if ($elapsed > $timeout) {
            return DeviceConnectionStatus::Offline;
        }

        if ($this->connection_status === DeviceConnectionStatus::Degraded) {
            return DeviceConnectionStatus::Degraded;
        }

        return DeviceConnectionStatus::Online;
    }

    public function isOnline(): bool
    {
        return $this->computedConnectionStatus() === DeviceConnectionStatus::Online;
    }

    public function isOperational(): bool
    {
        return $this->operational_status === DeviceOperationalStatus::Active;
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function gate(): BelongsTo
    {
        return $this->belongsTo(ParkingGate::class, 'gate_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function parentDevice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_device_id');
    }

    public function childDevices(): HasMany
    {
        return $this->hasMany(self::class, 'parent_device_id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(DeviceCredential::class, 'iot_device_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeviceLog::class, 'iot_device_id');
    }

    public function telemetry(): HasMany
    {
        return $this->hasMany(DeviceTelemetry::class, 'iot_device_id');
    }

    public function gateCommands(): HasMany
    {
        return $this->hasMany(GateCommand::class, 'iot_device_id');
    }

    public function gateEvents(): HasMany
    {
        return $this->hasMany(GateEvent::class, 'iot_device_id');
    }
}
