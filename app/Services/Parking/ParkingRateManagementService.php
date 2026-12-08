<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingRate;
use App\Models\ParkingRateHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParkingRateManagementService
{
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    public function paginateForActor(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ParkingDomainHelper::scopeQueryForActor(ParkingRate::query(), $actor)
            ->with(['location', 'parkingArea'])
            ->withCount('histories');

        if (! empty($filters['location_id']) && $filters['location_id'] !== 'all') {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['parking_area_id']) && $filters['parking_area_id'] !== 'all') {
            $query->where('parking_area_id', (int) $filters['parking_area_id']);
        }

        if (! empty($filters['vehicle_category']) && $filters['vehicle_category'] !== 'all') {
            $query->where('vehicle_type', ParkingDomainHelper::normalizeVehicleCategory((string) $filters['vehicle_category']));
        }

        if (! empty($filters['pricing_model']) && $filters['pricing_model'] !== 'all') {
            $query->where('pricing_model', strtolower((string) $filters['pricing_model']));
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== 'all') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        return $query->orderByDesc('is_active')->orderBy('name')->paginate($perPage);
    }

    public function create(User $actor, Location $location, array $data): ParkingRate
    {
        return DB::transaction(function () use ($actor, $location, $data) {
            $areaId = $this->validateArea($location, $data['parking_area_id'] ?? null);
            $effectiveFrom = isset($data['effective_from']) && $data['effective_from'] !== ''
                ? CarbonImmutable::parse((string) $data['effective_from'])
                : null;
            $effectiveUntil = isset($data['effective_until']) && $data['effective_until'] !== ''
                ? CarbonImmutable::parse((string) $data['effective_until'])
                : null;

            $this->assertValidEffectiveWindow($effectiveFrom, $effectiveUntil);

            $rate = ParkingRate::withoutVendorScope()->create([
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'parking_area_id' => $areaId,
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
                'vehicle_type' => ParkingDomainHelper::normalizeVehicleCategory($data['vehicle_category'] ?? $data['vehicle_type'] ?? 'car'),
                'pricing_model' => $this->normalizePricingModel((string) ($data['pricing_model'] ?? 'progressive')),
                'base_duration_minutes' => (int) ($data['base_duration_minutes'] ?? 60),
                'base_fee' => (int) ($data['base_fee'] ?? 0),
                'hourly_fee' => (int) ($data['hourly_fee'] ?? 0),
                'daily_max_fee' => isset($data['daily_max_fee']) && $data['daily_max_fee'] !== '' ? (int) $data['daily_max_fee'] : null,
                'grace_period_minutes' => (int) ($data['grace_period_minutes'] ?? 10),
                'reservation_fee' => (int) ($data['reservation_fee'] ?? 0),
                'applicable_days' => $this->normalizeDays($data['applicable_days'] ?? null),
                'rules_json' => $data['rules_json'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'effective_from' => $effectiveFrom,
                'effective_until' => $effectiveUntil,
            ]);

            $this->recordRateHistory($actor, $rate, 'created', $data['change_reason'] ?? 'Initial tariff configuration');

            $this->auditLogger->record(
                'parking_rate.created',
                $rate,
                [],
                $rate->toSnapshot(),
                $actor,
                $location->vendor_id
            );

            return $rate->load(['location', 'parkingArea'])->loadCount('histories');
        });
    }

    /**
     * Update a tariff record and capture an immutable history snapshot.
     * NEVER mutates any historical parking_sessions rows.
     */
    public function update(User $actor, ParkingRate $rate, array $data): ParkingRate
    {
        return DB::transaction(function () use ($actor, $rate, $data) {
            $oldSnapshot = $rate->toSnapshot();

            $areaId = array_key_exists('parking_area_id', $data)
                ? $this->validateArea($rate->location, $data['parking_area_id'])
                : $rate->parking_area_id;

            $effectiveFrom = array_key_exists('effective_from', $data)
                ? ($data['effective_from'] ? CarbonImmutable::parse((string) $data['effective_from']) : null)
                : $rate->effective_from;

            $effectiveUntil = array_key_exists('effective_until', $data)
                ? ($data['effective_until'] ? CarbonImmutable::parse((string) $data['effective_until']) : null)
                : $rate->effective_until;

            $this->assertValidEffectiveWindow($effectiveFrom, $effectiveUntil);

            $rate->fill([
                'parking_area_id' => $areaId,
                'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $rate->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $rate->description,
                'vehicle_type' => isset($data['vehicle_category']) || isset($data['vehicle_type'])
                    ? ParkingDomainHelper::normalizeVehicleCategory((string) ($data['vehicle_category'] ?? $data['vehicle_type']))
                    : $rate->vehicle_type,
                'pricing_model' => isset($data['pricing_model'])
                    ? $this->normalizePricingModel((string) $data['pricing_model'])
                    : $rate->pricing_model,
                'base_duration_minutes' => array_key_exists('base_duration_minutes', $data) ? (int) $data['base_duration_minutes'] : $rate->base_duration_minutes,
                'base_fee' => array_key_exists('base_fee', $data) ? (int) $data['base_fee'] : $rate->base_fee,
                'hourly_fee' => array_key_exists('hourly_fee', $data) ? (int) $data['hourly_fee'] : $rate->hourly_fee,
                'daily_max_fee' => array_key_exists('daily_max_fee', $data)
                    ? ($data['daily_max_fee'] !== null && $data['daily_max_fee'] !== '' ? (int) $data['daily_max_fee'] : null)
                    : $rate->daily_max_fee,
                'grace_period_minutes' => array_key_exists('grace_period_minutes', $data) ? (int) $data['grace_period_minutes'] : $rate->grace_period_minutes,
                'reservation_fee' => array_key_exists('reservation_fee', $data) ? (int) $data['reservation_fee'] : $rate->reservation_fee,
                'applicable_days' => array_key_exists('applicable_days', $data) ? $this->normalizeDays($data['applicable_days']) : $rate->applicable_days,
                'rules_json' => array_key_exists('rules_json', $data) ? $data['rules_json'] : $rate->rules_json,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $rate->is_active,
                'effective_from' => $effectiveFrom,
                'effective_until' => $effectiveUntil,
            ]);

            $rate->save();

            $this->recordRateHistory($actor, $rate, 'updated', $data['change_reason'] ?? 'Tariff rules updated');

            $this->auditLogger->record(
                'parking_rate.updated',
                $rate,
                $oldSnapshot,
                $rate->toSnapshot(),
                $actor,
                $rate->vendor_id
            );

            return $rate->load(['location', 'parkingArea'])->loadCount('histories');
        });
    }

    public function toggleStatus(User $actor, ParkingRate $rate, bool $isActive, ?string $reason = null): ParkingRate
    {
        return DB::transaction(function () use ($actor, $rate, $isActive, $reason) {
            $oldActive = $rate->is_active;
            $rate->update(['is_active' => $isActive]);

            $action = $isActive ? 'activated' : 'deactivated';
            $this->recordRateHistory($actor, $rate, $action, $reason ?? ($isActive ? 'Tariff activated' : 'Tariff deactivated'));

            $this->auditLogger->record(
                'parking_rate.status_updated',
                $rate,
                ['is_active' => $oldActive],
                ['is_active' => $isActive],
                $actor,
                $rate->vendor_id
            );

            return $rate->fresh(['location', 'parkingArea']);
        });
    }

    public function delete(User $actor, ParkingRate $rate, ?string $reason = null): void
    {
        DB::transaction(function () use ($actor, $rate, $reason) {
            $this->recordRateHistory($actor, $rate, 'deleted', $reason ?? 'Tariff deactivated & soft deleted');
            $oldSnapshot = $rate->toSnapshot();
            $rate->delete();

            $this->auditLogger->record(
                'parking_rate.deleted',
                $rate,
                $oldSnapshot,
                [],
                $actor,
                $rate->vendor_id
            );
        });
    }

    /**
     * Resolve the active tariff for a location/category at a given timestamp (ready for Phase 5 Sessions).
     */
    public function resolveApplicableRate(
        Location $location,
        string $vehicleCategory,
        ?CarbonInterface $at = null,
        ?int $parkingAreaId = null
    ): ?ParkingRate {
        $moment = $at ? CarbonImmutable::instance($at) : CarbonImmutable::now($location->timezone ?: 'Asia/Jakarta');
        $dayKey = strtolower($moment->format('D'));
        $normalizedCategory = ParkingDomainHelper::normalizeVehicleCategory($vehicleCategory);

        $candidates = ParkingRate::withoutVendorScope()
            ->where('location_id', $location->id)
            ->where('vehicle_type', $normalizedCategory)
            ->where('is_active', true)
            ->where(function ($q) use ($moment) {
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $moment);
            })
            ->where(function ($q) use ($moment) {
                $q->whereNull('effective_until')->orWhere('effective_until', '>=', $moment);
            })
            ->where(function ($q) use ($parkingAreaId) {
                if ($parkingAreaId) {
                    $q->where('parking_area_id', $parkingAreaId)->orWhereNull('parking_area_id');
                } else {
                    $q->whereNull('parking_area_id');
                }
            })
            ->orderByRaw('CASE WHEN parking_area_id IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        return $candidates->first(function (ParkingRate $rate) use ($dayKey) {
            if (empty($rate->applicable_days)) {
                return true;
            }

            return in_array($dayKey, array_map('strtolower', $rate->applicable_days), true);
        });
    }

    protected function recordRateHistory(User $actor, ParkingRate $rate, string $action, ?string $reason = null): void
    {
        ParkingRateHistory::withoutVendorScope()->create([
            'parking_rate_id' => $rate->id,
            'vendor_id' => $rate->vendor_id,
            'location_id' => $rate->location_id,
            'changed_by_user_id' => $actor->id,
            'action' => $action,
            'snapshot_json' => $rate->toSnapshot(),
            'change_reason' => $reason,
            'created_at' => now(),
        ]);
    }

    protected function assertValidEffectiveWindow(?CarbonInterface $from, ?CarbonInterface $until): void
    {
        if ($from && $until && $until->lte($from)) {
            throw ValidationException::withMessages([
                'effective_until' => ['Effective end date must be after the effective start date.'],
            ]);
        }
    }

    protected function validateArea(?Location $location, mixed $areaId): ?int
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

    protected function normalizePricingModel(string $model): string
    {
        $key = strtolower(trim($model));

        return in_array($key, ['flat', 'hourly', 'progressive'], true) ? $key : 'progressive';
    }

    protected function normalizeDays(mixed $days): ?array
    {
        if (empty($days) || ! is_array($days)) {
            return null;
        }

        $allowed = config('parking.days_of_week', ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']);
        $normalized = array_values(array_intersect($allowed, array_map(fn ($d) => strtolower(trim((string) $d)), $days)));

        return empty($normalized) ? null : $normalized;
    }
}
