<?php

namespace App\Services\Auth;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\IoTDevice;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class DeviceAuthService
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    /**
     * @param  list<string>  $scopes
     * @return array{credential: DeviceCredential, plaintext: string}
     */
    public function registerCredential(
        IoTDevice $device,
        string $authType = 'hmac_secret',
        array $scopes = ['iot:heartbeat', 'iot:telemetry', 'iot:events', 'iot:logs', 'iot:commands'],
        ?\DateTimeInterface $expiresAt = null,
        ?User $actor = null
    ): array {
        $issued = DeviceCredential::issueForDevice($device, $authType, $scopes, $expiresAt);

        $this->auditLogger->record(
            action: 'device.credential_created',
            auditable: $device,
            newValues: [
                'device_code' => $device->device_code,
                'credential_id' => $issued['credential']->id,
                'identifier' => $issued['credential']->identifier,
                'scopes' => $scopes,
            ],
            actor: $actor,
            vendorId: $device->vendor_id
        );

        return $issued;
    }

    /**
     * Rotate active credentials for a device and return the new one-time plaintext secret.
     *
     * @return array{credential: DeviceCredential, plaintext: string}
     */
    public function rotateCredential(IoTDevice $device, ?User $actor = null): array
    {
        return DB::transaction(function () use ($device, $actor): array {
            DeviceCredential::withoutVendorScope()
                ->where('iot_device_id', $device->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'rotated_at' => now(),
                    'revoked_at' => now(),
                ]);

            $issued = DeviceCredential::issueForDevice($device);

            $this->auditLogger->record(
                action: 'device.credential_rotated',
                auditable: $device,
                newValues: [
                    'device_code' => $device->device_code,
                    'credential_id' => $issued['credential']->id,
                    'identifier' => $issued['credential']->identifier,
                ],
                actor: $actor,
                vendorId: $device->vendor_id
            );

            return $issued;
        });
    }

    public function revokeCredential(DeviceCredential $credential, ?User $actor = null): void
    {
        $credential->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
        ])->save();

        $this->auditLogger->record(
            action: 'device.credential_revoked',
            auditable: $credential->iotDevice,
            oldValues: ['credential_id' => $credential->id, 'identifier' => $credential->identifier],
            newValues: ['is_active' => false],
            actor: $actor,
            vendorId: $credential->vendor_id
        );
    }

    /**
     * Authenticate an IoT device credential and validate vendor/location/operational status.
     *
     * @return array{device: IoTDevice, credential: DeviceCredential}|null
     */
    public function authenticate(
        string $identifier,
        string $plaintextSecret,
        ?int $expectedVendorId = null,
        ?int $expectedLocationId = null
    ): ?array {
        $credential = DeviceCredential::withoutVendorScope()
            ->where('identifier', $identifier)
            ->first();

        if (! $credential) {
            $this->recordAuthFailure($identifier, null, 'Unknown device credential identifier');

            return null;
        }

        $device = IoTDevice::withoutVendorScope()->find($credential->iot_device_id);

        if (! $credential->verifySecret($plaintextSecret)) {
            $reason = $credential->revoked_at !== null || ! $credential->is_active
                ? 'Revoked or inactive credential'
                : ($credential->expires_at !== null && $credential->expires_at->isPast() ? 'Expired credential' : 'Invalid secret token');

            $this->recordAuthFailure($identifier, $device, $reason);

            return null;
        }

        if (! $device) {
            $this->recordAuthFailure($identifier, null, 'Device record missing or archived');

            return null;
        }

        if ($device->operational_status instanceof DeviceOperationalStatus && $device->operational_status->isBlockedFromAuth()) {
            $this->recordAuthFailure(
                $identifier,
                $device,
                "Device operational status [{$device->operational_status->value}] is not permitted to authenticate"
            );

            return null;
        }

        if ($expectedVendorId !== null && (int) $device->vendor_id !== $expectedVendorId) {
            $this->recordAuthFailure($identifier, $device, 'Vendor scope mismatch');

            return null;
        }

        if ($expectedLocationId !== null && (int) $device->location_id !== $expectedLocationId) {
            $this->recordAuthFailure($identifier, $device, 'Location scope mismatch');

            return null;
        }

        $now = now();
        $credential->forceFill(['last_used_at' => $now])->save();
        $device->forceFill([
            'last_seen_at' => $now,
            'connection_status' => DeviceConnectionStatus::Online,
        ])->save();

        DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'log_level' => 'info',
            'event_type' => 'device_authenticated',
            'message' => "Device [{$device->device_code}] authenticated via credential [{$credential->identifier}].",
            'logged_at' => $now,
        ]);

        return [
            'device' => $device->fresh(),
            'credential' => $credential->fresh(),
        ];
    }

    private function recordAuthFailure(string $identifier, ?IoTDevice $device, string $reason): void
    {
        $now = now();

        if ($device) {
            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $device->gate_id,
                'log_level' => 'warning',
                'event_type' => 'auth_failed',
                'message' => "Authentication failed for credential [{$identifier}]: {$reason}.",
                'context_json' => [
                    'identifier' => $identifier,
                    'ip_address' => request()?->ip(),
                    'reason' => $reason,
                ],
                'logged_at' => $now,
            ]);
        }

        $this->auditLogger->record(
            action: 'device.auth_failed',
            auditable: $device,
            newValues: [
                'identifier' => $identifier,
                'device_code' => $device?->device_code,
                'reason' => $reason,
            ],
            vendorId: $device?->vendor_id
        );
    }
}
