<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DeviceCredential extends Model
{
    use BelongsToVendor;

    protected $fillable = [
        'vendor_id',
        'iot_device_id',
        'auth_type',
        'identifier',
        'secret_hash',
        'secret_prefix',
        'scopes_json',
        'is_active',
        'rotated_at',
        'expires_at',
        'last_used_at',
        'revoked_at',
    ];

    protected $hidden = [
        'secret_hash',
    ];

    protected function casts(): array
    {
        return [
            'scopes_json' => 'array',
            'is_active' => 'boolean',
            'rotated_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Issue a new hashed credential for an IoT device; returns plaintext once without persisting it.
     *
     * @return array{credential: self, plaintext: string}
     */
    public static function issueForDevice(
        IoTDevice $device,
        string $authType = 'hmac_secret',
        array $scopes = ['iot:telemetry', 'iot:events'],
        ?\DateTimeInterface $expiresAt = null
    ): array {
        $plaintext = 'npd_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $plaintext);
        $prefix = substr($plaintext, 0, 12);

        $credential = static::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'iot_device_id' => $device->id,
            'auth_type' => $authType,
            'identifier' => $device->device_code . '-' . Str::lower(Str::random(6)),
            'secret_hash' => $hash,
            'secret_prefix' => $prefix,
            'scopes_json' => $scopes,
            'is_active' => true,
            'expires_at' => $expiresAt,
        ]);

        return [
            'credential' => $credential,
            'plaintext' => $plaintext,
        ];
    }

    public function verifySecret(string $plaintextSecret): bool
    {
        if (! $this->is_active || $this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return hash_equals($this->secret_hash, hash('sha256', $plaintextSecret));
    }

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IoTDevice::class, 'iot_device_id');
    }
}
