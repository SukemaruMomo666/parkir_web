<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationLog extends Model
{
    use BelongsToVendor;

    public const UPDATED_AT = null;

    protected $fillable = [
        'vendor_id',
        'external_integration_id',
        'direction',
        'event_type',
        'http_status',
        'request_payload',
        'response_payload',
        'status',
        'error_message',
        'duration_ms',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'duration_ms' => 'integer',
            'logged_at' => 'datetime',
        ];
    }

    public function externalIntegration(): BelongsTo
    {
        return $this->belongsTo(ExternalIntegration::class);
    }
}
