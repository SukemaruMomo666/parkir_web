<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeviceType extends Model
{
    protected $fillable = [
        'code',
        'name',
        'category',
        'capabilities_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capabilities_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function iotDevices(): HasMany
    {
        return $this->hasMany(IoTDevice::class, 'device_type_id');
    }
}
