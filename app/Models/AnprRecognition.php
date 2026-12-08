<?php

namespace App\Models;

use App\Enums\AnprProcessingStatus;
use App\Enums\AnprReviewStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AnprRecognition extends Model
{
    use BelongsToVendor;

    protected static function booted(): void
    {
        static::creating(function (self $rec): void {
            if (empty($rec->recognition_uuid)) {
                $rec->recognition_uuid = (string) Str::uuid();
            }
        });
    }

    protected $fillable = [
        'recognition_uuid',
        'vendor_id',
        'location_id',
        'gate_id',
        'iot_device_id',
        'anpr_capture_id',
        'gate_event_id',
        'parking_session_id',
        'vehicle_id',
        'raw_plate',
        'normalized_plate',
        'plate_key',
        'pattern_valid',
        'confidence_score',
        'confidence_tier',
        'processing_status',
        'processing_time_ms',
        'provider_name',
        'is_simulated',
        'review_status',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
        'error_message',
        'raw_result_json',
    ];

    protected function casts(): array
    {
        return [
            'pattern_valid' => 'boolean',
            'confidence_score' => 'decimal:2',
            'processing_status' => AnprProcessingStatus::class,
            'processing_time_ms' => 'integer',
            'is_simulated' => 'boolean',
            'review_status' => AnprReviewStatus::class,
            'reviewed_at' => 'datetime',
            'raw_result_json' => 'array',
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

    public function capture(): BelongsTo
    {
        return $this->belongsTo(AnprCapture::class, 'anpr_capture_id');
    }

    public function gateEvent(): BelongsTo
    {
        return $this->belongsTo(GateEvent::class, 'gate_event_id');
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class, 'parking_session_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
