<?php

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Enums\NotificationPriority;
use App\Enums\SystemEventStatus;
use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SystemEvent extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'event_uuid',
        'event_type',
        'source',
        'category',
        'priority',
        'vendor_id',
        'location_id',
        'iot_device_id',
        'related_type',
        'related_id',
        'dedupe_key',
        'payload_json',
        'processing_status',
        'attempts',
        'last_error',
        'occurred_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => NotificationCategory::class,
            'priority' => NotificationPriority::class,
            'processing_status' => SystemEventStatus::class,
            'payload_json' => 'array',
            'attempts' => 'integer',
            'occurred_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
