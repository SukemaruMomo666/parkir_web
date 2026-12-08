<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParkingAreaManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    public function queryForActor(User $actor, array $filters = [])
    {
        $query = ParkingDomainHelper::scopeQueryForActor(ParkingArea::query(), $actor)
            ->with(['location'])
            ->withCount('parkingSlots');

        if (! empty($filters['location_id']) && $filters['location_id'] !== 'all') {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('floor_label', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['vehicle_category']) && $filters['vehicle_category'] !== 'all') {
            $query->where('vehicle_category', ParkingDomainHelper::normalizeVehicleCategory((string) $filters['vehicle_category']));
        }

        if (! empty($filters['type']) && $filters['type'] !== 'all') {
            $query->where('zone_type', $filters['type']);
        }

        if (! empty($filters['floor']) && $filters['floor'] !== 'all') {
            $query->where('floor_label', $filters['floor']);
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', ParkingDomainHelper::normalizeAreaStatus((string) $filters['status']));
        }

        $sort = $filters['sort'] ?? 'name_asc';
        match ($sort) {
            'name_desc' => $query->orderByDesc('name'),
            'capacity_desc' => $query->orderByDesc('capacity'),
            'capacity_asc' => $query->orderBy('capacity'),
            'floor_asc' => $query->orderBy('floor_label')->orderBy('name'),
            'updated_desc' => $query->orderByDesc('updated_at'),
            default => $query->orderBy('name'),
        };

        return $query;
    }

    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryForActor($actor, $filters)->paginate($perPage);
    }

    public function listForActor(User $actor, array $filters = []): Collection
    {
        return $this->queryForActor($actor, $filters)->get();
    }

    public function create(User $actor, Location $location, array $data): ParkingArea
    {
        return DB::transaction(function () use ($actor, $location, $data) {
            $lockedLocation = Location::withoutVendorScope()->whereKey($location->id)->lockForUpdate()->firstOrFail();

            $code = strtoupper(trim((string) ($data['area_code'] ?? $data['code'] ?? '')));
            if ($code === '') {
                $code = 'AREA-' . strtoupper(Str::random(5));
            }

            if (
                ParkingArea::withoutVendorScope()
                    ->where('location_id', $lockedLocation->id)
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'area_code' => ["Area code '{$code}' already exists in this location."],
                ]);
            }

            $capacity = (int) ($data['total_capacity'] ?? $data['capacity'] ?? 0);
            $this->assertLocationCapacityAllows($lockedLocation, $capacity);

            $area = ParkingArea::withoutVendorScope()->create([
                'vendor_id' => $lockedLocation->vendor_id,
                'location_id' => $lockedLocation->id,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
                'vehicle_category' => ParkingDomainHelper::normalizeVehicleCategory($data['vehicle_category'] ?? 'car'),
                'floor_label' => $data['floor_level'] ?? $data['floor_label'] ?? $data['floor'] ?? 'Ground Floor',
                'zone_type' => $data['area_type'] ?? $data['zone_type'] ?? $data['type'] ?? 'regular',
                'gates_assigned' => $data['gates_assigned'] ?? null,
                'capacity' => $capacity,
                'status' => ParkingDomainHelper::normalizeAreaStatus((string) ($data['status'] ?? 'active')),
                'map_layout_json' => $data['map_layout_json'] ?? null,
            ]);

            $this->auditLogger->record(
                'parking_area.created',
                $area,
                [],
                $area->only(['location_id', 'code', 'name', 'vehicle_category', 'capacity', 'status']),
                $actor,
                $lockedLocation->vendor_id
            );

            return $area->load('location')->loadCount('parkingSlots');
        });
    }

    public function update(User $actor, ParkingArea $area, array $data): ParkingArea
    {
        return DB::transaction(function () use ($actor, $area, $data) {
            $lockedArea = ParkingArea::withoutVendorScope()->whereKey($area->id)->lockForUpdate()->firstOrFail();
            $lockedLocation = Location::withoutVendorScope()->whereKey($lockedArea->location_id)->lockForUpdate()->firstOrFail();

            $oldValues = $lockedArea->only([
                'code', 'name', 'vehicle_category', 'floor_label', 'zone_type', 'capacity', 'status',
            ]);

            $newCode = isset($data['area_code']) || isset($data['code'])
                ? strtoupper(trim((string) ($data['area_code'] ?? $data['code'])))
                : $lockedArea->code;

            if (
                $newCode !== $lockedArea->code
                && ParkingArea::withoutVendorScope()
                    ->where('location_id', $lockedLocation->id)
                    ->where('code', $newCode)
                    ->where('id', '!=', $lockedArea->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'area_code' => ["Area code '{$newCode}' already exists in this location."],
                ]);
            }

            $newCapacity = array_key_exists('total_capacity', $data) || array_key_exists('capacity', $data)
                ? (int) ($data['total_capacity'] ?? $data['capacity'])
                : $lockedArea->capacity;

            $managedSlotsCount = $lockedArea->parkingSlots()->count();
            if ($newCapacity < $managedSlotsCount) {
                throw ValidationException::withMessages([
                    'total_capacity' => ["Area capacity ({$newCapacity}) cannot be less than existing managed parking slots ({$managedSlotsCount})."],
                ]);
            }

            $this->assertLocationCapacityAllows($lockedLocation, $newCapacity, $lockedArea->id);

            $lockedArea->fill([
                'code' => $newCode,
                'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $lockedArea->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $lockedArea->description,
                'vehicle_category' => array_key_exists('vehicle_category', $data)
                    ? ParkingDomainHelper::normalizeVehicleCategory((string) $data['vehicle_category'])
                    : $lockedArea->vehicle_category,
                'floor_label' => $data['floor_level'] ?? $data['floor_label'] ?? $data['floor'] ?? $lockedArea->floor_label,
                'zone_type' => $data['area_type'] ?? $data['zone_type'] ?? $data['type'] ?? $lockedArea->zone_type,
                'gates_assigned' => array_key_exists('gates_assigned', $data) ? $data['gates_assigned'] : $lockedArea->gates_assigned,
                'capacity' => $newCapacity,
                'status' => array_key_exists('status', $data)
                    ? ParkingDomainHelper::normalizeAreaStatus((string) $data['status'])
                    : $lockedArea->status,
                'map_layout_json' => array_key_exists('map_layout_json', $data) ? $data['map_layout_json'] : $lockedArea->map_layout_json,
            ]);

            $lockedArea->save();

            $this->auditLogger->record(
                'parking_area.updated',
                $lockedArea,
                $oldValues,
                $lockedArea->only(['code', 'name', 'vehicle_category', 'floor_label', 'zone_type', 'capacity', 'status']),
                $actor,
                $lockedArea->vendor_id
            );

            return $lockedArea->load('location')->loadCount('parkingSlots');
        });
    }

    public function updateStatus(User $actor, ParkingArea $area, string $status): ParkingArea
    {
        $oldStatus = $area->status;
        $normalized = ParkingDomainHelper::normalizeAreaStatus($status);

        $area->update(['status' => $normalized]);

        $this->auditLogger->record(
            'parking_area.status_updated',
            $area,
            ['status' => $oldStatus],
            ['status' => $normalized],
            $actor,
            $area->vendor_id
        );

        return $area->fresh(['location']);
    }

    public function delete(User $actor, ParkingArea $area): void
    {
        $hasActiveSession = ParkingSession::withoutVendorScope()
            ->where('parking_area_id', $area->id)
            ->where('status', 'active')
            ->exists();

        if ($hasActiveSession) {
            throw ValidationException::withMessages([
                'parking_area' => ['Cannot delete parking area while active parking sessions exist in its slots.'],
            ]);
        }

        DB::transaction(function () use ($actor, $area) {
            $oldValues = $area->only(['code', 'name', 'location_id', 'capacity']);
            $area->delete();

            $this->auditLogger->record(
                'parking_area.deleted',
                $area,
                $oldValues,
                [],
                $actor,
                $area->vendor_id
            );
        });
    }

    protected function assertLocationCapacityAllows(Location $location, int $requestedCapacity, ?int $ignoreAreaId = null): void
    {
        if ($location->total_capacity <= 0) {
            return;
        }

        $otherAllocated = (int) ParkingArea::withoutVendorScope()
            ->where('location_id', $location->id)
            ->when($ignoreAreaId, fn ($q) => $q->where('id', '!=', $ignoreAreaId))
            ->sum('capacity');

        $projectedTotal = $otherAllocated + $requestedCapacity;
        if ($projectedTotal > $location->total_capacity) {
            $remaining = max(0, $location->total_capacity - $otherAllocated);
            throw ValidationException::withMessages([
                'total_capacity' => ["Area capacity ({$requestedCapacity}) exceeds remaining location capacity ({$remaining} of {$location->total_capacity} available)."],
            ]);
        }
    }
}
