<?php

namespace App\Services\IoT;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\DeviceType;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\DeviceAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IoTDeviceManagementService
{
    public function __construct(
        protected DeviceAuthService $deviceAuthService,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Register a new IoT device, link location/gate cleanly, and issue its one-time hashed credential.
     *
     * @return array{device: IoTDevice, credential: array{id: int, identifier: string, secret_plaintext: string, secret_prefix: ?string, scopes: array}}
     */
    public function registerDevice(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('create', IoTDevice::class);

        $location = Location::withoutVendorScope()->find($data['location_id'] ?? 0);
        if (! $location) {
            throw ValidationException::withMessages(['location_id' => ['Parking location not found.']]);
        }

        if (! $actor->isSuperAdmin() && ! $actor->belongsToVendor((int) $location->vendor_id)) {
            throw new AuthorizationException('Forbidden: You are not authorized to register devices for this vendor location.');
        }

        $gateId = isset($data['gate_id']) && $data['gate_id'] !== '' ? (int) $data['gate_id'] : null;
        if ($gateId !== null) {
            $gate = ParkingGate::withoutVendorScope()->find($gateId);
            if (! $gate || (int) $gate->vendor_id !== (int) $location->vendor_id) {
                throw new AuthorizationException('Forbidden: Selected gate does not belong to the authorized vendor.');
            }
            if ((int) $gate->location_id !== (int) $location->id) {
                throw ValidationException::withMessages(['gate_id' => ['Selected gate does not belong to the selected location.']]);
            }
        }

        $deviceCode = strtoupper(trim((string) ($data['device_code'] ?? '')));
        if ($deviceCode === '') {
            $deviceCode = 'DEV-' . strtoupper(Str::random(8));
        }

        if (IoTDevice::withoutVendorScope()->withTrashed()->where('device_code', $deviceCode)->exists()) {
            throw ValidationException::withMessages(['device_code' => ["Device ID '{$deviceCode}' is already registered."]]);
        }

        $serial = trim((string) ($data['serial_number'] ?? ''));
        if ($serial === '') {
            $serial = 'SN-' . $deviceCode . '-' . strtoupper(Str::random(4));
        }

        if (IoTDevice::withoutVendorScope()->withTrashed()->where('serial_number', $serial)->exists()) {
            throw ValidationException::withMessages(['serial_number' => ["Serial number '{$serial}' is already registered."]]);
        }

        $deviceTypeCode = strtolower(trim((string) ($data['device_type'] ?? 'esp32_controller')));
        $typeModel = DeviceType::where('code', $deviceTypeCode)->first();

        $opStatus = DeviceOperationalStatus::tryFrom(strtolower((string) ($data['operational_status'] ?? 'active')))
            ?? DeviceOperationalStatus::Active;

        $metadata = is_array($data['metadata_json'] ?? null) ? $data['metadata_json'] : [];
        foreach (['manufacturer', 'model', 'protocol', 'area_id', 'associated_entity'] as $metaKey) {
            if (array_key_exists($metaKey, $data) && $data[$metaKey] !== null && $data[$metaKey] !== '') {
                $metadata[$metaKey] = $data[$metaKey];
            }
        }

        return DB::transaction(function () use (
            $actor,
            $location,
            $gateId,
            $typeModel,
            $deviceCode,
            $serial,
            $deviceTypeCode,
            $opStatus,
            $metadata,
            $data
        ): array {
            $device = IoTDevice::withoutVendorScope()->create([
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'gate_id' => $gateId,
                'device_type_id' => $typeModel?->id,
                'device_code' => $deviceCode,
                'device_name' => trim((string) ($data['device_name'] ?? $deviceCode)),
                'description' => $data['description'] ?? null,
                'device_type' => $deviceTypeCode,
                'serial_number' => $serial,
                'connection_status' => DeviceConnectionStatus::Unknown,
                'operational_status' => $opStatus,
                'firmware_version' => $data['firmware_version'] ?? 'v1.0.0',
                'heartbeat_interval_seconds' => (int) ($data['heartbeat_interval_seconds'] ?? config('iot.default_heartbeat_interval_seconds', 30)),
                'local_ip' => $data['local_ip'] ?? null,
                'mac_address' => $data['mac_address'] ?? null,
                'metadata_json' => $metadata,
                'config_json' => is_array($data['config_json'] ?? null) ? $data['config_json'] : [],
                'config_version' => 1,
            ]);

            $issued = $this->deviceAuthService->registerCredential($device, actor: $actor);

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $device->gate_id,
                'log_level' => 'info',
                'event_type' => 'device_registered',
                'message' => "IoT device [{$device->device_code}] registered ({$device->device_type}).",
                'context_json' => [
                    'location_id' => $device->location_id,
                    'gate_id' => $device->gate_id,
                    'operational_status' => $opStatus->value,
                ],
                'logged_at' => now(),
            ]);

            $this->auditLogger->record(
                action: 'iot_device.registered',
                auditable: $device,
                newValues: [
                    'device_code' => $device->device_code,
                    'device_name' => $device->device_name,
                    'device_type' => $device->device_type,
                    'location_id' => $device->location_id,
                    'gate_id' => $device->gate_id,
                ],
                actor: $actor,
                vendorId: $device->vendor_id
            );

            return [
                'device' => $device->fresh(['location', 'gate', 'type']),
                'credential' => [
                    'id' => $issued['credential']->id,
                    'identifier' => $issued['credential']->identifier,
                    'secret_plaintext' => $issued['plaintext'],
                    'secret_prefix' => $issued['credential']->secret_prefix,
                    'scopes' => $issued['credential']->scopes_json ?? [],
                ],
            ];
        });
    }

    public function updateDevice(User $actor, IoTDevice $device, array $data): IoTDevice
    {
        Gate::forUser($actor)->authorize('update', $device);

        $targetLocationId = isset($data['location_id']) ? (int) $data['location_id'] : (int) $device->location_id;
        $location = Location::withoutVendorScope()->find($targetLocationId);
        if (! $location || (int) $location->vendor_id !== (int) $device->vendor_id) {
            throw ValidationException::withMessages(['location_id' => ['Location does not belong to the device vendor.']]);
        }

        $targetGateId = array_key_exists('gate_id', $data)
            ? ($data['gate_id'] ? (int) $data['gate_id'] : null)
            : $device->gate_id;

        if ($targetGateId !== null) {
            $gate = ParkingGate::withoutVendorScope()->find($targetGateId);
            if (! $gate || (int) $gate->vendor_id !== (int) $device->vendor_id || (int) $gate->location_id !== $targetLocationId) {
                throw ValidationException::withMessages(['gate_id' => ['Gate does not belong to the selected location.']]);
            }
        }

        return DB::transaction(function () use ($actor, $device, $targetLocationId, $targetGateId, $data): IoTDevice {
            $locked = IoTDevice::withoutVendorScope()->whereKey($device->id)->lockForUpdate()->firstOrFail();

            $configChanged = false;
            $nextConfig = $locked->config_json ?? [];
            if (array_key_exists('config_json', $data) && is_array($data['config_json'])) {
                $nextConfig = $data['config_json'];
                $configChanged = true;
            }
            $nextInterval = array_key_exists('heartbeat_interval_seconds', $data)
                ? (int) $data['heartbeat_interval_seconds']
                : (int) ($locked->heartbeat_interval_seconds ?? 30);
            if ($nextInterval !== (int) $locked->heartbeat_interval_seconds) {
                $configChanged = true;
            }

            $metadata = $locked->metadata_json ?? [];
            foreach (['manufacturer', 'model', 'protocol', 'area_id', 'associated_entity'] as $metaKey) {
                if (array_key_exists($metaKey, $data)) {
                    $metadata[$metaKey] = $data[$metaKey];
                }
            }

            $nextType = isset($data['device_type'])
                ? strtolower(trim((string) $data['device_type']))
                : $locked->device_type;
            $typeModel = DeviceType::where('code', $nextType)->first();

            $opStatus = $locked->operational_status;
            if (isset($data['operational_status'])) {
                $parsed = DeviceOperationalStatus::tryFrom(strtolower((string) $data['operational_status']));
                if ($parsed) {
                    $opStatus = $parsed;
                }
            }

            $locked->update([
                'location_id' => $targetLocationId,
                'gate_id' => $targetGateId,
                'device_name' => $data['device_name'] ?? $locked->device_name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $locked->description,
                'device_type' => $nextType,
                'device_type_id' => $typeModel?->id ?? $locked->device_type_id,
                'operational_status' => $opStatus,
                'firmware_version' => $data['firmware_version'] ?? $locked->firmware_version,
                'local_ip' => array_key_exists('local_ip', $data) ? $data['local_ip'] : $locked->local_ip,
                'mac_address' => array_key_exists('mac_address', $data) ? $data['mac_address'] : $locked->mac_address,
                'heartbeat_interval_seconds' => $nextInterval,
                'config_json' => $nextConfig,
                'config_version' => $configChanged ? ((int) $locked->config_version + 1) : (int) $locked->config_version,
                'metadata_json' => $metadata,
            ]);

            if ($configChanged) {
                DeviceLog::withoutVendorScope()->create([
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'iot_device_id' => $locked->id,
                    'gate_id' => $locked->gate_id,
                    'log_level' => 'info',
                    'event_type' => 'config_updated',
                    'message' => "Configuration updated to version v{$locked->config_version} for device [{$locked->device_code}].",
                    'context_json' => ['config_version' => $locked->config_version],
                    'logged_at' => now(),
                ]);
            }

            $this->auditLogger->record(
                action: 'iot_device.updated',
                auditable: $locked,
                newValues: ['device_name' => $locked->device_name, 'operational_status' => $opStatus->value, 'config_version' => $locked->config_version],
                actor: $actor,
                vendorId: $locked->vendor_id
            );

            return $locked->fresh(['location', 'gate', 'type']);
        });
    }

    public function updateOperationalStatus(
        User $actor,
        IoTDevice $device,
        DeviceOperationalStatus $status,
        ?string $note = null,
    ): IoTDevice {
        Gate::forUser($actor)->authorize('update', $device);

        $old = $device->operational_status?->value ?? (string) $device->operational_status;

        $update = ['operational_status' => $status];
        if ($status === DeviceOperationalStatus::Active) {
            $update['last_error_message'] = null;
        } elseif ($note !== null && $note !== '') {
            $update['last_error_message'] = $note;
        }

        $device->update($update);

        DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'log_level' => in_array($status, [DeviceOperationalStatus::Fault, DeviceOperationalStatus::Disabled], true) ? 'warning' : 'info',
            'event_type' => 'operational_status_changed',
            'message' => "Operational status changed from [{$old}] to [{$status->value}]." . ($note ? " Note: {$note}" : ''),
            'logged_at' => now(),
        ]);

        $this->auditLogger->record(
            action: 'iot_device.status_updated',
            auditable: $device,
            oldValues: ['operational_status' => $old],
            newValues: ['operational_status' => $status->value, 'note' => $note],
            actor: $actor,
            vendorId: $device->vendor_id
        );

        return $device->fresh(['location', 'gate', 'type']);
    }

    public function deleteDevice(User $actor, IoTDevice $device): void
    {
        Gate::forUser($actor)->authorize('delete', $device);

        DB::transaction(function () use ($actor, $device): void {
            DeviceCredential::withoutVendorScope()
                ->where('iot_device_id', $device->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                ]);

            $device->update([
                'operational_status' => DeviceOperationalStatus::Decommissioned,
                'connection_status' => DeviceConnectionStatus::Offline,
            ]);

            $this->auditLogger->record(
                action: 'iot_device.deleted',
                auditable: $device,
                newValues: ['device_code' => $device->device_code, 'operational_status' => 'decommissioned'],
                actor: $actor,
                vendorId: $device->vendor_id
            );

            $device->delete();
        });
    }

    /**
     * Synchronize devices whose heartbeat exceeded configured timeout from online/degraded -> offline.
     */
    public function syncStaleDevices(?int $vendorId = null): int
    {
        $timeout = max(10, (int) config('iot.heartbeat_timeout_seconds', 120));
        $cutoff = now()->subSeconds($timeout);

        $query = IoTDevice::withoutVendorScope()
            ->whereIn('connection_status', [DeviceConnectionStatus::Online->value, DeviceConnectionStatus::Degraded->value])
            ->where(function ($q) use ($cutoff) {
                $q->where(function ($q2) use ($cutoff) {
                    $q2->whereNotNull('last_heartbeat_at')->where('last_heartbeat_at', '<', $cutoff);
                })->orWhere(function ($q2) use ($cutoff) {
                    $q2->whereNull('last_heartbeat_at')->whereNotNull('last_seen_at')->where('last_seen_at', '<', $cutoff);
                });
            });

        if ($vendorId !== null) {
            $query->where('vendor_id', $vendorId);
        }

        $staleDevices = $query->get();
        $count = 0;

        foreach ($staleDevices as $device) {
            $device->update(['connection_status' => DeviceConnectionStatus::Offline]);

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $device->gate_id,
                'log_level' => 'warning',
                'event_type' => 'device_disconnected',
                'message' => "Device [{$device->device_code}] marked offline due to heartbeat timeout (>{$timeout}s).",
                'context_json' => [
                    'last_heartbeat_at' => ($device->last_heartbeat_at ?? $device->last_seen_at)?->toIso8601String(),
                    'timeout_seconds' => $timeout,
                ],
                'logged_at' => now(),
            ]);

            $count++;
        }

        return $count;
    }
}
