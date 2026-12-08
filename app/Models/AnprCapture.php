<?php

namespace App\Models;

use App\Enums\AnprProcessingStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class AnprCapture extends Model
{
    use BelongsToVendor;

    protected static function booted(): void
    {
        static::creating(function (self $capture): void {
            if (empty($capture->capture_uuid)) {
                $capture->capture_uuid = (string) Str::uuid();
            }
        });
    }

    protected $fillable = [
        'capture_uuid',
        'vendor_id',
        'location_id',
        'gate_id',
        'iot_device_id',
        'idempotency_key',
        'image_disk',
        'image_path',
        'image_mime',
        'image_size_bytes',
        'image_sha256',
        'captured_at',
        'received_at',
        'processing_status',
        'expires_at',
        'deleted_file_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'image_size_bytes' => 'integer',
            'captured_at' => 'datetime',
            'received_at' => 'datetime',
            'expires_at' => 'datetime',
            'deleted_file_at' => 'datetime',
            'processing_status' => AnprProcessingStatus::class,
            'metadata_json' => 'array',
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

    public function recognition(): HasOne
    {
        return $this->hasOne(AnprRecognition::class, 'anpr_capture_id');
    }
}
