<?php

namespace App\Models;

use App\Enums\GateCommandStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GateCommand extends Model
{
    use BelongsToVendor;

    protected static function booted(): void
    {
        static::creating(function (self $command): void {
            if (empty($command->command_uuid)) {
                $command->command_uuid = (string) Str::uuid();
            }
        });
    }

    protected $fillable = [
        'command_uuid',
        'vendor_id',
        'location_id',
        'gate_id',
        'iot_device_id',
        'parking_session_id',
        'issued_by_user_id',
        'idempotency_key',
        'command_type',
        'source',
        'reason',
        'payload_json',
        'status',
        'ack_payload_json',
        'result_payload_json',
        'error_message',
        'issued_at',
        'delivered_at',
        'acknowledged_at',
        'executed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'status' => GateCommandStatus::class,
            'ack_payload_json' => 'array',
            'result_payload_json' => 'array',
            'issued_at' => 'datetime',
            'delivered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'executed_at' => 'datetime',
            'expires_at' => 'datetime',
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

    public function issuedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class, 'parking_session_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
