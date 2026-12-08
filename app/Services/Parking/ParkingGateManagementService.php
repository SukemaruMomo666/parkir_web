<?php

namespace App\Services\Parking;

use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParkingGateManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ParkingDomainHelper::scopeQueryForActor(ParkingGate::query(), $actor)
            ->with(['location', 'parkingArea', 'associatedDevice', 'iotDevices']);

        if (! empty($filters['location_id']) && $filters['location_id'] !== 'all') {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('lane_name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        $gateType = $filters['gate_type'] ?? $filters['direction'] ?? 'all';
        if (! empty($gateType) && $gateType !== 'all') {
            $query->where('direction', strtolower((string) $gateType));
        }

        $connStatus = $filters['connection_status'] ?? $filters['connectivity'] ?? 'all';
        if (! empty($connStatus) && $connStatus !== 'all') {
            $query->where('connection_status', ParkingDomainHelper::normalizeConnectionStatus((string) $connStatus));
        }

        if (! empty($filters['operational_status']) && $filters['operational_status'] !== 'all') {
            $query->where('operational_status', ParkingDomainHelper::normalizeGateOperationalStatus((string) $filters['operational_status']));
        }

        if (! empty($filters['barrier_type']) && $filters['barrier_type'] !== 'all') {
            $query->where('barrier_type', 'like', '%' . trim((string) $filters['barrier_type']) . '%');
        }

        $sort = $filters['sort'] ?? 'code_asc';
        match ($sort) {
            'code_desc' => $query->orderByDesc('code'),
            'name_asc' => $query->orderBy('name'),
            'connectivity_asc' => $query->orderBy('connection_status')->orderBy('code'),
            'status_asc' => $query->orderBy('operational_status')->orderBy('code'),
            default => $query->orderBy('code'),
        };

        return $query->paginate($perPage);
    }

    /**
     * Register a gate configuration record in the database.
     * IMPORTANT: Does NOT dispatch any physical gate/servo actuation command.
     */
    public function create(User $actor, Location $location, array $data): ParkingGate
    {
        return DB::transaction(function () use ($actor, $location, $data) {
            $code = strtoupper(trim((string) ($data['gate_code'] ?? $data['code'] ?? '')));
            if ($code === '') {
                $code = 'GATE-' . strtoupper(Str::random(5));
            }

            if (
                ParkingGate::withoutVendorScope()
                    ->where('location_id', $location->id)
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'gate_code' => ["Gate code '{$code}' already exists in this location."],
                ]);
            }

            $areaId = $this->validateAreaOwnership($location, $data['parking_area_id'] ?? null);
            $deviceId = $this->validateDeviceOwnership($location->vendor_id, $data['associated_device_id'] ?? null);

            $gateType = strtolower(trim((string) ($data['gate_type'] ?? $data['direction'] ?? 'entry')));
            if (! in_array($gateType, ['entry', 'exit', 'bidirectional'], true)) {
                throw ValidationException::withMessages([
                    'gate_type' => ['Gate type must be entry, exit, or bidirectional.'],
                ]);
            }

            $gate = ParkingGate::withoutVendorScope()->create([
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'parking_area_id' => $areaId,
                'associated_device_id' => $deviceId,
                'code' => $code,
                'name' => trim((string) ($data['gate_name'] ?? $data['name'] ?? $code)),
                'lane_name' => $data['lane_name'] ?? 'Main Access Lane',
                'barrier_type' => $data['barrier_type'] ?? 'Servo SG90 Barrier',
                'direction' => $gateType,
                'description' => $data['description'] ?? null,
                'barrier_state' => 'closed',
                'operational_status' => ParkingDomainHelper::normalizeGateOperationalStatus((string) ($data['operational_status'] ?? 'operational')),
                'connection_status' => ParkingDomainHelper::normalizeConnectionStatus($data['connection_status'] ?? 'offline'),
                'last_activity_at' => $data['last_activity_at'] ?? null,
            ]);

            $this->auditLogger->record(
                'parking_gate.created',
                $gate,
                [],
                $gate->only(['location_id', 'code', 'name', 'direction', 'operational_status', 'connection_status']),
                $actor,
                $location->vendor_id
            );

            return $gate->load(['location', 'parkingArea', 'associatedDevice']);
        });
    }

    /**
     * Update gate configuration metadata ONLY.
     * IMPORTANT: Does NOT trigger physical barrier movement.
     */
    public function update(User $actor, ParkingGate $gate, array $data): ParkingGate
    {
        return DB::transaction(function () use ($actor, $gate, $data) {
            $oldValues = $gate->only(['code', 'name', 'direction', 'operational_status', 'connection_status', 'associated_device_id']);

            $newCode = isset($data['gate_code']) || isset($data['code'])
                ? strtoupper(trim((string) ($data['gate_code'] ?? $data['code'])))
                : $gate->code;

            if (
                $newCode !== $gate->code
                && ParkingGate::withoutVendorScope()
                    ->where('location_id', $gate->location_id)
                    ->where('code', $newCode)
                    ->where('id', '!=', $gate->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'gate_code' => ["Gate code '{$newCode}' already exists in this location."],
                ]);
            }

            $areaId = array_key_exists('parking_area_id', $data)
                ? $this->validateAreaOwnership($gate->location, $data['parking_area_id'])
                : $gate->parking_area_id;

            $deviceId = array_key_exists('associated_device_id', $data)
                ? $this->validateDeviceOwnership($gate->vendor_id, $data['associated_device_id'])
                : $gate->associated_device_id;

            $gateType = isset($data['gate_type']) || isset($data['direction'])
                ? strtolower(trim((string) ($data['gate_type'] ?? $data['direction'])))
                : $gate->direction;

            $gate->fill([
                'parking_area_id' => $areaId,
                'associated_device_id' => $deviceId,
                'code' => $newCode,
                'name' => trim((string) ($data['gate_name'] ?? $data['name'] ?? $gate->name)),
                'lane_name' => $data['lane_name'] ?? $gate->lane_name,
                'barrier_type' => $data['barrier_type'] ?? $gate->barrier_type,
                'direction' => $gateType,
                'description' => array_key_exists('description', $data) ? $data['description'] : $gate->description,
                'operational_status' => isset($data['operational_status'])
                    ? ParkingDomainHelper::normalizeGateOperationalStatus((string) $data['operational_status'])
                    : $gate->operational_status,
                'connection_status' => isset($data['connection_status'])
                    ? ParkingDomainHelper::normalizeConnectionStatus((string) $data['connection_status'])
                    : $gate->connection_status,
            ]);

            $gate->save();

            $this->auditLogger->record(
                'parking_gate.updated',
                $gate,
                $oldValues,
                $gate->only(['code', 'name', 'direction', 'operational_status', 'connection_status', 'associated_device_id']),
                $actor,
                $gate->vendor_id
            );

            return $gate->load(['location', 'parkingArea', 'associatedDevice']);
        });
    }

    public function updateOperationalStatus(User $actor, ParkingGate $gate, string $operationalStatus): ParkingGate
    {
        $old = $gate->operational_status;
        $normalized = ParkingDomainHelper::normalizeGateOperationalStatus($operationalStatus);

        $gate->update(['operational_status' => $normalized]);

        $this->auditLogger->record(
            'parking_gate.status_updated',
            $gate,
            ['operational_status' => $old],
            ['operational_status' => $normalized],
            $actor,
            $gate->vendor_id
        );

        return $gate->fresh(['location', 'parkingArea', 'associatedDevice']);
    }

    public function delete(User $actor, ParkingGate $gate): void
    {
        DB::transaction(function () use ($actor, $gate) {
            $oldValues = $gate->only(['code', 'name', 'location_id']);
            $gate->delete();

            $this->auditLogger->record(
                'parking_gate.deleted',
                $gate,
                $oldValues,
                [],
                $actor,
                $gate->vendor_id
            );
        });
    }

    protected function validateAreaOwnership(?Location $location, mixed $areaId): ?int
    {
        if ($areaId === null || $areaId === '' || $areaId === 'all') {
            return null;
        }

        if (! $location) {
            return null;
        }

        $area = ParkingArea::withoutVendorScope()->find((int) $areaId);
        if (! $area || (int) $area->location_id !== (int) $location->id) {
            throw ValidationException::withMessages([
                'parking_area_id' => ['Selected parking area does not belong to this location.'],
            ]);
        }

        return $area->id;
    }

    protected function validateDeviceOwnership(int $vendorId, mixed $deviceId): ?int
    {
        if ($deviceId === null || $deviceId === '') {
            return null;
        }

        $device = IoTDevice::withoutVendorScope()->find((int) $deviceId);
        if (! $device || (int) $device->vendor_id !== $vendorId) {
            throw ValidationException::withMessages([
                'associated_device_id' => ['Selected IoT device does not belong to this vendor.'],
            ]);
        }

        return $device->id;
    }
}
