<?php

namespace App\Services\Parking;

use App\Models\Location;
use App\Models\ParkingRate;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final class LocationSearchService
{
    public function __construct(
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    /**
     * Search operational parking locations with real availability, tariff lookup,
     * facility tags, operational schedule status, and optional Haversine distance.
     *
     * @return array{
     *   items: list<array<string, mixed>>,
     *   meta: array<string, mixed>,
     *   cities: list<string>,
     *   updated_at: string
     * }
     */
    public function search(array $filters = [], ?User $actor = null, int $perPage = 15): array
    {
        $this->availabilityService->releaseExpiredReservations();

        $query = Location::withoutVendorScope()
            ->with([
                'parkingAreas' => fn ($q) => $q->whereNull('deleted_at'),
                'parkingRates' => fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'),
            ])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices']);

        if (! empty($filters['status']) && $filters['status'] !== 'all' && ($actor?->isSuperAdmin() || $actor?->isVendor())) {
            $query->where('status', ParkingDomainHelper::normalizeLocationStatus((string) $filters['status']));
        } else {
            $query->where('status', 'operational');
        }

        if ($actor && $actor->isVendor() && ! $actor->isSuperAdmin() && ! empty($filters['vendor_only'])) {
            $vendorId = $actor->resolvedVendorId();
            if ($vendorId !== null) {
                $query->where('vendor_id', $vendorId);
            }
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('address', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhere('province', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['city']) && $filters['city'] !== 'all') {
            $city = trim((string) $filters['city']);
            $query->where('city', 'like', "%{$city}%");
        }

        if (! empty($filters['province']) && $filters['province'] !== 'all') {
            $query->where('province', trim((string) $filters['province']));
        }

        $vehicleCategory = ! empty($filters['vehicle_category']) && $filters['vehicle_category'] !== 'all'
            ? ParkingDomainHelper::normalizeVehicleCategory((string) $filters['vehicle_category'])
            : null;

        if ($vehicleCategory !== null) {
            $query->where(function ($sub) use ($vehicleCategory) {
                $sub->whereHas('parkingAreas', fn ($q) => $q->where('vehicle_category', $vehicleCategory)->whereNull('deleted_at'))
                    ->orWhereHas('parkingSlots', fn ($q) => $q->where('vehicle_type', $vehicleCategory)->whereNull('deleted_at'))
                    ->orWhereHas('parkingRates', fn ($q) => $q->where('vehicle_type', $vehicleCategory)->where('is_active', true));
            });
        }

        if (! empty($filters['parking_type']) && $filters['parking_type'] !== 'all') {
            $parkingType = trim((string) $filters['parking_type']);
            $query->where(function ($sub) use ($parkingType) {
                $sub->where('facility_type', 'like', "%{$parkingType}%")
                    ->orWhereHas('parkingAreas', fn ($q) => $q->where('zone_type', 'like', "%{$parkingType}%")->whereNull('deleted_at'));
            });
        }

        $facilityFilters = $this->parseFacilitiesFilter($filters['facilities'] ?? null);
        foreach ($facilityFilters as $fac) {
            match ($fac) {
                'anpr' => $query->where('supports_anpr', true),
                'ev', 'ev_charging' => $query->where('supports_ev_charging', true),
                'reservation' => $query->where('supports_reservation', true),
                '24_hours', '24h' => $query->where('is_24_hours', true),
                'vip' => $query->whereHas('parkingAreas', fn ($q) => $q->where('zone_type', 'like', '%vip%')->whereNull('deleted_at')),
                default => null,
            };
        }

        $locations = $query->orderBy('name')->get();
        $availabilityByLoc = $this->availabilityService->getLocationAvailabilitySummary(
            $locations->pluck('id')->all(),
            $vehicleCategory
        );

        $userLat = isset($filters['lat']) && is_numeric($filters['lat']) ? (float) $filters['lat'] : null;
        $userLng = isset($filters['lng']) && is_numeric($filters['lng']) ? (float) $filters['lng'] : null;
        $hasUserCoords = $userLat !== null && $userLng !== null
            && $userLat >= -90.0 && $userLat <= 90.0
            && $userLng >= -180.0 && $userLng <= 180.0;

        $maxDistanceKm = isset($filters['max_distance_km']) && is_numeric($filters['max_distance_km'])
            ? max(0.1, (float) $filters['max_distance_km'])
            : null;
        $availableOnly = filter_var($filters['available_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $minAvailableSlots = isset($filters['min_available_slots']) && is_numeric($filters['min_available_slots'])
            ? max(0, (int) $filters['min_available_slots'])
            : ($availableOnly ? 1 : 0);
        $minPrice = isset($filters['min_price']) && is_numeric($filters['min_price']) ? (int) $filters['min_price'] : null;
        $maxPrice = isset($filters['max_price']) && is_numeric($filters['max_price']) ? (int) $filters['max_price'] : null;

        $now = now();

        $mapped = $locations->map(function (Location $loc) use ($availabilityByLoc, $vehicleCategory, $hasUserCoords, $userLat, $userLng, $now): array {
            $avail = $availabilityByLoc[$loc->id] ?? [
                'managed_slots' => 0,
                'available_slots' => 0,
                'occupied_slots' => 0,
                'reserved_slots' => 0,
                'maintenance_slots' => 0,
                'disabled_slots' => 0,
                'unavailable_slots' => 0,
                'occupancy_rate' => 0.0,
            ];

            $distanceKm = null;
            if ($hasUserCoords && $loc->hasValidCoordinates()) {
                $distanceKm = round($this->haversineKm(
                    $userLat,
                    $userLng,
                    (float) $loc->latitude,
                    (float) $loc->longitude
                ), 2);
            }

            $activeRates = $loc->parkingRates
                ->filter(fn (ParkingRate $r) => $r->is_active)
                ->when($vehicleCategory, function ($col) use ($vehicleCategory) {
                    $matched = $col->filter(fn (ParkingRate $r) => strtolower((string) $r->vehicle_type) === $vehicleCategory);

                    return $matched->isNotEmpty() ? $matched : $col;
                });

            $startingRate = $activeRates
                ->map(fn (ParkingRate $r) => (int) ($r->hourly_fee > 0 ? $r->hourly_fee : $r->base_fee))
                ->filter(fn (int $fee) => $fee >= 0)
                ->min();

            $facilities = $this->extractFacilities($loc);
            $isOpenNow = $this->isOpenAt($loc, $now);

            return [
                'id' => $loc->id,
                'vendor_id' => $loc->vendor_id,
                'code' => $loc->code,
                'name' => $loc->name,
                'slug' => $loc->slug,
                'photo_url' => $loc->photoUrl(),
                'description' => $loc->description,
                'address' => $loc->address,
                'city' => $loc->city,
                'province' => $loc->province,
                'postal_code' => $loc->postal_code,
                'facility_type' => $loc->facility_type ?? 'Commercial Mall',
                'coordinates' => $loc->hasValidCoordinates() ? [
                    'lat' => (float) $loc->latitude,
                    'lng' => (float) $loc->longitude,
                ] : null,
                'distance_km' => $distanceKm,
                'status' => $loc->status,
                'is_open_now' => $isOpenNow,
                'is_24_hours' => (bool) $loc->is_24_hours,
                'operating_hours' => $loc->operatingHoursLabel(),
                'operational_days' => $loc->operational_days ?? config('parking.days_of_week'),
                'supports_reservation' => (bool) $loc->supports_reservation,
                'supports_anpr' => (bool) $loc->supports_anpr,
                'supports_ev_charging' => (bool) $loc->supports_ev_charging,
                'facilities' => $facilities,
                'starting_rate' => $startingRate,
                'formatted_starting_rate' => $startingRate !== null
                    ? 'Rp ' . number_format((int) $startingRate, 0, ',', '.')
                    : 'Tariff Pending',
                'rates' => $activeRates->values()->map(fn (ParkingRate $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'vehicle_type' => $r->vehicle_type,
                    'pricing_model' => $r->pricing_model,
                    'base_duration_minutes' => (int) $r->base_duration_minutes,
                    'base_fee' => (int) $r->base_fee,
                    'hourly_fee' => (int) $r->hourly_fee,
                    'daily_max_fee' => $r->daily_max_fee !== null ? (int) $r->daily_max_fee : null,
                    'grace_period_minutes' => (int) $r->grace_period_minutes,
                    'reservation_fee' => (int) ($r->reservation_fee ?? 0),
                ])->all(),
                'availability' => $avail,
                'available_slots' => (int) $avail['available_slots'],
                'total_capacity' => (int) $loc->total_capacity,
                'areas_count' => (int) ($loc->parking_areas_count ?? 0),
                'updated_at' => now()->toIso8601String(),
            ];
        })->filter(function (array $item) use ($minAvailableSlots, $minPrice, $maxPrice, $maxDistanceKm): bool {
            if ($minAvailableSlots > 0 && $item['available_slots'] < $minAvailableSlots) {
                return false;
            }
            if ($minPrice !== null && ($item['starting_rate'] === null || $item['starting_rate'] < $minPrice)) {
                return false;
            }
            if ($maxPrice !== null && ($item['starting_rate'] === null || $item['starting_rate'] > $maxPrice)) {
                return false;
            }
            if ($maxDistanceKm !== null && ($item['distance_km'] === null || $item['distance_km'] > $maxDistanceKm)) {
                return false;
            }

            return true;
        });

        $sort = strtolower(trim((string) ($filters['sort'] ?? ($hasUserCoords ? 'nearest' : 'name_asc'))));
        $sorted = match ($sort) {
            'nearest' => $mapped->sortBy(fn (array $i) => [$i['distance_km'] ?? 999999.0, $i['name']])->values(),
            'available', 'most_available' => $mapped->sortByDesc(fn (array $i) => [$i['available_slots'], -$i['id']])->values(),
            'lowest_price', 'price' => $mapped->sortBy(fn (array $i) => [$i['starting_rate'] ?? 999999999, $i['name']])->values(),
            'highest_price' => $mapped->sortByDesc(fn (array $i) => [$i['starting_rate'] ?? -1])->values(),
            'name_desc' => $mapped->sortByDesc('name')->values(),
            default => $mapped->sortBy('name')->values(),
        };

        $total = $sorted->count();
        $perPage = max(1, min(100, $perPage));
        $currentPage = max(1, (int) ($filters['page'] ?? request()->query('page', 1)));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $lastPage);
        $pagedItems = $sorted->forPage($currentPage, $perPage)->values()->all();

        $cities = Location::withoutVendorScope()
            ->where('status', 'operational')
            ->whereNotNull('city')
            ->distinct()
            ->orderBy('city')
            ->pluck('city')
            ->values()
            ->all();

        return [
            'items' => $pagedItems,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'sort' => $sort,
                'has_user_coordinates' => $hasUserCoords,
            ],
            'cities' => $cities,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public function isOpenAt(Location $location, CarbonInterface $at): bool
    {
        if ($location->status !== 'operational') {
            return false;
        }

        $tz = $location->timezone ?: 'Asia/Jakarta';
        $local = Carbon::instance($at)->setTimezone($tz);

        $days = $location->operational_days;
        if (is_array($days) && ! empty($days)) {
            $shortDay = strtolower($local->format('D'));
            $fullDay = strtolower($local->format('l'));
            $normalized = array_map(fn ($d) => strtolower(trim((string) $d)), $days);
            if (! in_array($shortDay, $normalized, true) && ! in_array($fullDay, $normalized, true)) {
                return false;
            }
        }

        if ($location->is_24_hours) {
            return true;
        }

        $openStr = $location->opening_time;
        $closeStr = $location->closing_time;
        if (empty($openStr) || empty($closeStr)) {
            return true;
        }

        $openTime = Carbon::parse($local->toDateString() . ' ' . $openStr, $tz);
        $closeTime = Carbon::parse($local->toDateString() . ' ' . $closeStr, $tz);
        if ($closeTime->lte($openTime)) {
            $closeTime->addDay();
        }

        return $local->gte($openTime) && $local->lte($closeTime);
    }

    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }

    /**
     * @return list<string>
     */
    private function extractFacilities(Location $loc): array
    {
        $list = [];
        if ($loc->supports_anpr) {
            $list[] = 'ANPR Gate';
        }
        if ($loc->supports_reservation) {
            $list[] = 'Reservation';
        }
        if ($loc->supports_ev_charging) {
            $list[] = 'EV Charging';
        }
        if ($loc->is_24_hours) {
            $list[] = '24 Hours';
        }

        $zones = $loc->parkingAreas->pluck('zone_type')->filter()->unique()->values()->all();
        foreach ($zones as $z) {
            $label = ucfirst((string) $z);
            if (! in_array($label, $list, true)) {
                $list[] = $label;
            }
        }

        return $list;
    }

    /**
     * @return list<string>
     */
    private function parseFacilitiesFilter(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), $raw)));
        }

        if (is_string($raw) && trim($raw) !== '') {
            return array_values(array_filter(array_map(
                fn ($v) => strtolower(trim($v)),
                explode(',', $raw)
            )));
        }

        return [];
    }
}
