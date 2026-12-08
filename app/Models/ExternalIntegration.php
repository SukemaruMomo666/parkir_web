<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExternalIntegration extends Model
{
    use BelongsToVendor, SoftDeletes;

    protected $fillable = [
        'vendor_id',
        'location_id',
        'integration_code',
        'name',
        'provider_type',
        'adapter_type',
        'endpoint_url',
        'credential_hash',
        'config_json',
        'status',
        'last_synced_at',
    ];

    protected $hidden = [
        'credential_hash',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class);
    }
}
