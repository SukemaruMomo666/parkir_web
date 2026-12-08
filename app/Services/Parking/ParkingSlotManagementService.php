<?php

namespace App\Services\Parking;

use App\Models\IoTDevice;
use App\Models\ParkingArea;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParkingSlotManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ParkingDomainHelper::scopeQueryForActor(ParkingSlot::query(), $actor)
            ->with(['location', 'parkingArea', 'sensor', 'activeSessions']);

        if (! empty($filters['location_id']) && $filters['location_id'] !== 'all') {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['parking_area_id']) && $filters['parking_area_id'] !== 'all') {
            $query->where('parking_area_id', (int) $filters['parking_area_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('slot_code', 'like', "%{$q}%")
                    ->orWhere('slot_number', 'like', "%{$q}%")
                    ->orWhere('maintenance_note', 'like', "%{$q}%")
                    ->orWhereHas('sensor', fn ($sq) => $sq->where('device_code', 'like', "%{$q}%"));
            });
        }

        if (! empty($filters['vehicle_category']) && $filters['vehicle_category'] !== 'all') {
            $query->where('vehicle_type', ParkingDomainHelper::normalizeVehicleCategory((string) $filters['vehicle_category']));
        }

        if (! empty($filters['slot_status']) && $filters['slot_status'] !== 'all') {
            $query->where('occupancy_status', ParkingDomainHelper::normalizeSlotStatus((string) $filters['slot_status']));
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== 'all') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $sort = $filters['sort'] ?? 'code_asc';
        match ($sort) {
            'code_desc' => $query->orderByDesc('slot_code'),
            'category_asc' => $query->orderBy('vehicle_type')->orderBy('slot_code'),
            'status_asc', 'occupancy_asc' => $query->orderBy('occupancy_status')->orderBy('slot_code'),
            'updated_desc' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('slot_code'),
        };

        return $query->paginate($perPage);
    }

    public function create(User $actor, ParkingArea $area, array $data): ParkingSlot
    {
        return DB::transaction(function () use ($actor, $area, $data) {
            $lockedArea = ParkingArea::withoutVendorScope()->whereKey($area->id)->lockForUpdate()->firstOrFail();

            $slotCode = strtoupper(trim((string) ($data['slot_code'] ?? $data['code'] ?? '')));
            if ($slotCode === '') {
                throw ValidationException::withMessages([
                    'slot_code' => ['Slot code is required.'],
                ]);
            }

            if (
                ParkingSlot::withoutVendorScope()
                    ->where('parking_area_id', $lockedArea->id)
                    ->where('slot_code', $slotCode)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'slot_code' => ["Slot code '{$slotCode}' already exists in parking area '{$lockedArea->name}'."],
                ]);
            }

            $existingCount = ParkingSlot::withoutVendorScope()
                ->where('parking_area_id', $lockedArea->id)
                ->count();

            if ($lockedArea->capacity > 0 && $existingCount >= $lockedArea->capacity) {
                throw ValidationException::withMessages([
                    'parking_area_id' => ["Cannot add slot: parking area '{$lockedArea->name}' has reached its capacity limit ({$lockedArea->capacity})."],
                ]);
            }

            $sensorId = $this->validateSensorOwnership(
                $lockedArea->vendor_id,
                isset($data['iot_device_id']) && $data['iot_device_id'] !== '' ? (int) $data['iot_device_id'] : null
            );

            $status = ParkingDomainHelper::normalizeSlotStatus((string) ($data['slot_status'] ?? $data['occupancy_status'] ?? 'available'));
            $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ($status !== 'disabled');

            if (! $isActive && ! in_array($status, ['maintenance', 'disabled'], true)) {
                $status = 'disabled';
            }

            $slot = ParkingSlot::withoutVendorScope()->create([
                'vendor_id' => $lockedArea->vendor_id,
                'location_id' => $lockedArea->location_id,
                'parking_area_id' => $lockedArea->id,
                'iot_device_id' => $sensorId,
                'slot_code' => $slotCode,
                'slot_number' => trim((string) ($data['slot_number'] ?? $slotCode)),
                'vehicle_type' => ParkingDomainHelper::normalizeVehicleCategory($data['vehicle_category'] ?? $data['vehicle_type'] ?? $data['category'] ?? $lockedArea->vehicle_category ?? 'car'),
                'occupancy_status' => $status,
                'is_reservable' => (bool) ($data['is_reservable'] ?? ($status === 'available' && $isActive)),
                'is_active' => $isActive,
                'maintenance_note' => $data['maintenance_note'] ?? null,
                'coord_x' => $data['coord_x'] ?? null,
                'coord_y' => $data['coord_y'] ?? null,
                'last_status_changed_at' => now(),
            ]);

            $this->auditLogger->record(
                'parking_slot.created',
                $slot,
                [],
                $slot->only(['parking_area_id', 'slot_code', 'vehicle_type', 'occupancy_status', 'is_active']),
                $actor,
                $lockedArea->vendor_id
            );

            return $slot->load(['location', 'parkingArea', 'sensor']);
        });
    }

    public function update(User $actor, ParkingSlot $slot, array $data): ParkingSlot
    {
        return DB::transaction(function () use ($actor, $slot, $data) {
            $lockedSlot = ParkingSlot::withoutVendorScope()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
            $oldValues = $lockedSlot->only(['slot_code', 'slot_number', 'vehicle_type', 'occupancy_status', 'is_active', 'iot_device_id']);

            $newCode = isset($data['slot_code']) || isset($data['code'])
                ? strtoupper(trim((string) ($data['slot_code'] ?? $data['code'])))
                : $lockedSlot->slot_code;

            if (
                $newCode !== $lockedSlot->slot_code
                && ParkingSlot::withoutVendorScope()
                    ->where('parking_area_id', $lockedSlot->parking_area_id)
                    ->where('slot_code', $newCode)
                    ->where('id', '!=', $lockedSlot->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'slot_code' => ["Slot code '{$newCode}' already exists in this parking area."],
                ]);
            }

            $sensorId = array_key_exists('iot_device_id', $data)
                ? $this->validateSensorOwnership($lockedSlot->vendor_id, $data['iot_device_id'] !== null && $data['iot_device_id'] !== '' ? (int) $data['iot_device_id'] : null)
                : $lockedSlot->iot_device_id;

            $requestedStatus = isset($data['slot_status']) || isset($data['occupancy_status'])
                ? ParkingDomainHelper::normalizeSlotStatus((string) ($data['slot_status'] ?? $data['occupancy_status']))
                : $lockedSlot->occupancy_status;

            $requestedActive = array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : $lockedSlot->is_active;

            if ($requestedStatus === 'disabled') {
                $requestedActive = false;
            }

            $this->assertValidStatusTransition(
                $lockedSlot,
                $requestedStatus,
                $requestedActive,
                isStatusTransitionCall: false
            );

            $statusChanged = $requestedStatus !== $lockedSlot->occupancy_status || $requestedActive !== $lockedSlot->is_active;

            $lockedSlot->fill([
                'slot_code' => $newCode,
                'slot_number' => array_key_exists('slot_number', $data) ? trim((string) $data['slot_number']) : $lockedSlot->slot_number,
                'vehicle_type' => isset($data['vehicle_category']) || isset($data['vehicle_type']) || isset($data['category'])
                    ? ParkingDomainHelper::normalizeVehicleCategory((string) ($data['vehicle_category'] ?? $data['vehicle_type'] ?? $data['category']))
                    : $lockedSlot->vehicle_type,
                'iot_device_id' => $sensorId,
                'occupancy_status' => $requestedStatus,
                'is_active' => $requestedActive,
                'is_reservable' => array_key_exists('is_reservable', $data) ? (bool) $data['is_reservable'] : $lockedSlot->is_reservable,
                'maintenance_note' => array_key_exists('maintenance_note', $data) ? $data['maintenance_note'] : $lockedSlot->maintenance_note,
                'coord_x' => array_key_exists('coord_x', $data) ? $data['coord_x'] : $lockedSlot->coord_x,
                'coord_y' => array_key_exists('coord_y', $data) ? $data['coord_y'] : $lockedSlot->coord_y,
                'last_status_changed_at' => $statusChanged ? now() : $lockedSlot->last_status_changed_at,
            ]);

            $lockedSlot->save();

            $this->auditLogger->record(
                'parking_slot.updated',
                $lockedSlot,
                $oldValues,
                $lockedSlot->only(['slot_code', 'slot_number', 'vehicle_type', 'occupancy_status', 'is_active', 'iot_device_id']),
                $actor,
                $lockedSlot->vendor_id
            );

            return $lockedSlot->load(['location', 'parkingArea', 'sensor', 'activeSessions']);
        });
    }

    /**
     * Atomically transition slot occupancy/operational status under row-level pessimistic locking.
     */
    public function transitionStatus(
        User $actor,
        ParkingSlot $slot,
        string $newStatus,
        ?bool $isActive = null,
        ?string $maintenanceNote = null
    ): ParkingSlot {
        return DB::transaction(function () use ($actor, $slot, $newStatus, $isActive, $maintenanceNote) {
            $lockedSlot = ParkingSlot::withoutVendorScope()->whereKey($slot->id)->lockForUpdate()->firstOrFail();

            $normalized = ParkingDomainHelper::normalizeSlotStatus($newStatus);
            $nextActive = $isActive ?? ($normalized === 'disabled' ? false : $lockedSlot->is_active);
            if ($normalized === 'available' && $isActive === null) {
                $nextActive = true;
            }

            $this->assertValidStatusTransition(
                $lockedSlot,
                $normalized,
                $nextActive,
                isStatusTransitionCall: true
            );

            $oldValues = [
                'occupancy_status' => $lockedSlot->occupancy_status,
                'is_active' => $lockedSlot->is_active,
            ];

            $lockedSlot->update([
                'occupancy_status' => $normalized,
                'is_active' => $nextActive,
                'maintenance_note' => $maintenanceNote !== null ? $maintenanceNote : $lockedSlot->maintenance_note,
                'last_status_changed_at' => now(),
            ]);

            $this->auditLogger->record(
                'parking_slot.status_updated',
                $lockedSlot,
                $oldValues,
                ['occupancy_status' => $normalized, 'is_active' => $nextActive],
                $actor,
                $lockedSlot->vendor_id
            );

            return $lockedSlot->load(['location', 'parkingArea', 'sensor', 'activeSessions']);
        });
    }

    public function delete(User $actor, ParkingSlot $slot): void
    {
        DB::transaction(function () use ($actor, $slot) {
            $lockedSlot = ParkingSlot::withoutVendorScope()->whereKey($slot->id)->lockForUpdate()->firstOrFail();

            $hasActiveSession = ParkingSession::withoutVendorScope()
                ->where('parking_slot_id', $lockedSlot->id)
                ->where('status', 'active')
                ->exists();

            if ($hasActiveSession || $lockedSlot->occupancy_status === 'occupied') {
                throw ValidationException::withMessages([
                    'parking_slot' => ['Cannot delete parking slot while it is occupied or has an active parking session.'],
                ]);
            }

            $oldValues = $lockedSlot->only(['slot_code', 'parking_area_id', 'occupancy_status']);
            $lockedSlot->delete();

            $this->auditLogger->record(
                'parking_slot.deleted',
                $lockedSlot,
                $oldValues,
                [],
                $actor,
                $lockedSlot->vendor_id
            );
        });
    }

    protected function assertValidStatusTransition(
        ParkingSlot $lockedSlot,
        string $nextStatus,
        bool $nextActive,
        bool $isStatusTransitionCall = false
    ): void {
        $activeSessionExists = ParkingSession::withoutVendorScope()
            ->where('parking_slot_id', $lockedSlot->id)
            ->where('status', 'active')
            ->exists();

        if ($activeSessionExists && $nextStatus !== 'occupied') {
            throw ValidationException::withMessages([
                'slot_status' => ["Slot '{$lockedSlot->slot_code}' has an active parking session and must remain occupied until the session closes."],
            ]);
        }

        if ($activeSessionExists && ! $nextActive) {
            throw ValidationException::withMessages([
                'is_active' => ["Cannot deactivate slot '{$lockedSlot->slot_code}' while an active parking session is running."],
            ]);
        }

        if ($nextStatus === 'occupied') {
            if (! $lockedSlot->is_active || ! $nextActive) {
                throw ValidationException::withMessages([
                    'slot_status' => ["Inactive or disabled slot '{$lockedSlot->slot_code}' cannot be marked occupied."],
                ]);
            }

            if (in_array($lockedSlot->occupancy_status, ['maintenance', 'disabled'], true)) {
                throw ValidationException::withMessages([
                    'slot_status' => ["Slot '{$lockedSlot->slot_code}' is currently in {$lockedSlot->occupancy_status} state and cannot be occupied directly."],
                ]);
            }

            $changingToOccupied = $lockedSlot->occupancy_status !== 'occupied';
            if ($lockedSlot->occupancy_status === 'occupied' && ($isStatusTransitionCall || $activeSessionExists === false && ! $changingToOccupied)) {
                if ($isStatusTransitionCall) {
                    throw ValidationException::withMessages([
                        'slot_status' => ["Slot '{$lockedSlot->slot_code}' is already occupied."],
                    ]);
                }
            }
        }
    }

    protected function validateSensorOwnership(int $vendorId, ?int $iotDeviceId): ?int
    {
        if ($iotDeviceId === null) {
            return null;
        }

        $device = IoTDevice::withoutVendorScope()->find($iotDeviceId);
        if (! $device || (int) $device->vendor_id !== $vendorId) {
            throw ValidationException::withMessages([
                'iot_device_id' => ['Selected IoT sensor device does not belong to this vendor.'],
            ]);
        }

        return $device->id;
    }
}
