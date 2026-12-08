<?php

namespace App\Services\Parking;

use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Notification\EventCenterService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ParkingAvailabilityService
{
    /**
     * Compute valid parking availability per location in a single aggregated query (no N+1).
     * A slot is validly available ONLY if:
     * - parking_slots.is_active = true
     * - parking_slots.occupancy_status = 'available'
     * - parking_slots.deleted_at IS NULL
     * - parking_areas.status = 'active' AND parking_areas.deleted_at IS NULL
     * - locations.status = 'operational' AND locations.deleted_at IS NULL
     * - No active parking_sessions row points to this slot
     *
     * @param  array<int, int>  $locationIds
     * @return array<int, array<string, int|float>>
     */
    public function getLocationAvailabilitySummary(array $locationIds, ?string $vehicleCategory = null): array
    {
        $locationIds = array_values(array_unique(array_filter(array_map('intval', $locationIds))));
        if (empty($locationIds)) {
            return [];
        }

        $query = DB::table('parking_slots as ps')
            ->join('parking_areas as pa', 'pa.id', '=', 'ps.parking_area_id')
            ->join('locations as l', 'l.id', '=', 'ps.location_id')
            ->whereIn('ps.location_id', $locationIds)
            ->whereNull('ps.deleted_at')
            ->whereNull('pa.deleted_at')
            ->whereNull('l.deleted_at');

        if ($vehicleCategory !== null && $vehicleCategory !== '' && $vehicleCategory !== 'all') {
            $normalizedCategory = ParkingDomainHelper::normalizeVehicleCategory($vehicleCategory);
            $query->where('ps.vehicle_type', $normalizedCategory);
        }

        $rows = $query->selectRaw("
            ps.location_id,
            COUNT(*) as managed_slots,
            SUM(CASE
                WHEN ps.is_active = 1
                 AND ps.occupancy_status = 'available'
                 AND pa.status = 'active'
                 AND l.status = 'operational'
                 AND NOT EXISTS (
                     SELECT 1 FROM parking_sessions sess
                     WHERE sess.parking_slot_id = ps.id
                       AND sess.status = 'active'
                 )
                THEN 1 ELSE 0 END) as available_slots,
            SUM(CASE WHEN ps.occupancy_status = 'occupied' THEN 1 ELSE 0 END) as occupied_slots,
            SUM(CASE WHEN ps.occupancy_status = 'reserved' THEN 1 ELSE 0 END) as reserved_slots,
            SUM(CASE WHEN ps.occupancy_status = 'maintenance' THEN 1 ELSE 0 END) as maintenance_slots,
            SUM(CASE WHEN ps.occupancy_status = 'disabled' OR ps.is_active = 0 THEN 1 ELSE 0 END) as disabled_slots,
            SUM(CASE WHEN ps.occupancy_status IN ('maintenance', 'disabled') OR ps.is_active = 0 THEN 1 ELSE 0 END) as unavailable_slots
        ")
            ->groupBy('ps.location_id')
            ->get();

        $summary = [];
        foreach ($rows as $row) {
            $managed = (int) $row->managed_slots;
            $available = (int) $row->available_slots;
            $occupied = (int) $row->occupied_slots;
            $reserved = (int) $row->reserved_slots;
            $maintenance = (int) $row->maintenance_slots;
            $disabled = (int) $row->disabled_slots;
            $unavailable = (int) $row->unavailable_slots;
            $rate = $managed > 0 ? round((($occupied + $reserved) / $managed) * 100, 1) : 0.0;

            $summary[(int) $row->location_id] = [
                'managed_slots' => $managed,
                'available_slots' => $available,
                'occupied_slots' => $occupied,
                'reserved_slots' => $reserved,
                'maintenance_slots' => $maintenance,
                'disabled_slots' => $disabled,
                'unavailable_slots' => $unavailable,
                'occupancy_rate' => $rate,
            ];
        }

        return $summary;
    }

    /**
     * Compute valid parking availability per parking area in a single query.
     *
     * @param  array<int, int>  $areaIds
     * @return array<int, array<string, int>>
     */
    public function getAreaAvailabilitySummary(array $areaIds, ?string $vehicleCategory = null): array
    {
        $areaIds = array_values(array_unique(array_filter(array_map('intval', $areaIds))));
        if (empty($areaIds)) {
            return [];
        }

        $query = DB::table('parking_slots as ps')
            ->join('parking_areas as pa', 'pa.id', '=', 'ps.parking_area_id')
            ->join('locations as l', 'l.id', '=', 'ps.location_id')
            ->whereIn('ps.parking_area_id', $areaIds)
            ->whereNull('ps.deleted_at')
            ->whereNull('pa.deleted_at')
            ->whereNull('l.deleted_at');

        if ($vehicleCategory !== null && $vehicleCategory !== '' && $vehicleCategory !== 'all') {
            $query->where('ps.vehicle_type', ParkingDomainHelper::normalizeVehicleCategory($vehicleCategory));
        }

        $rows = $query->selectRaw("
            ps.parking_area_id,
            COUNT(*) as managed_slots,
            SUM(CASE
                WHEN ps.is_active = 1
                 AND ps.occupancy_status = 'available'
                 AND pa.status = 'active'
                 AND l.status = 'operational'
                 AND NOT EXISTS (
                     SELECT 1 FROM parking_sessions sess
                     WHERE sess.parking_slot_id = ps.id
                       AND sess.status = 'active'
                 )
                THEN 1 ELSE 0 END) as available_slots,
            SUM(CASE WHEN ps.occupancy_status = 'occupied' THEN 1 ELSE 0 END) as occupied_slots,
            SUM(CASE WHEN ps.occupancy_status = 'reserved' THEN 1 ELSE 0 END) as reserved_slots,
            SUM(CASE WHEN ps.occupancy_status = 'maintenance' THEN 1 ELSE 0 END) as maintenance_slots,
            SUM(CASE WHEN ps.occupancy_status = 'disabled' OR ps.is_active = 0 THEN 1 ELSE 0 END) as disabled_slots,
            SUM(CASE WHEN ps.occupancy_status IN ('maintenance', 'disabled') OR ps.is_active = 0 THEN 1 ELSE 0 END) as unavailable_slots
        ")
            ->groupBy('ps.parking_area_id')
            ->get();

        $summary = [];
        foreach ($rows as $row) {
            $summary[(int) $row->parking_area_id] = [
                'managed_slots' => (int) $row->managed_slots,
                'available_slots' => (int) $row->available_slots,
                'occupied_slots' => (int) $row->occupied_slots,
                'reserved_slots' => (int) $row->reserved_slots,
                'maintenance_slots' => (int) $row->maintenance_slots,
                'disabled_slots' => (int) $row->disabled_slots,
                'unavailable_slots' => (int) $row->unavailable_slots,
            ];
        }

        return $summary;
    }

    /**
     * Sweep unpaid reservations whose payment window has elapsed, mark them expired,
     * and restore any held parking slot back to 'available' if unused.
     */
    public function releaseExpiredReservations(?int $locationId = null): int
    {
        $now = now();

        $expiredIds = Reservation::withoutVendorScope()
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->whereIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::AwaitingPayment->value,
                ReservationStatus::PendingPayment->value,
            ])
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', $now)
            ->pluck('id');

        if ($expiredIds->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($expiredIds, $now): int {
            $count = 0;

            foreach ($expiredIds as $id) {
                $locked = Reservation::withoutVendorScope()
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->first();

                if (! $locked || ! $locked->status->isAwaitingPayment() || $locked->isPaid()) {
                    continue;
                }

                if ($locked->payment_expires_at === null || $locked->payment_expires_at->gt($now)) {
                    continue;
                }

                $oldStatus = $locked->status->value;
                $locked->update([
                    'status' => ReservationStatus::Expired,
                    'payment_status' => in_array(strtolower((string) $locked->payment_status), ['failed', 'paid'], true)
                        ? $locked->payment_status
                        : 'expired',
                    'expired_at' => $now,
                    'qr_cancelled_at' => $locked->qr_cancelled_at ?? $now,
                ]);

                if ($locked->parking_slot_id) {
                    $this->releaseSlotIfUnused((int) $locked->parking_slot_id, $now);
                }

                AuditLog::withoutVendorScope()->create([
                    'vendor_id' => $locked->vendor_id,
                    'actor_user_id' => null,
                    'action' => 'reservation.expired',
                    'auditable_type' => Reservation::class,
                    'auditable_id' => $locked->id,
                    'old_values' => ['status' => $oldStatus],
                    'new_values' => [
                        'status' => ReservationStatus::Expired->value,
                        'payment_status' => $locked->payment_status,
                        'expired_at' => $now->toIso8601String(),
                    ],
                ]);

                app(EventCenterService::class)->recordAndDispatch('RESERVATION_EXPIRED', 'reservation_lifecycle', [
                    'category' => 'reservation',
                    'priority' => 'warning',
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'related_type' => Reservation::class,
                    'related_id' => (string) $locked->id,
                    'dedupe_key' => 'rsv-expired:' . $locked->id,
                    'payload' => [
                        'driver_user_id' => $locked->user_id,
                        'location_name' => $locked->location?->name ?? 'Parking Location',
                        'plate_number' => $locked->plate_number,
                        'reference_code' => $locked->reservation_code,
                        'reservation_code' => $locked->reservation_code,
                    ],
                ]);

                $count++;
            }

            return $count;
        });
    }

    /**
     * Sweep confirmed reservations whose check-in grace period has passed without arrival,
     * mark them no_show, invalidate QR, and restore slot availability if unused.
     */
    public function markNoShowReservations(?int $locationId = null): int
    {
        $now = now();
        $defaultGrace = max(0, (int) config('reservation.late_checkin_grace_minutes', 30));

        $candidates = Reservation::withoutVendorScope()
            ->with('location')
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->where('status', ReservationStatus::Confirmed->value)
            ->whereNull('checked_in_at')
            ->where('scheduled_start_at', '<=', $now)
            ->get();

        if ($candidates->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($candidates, $now, $defaultGrace): int {
            $count = 0;

            foreach ($candidates as $candidate) {
                $graceMinutes = (int) ($candidate->location?->reservationPolicy('late_checkin_grace_minutes', $defaultGrace) ?? $defaultGrace);
                $cutoff = $candidate->scheduled_start_at?->copy()->addMinutes(max(0, $graceMinutes));

                if ($cutoff === null || $now->lte($cutoff)) {
                    continue;
                }

                $locked = Reservation::withoutVendorScope()->whereKey($candidate->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== ReservationStatus::Confirmed || $locked->checked_in_at !== null) {
                    continue;
                }

                $locked->update([
                    'status' => ReservationStatus::NoShow,
                    'no_show_at' => $now,
                    'qr_cancelled_at' => $locked->qr_cancelled_at ?? $now,
                ]);

                if ($locked->parking_slot_id) {
                    $this->releaseSlotIfUnused((int) $locked->parking_slot_id, $now);
                }

                AuditLog::withoutVendorScope()->create([
                    'vendor_id' => $locked->vendor_id,
                    'actor_user_id' => null,
                    'action' => 'reservation.no_show',
                    'auditable_type' => Reservation::class,
                    'auditable_id' => $locked->id,
                    'old_values' => ['status' => ReservationStatus::Confirmed->value],
                    'new_values' => [
                        'status' => ReservationStatus::NoShow->value,
                        'no_show_at' => $now->toIso8601String(),
                    ],
                ]);

                $count++;
            }

            return $count;
        });
    }

    /**
     * Release a reserved ParkingSlot back to 'available' ONLY when no active session
     * and no remaining active-hold reservation points to that slot.
     */
    public function releaseSlotIfUnused(int $slotId, ?CarbonInterface $at = null): void
    {
        $now = $at ?? now();
        $slot = ParkingSlot::withoutVendorScope()->whereKey($slotId)->lockForUpdate()->first();
        if (! $slot || $slot->occupancy_status !== 'reserved') {
            return;
        }

        $hasActiveSession = ParkingSession::withoutVendorScope()
            ->where('parking_slot_id', $slotId)
            ->whereIn('status', ['active', 'pending_entry', 'payment_pending', 'awaiting_payment', 'exit_authorized'])
            ->exists();

        if ($hasActiveSession) {
            return;
        }

        $hasActiveHoldReservation = Reservation::withoutVendorScope()
            ->where('parking_slot_id', $slotId)
            ->whereIn('status', ReservationStatus::activeHoldValues())
            ->where('scheduled_end_at', '>', $now)
            ->exists();

        if (! $hasActiveHoldReservation) {
            $slot->update([
                'occupancy_status' => 'available',
                'last_status_changed_at' => $now,
            ]);
        }
    }

    /**
     * Compute real-time detailed availability across all 5 slot statuses and areas/slots for a location.
     * Supports window-based availability check for reservation scheduling.
     */
    public function getDetailedLocationAvailability(
        Location $location,
        ?CarbonInterface $windowStart = null,
        ?CarbonInterface $windowEnd = null,
        ?string $vehicleCategory = null
    ): array {
        $this->releaseExpiredReservations((int) $location->id);

        $now = now();
        $start = $windowStart ? Carbon::instance($windowStart)->utc() : $now->copy()->utc();
        $end = $windowEnd ? Carbon::instance($windowEnd)->utc() : $start->copy()->addHours(2);
        $isImmediateWindow = $start->lte($now->copy()->addMinutes(30));

        $normCategory = ($vehicleCategory !== null && $vehicleCategory !== '' && $vehicleCategory !== 'all')
            ? ParkingDomainHelper::normalizeVehicleCategory($vehicleCategory)
            : null;

        $summaryMap = $this->getLocationAvailabilitySummary([(int) $location->id], $normCategory);
        $baseSummary = $summaryMap[(int) $location->id] ?? [
            'managed_slots' => 0,
            'available_slots' => 0,
            'occupied_slots' => 0,
            'reserved_slots' => 0,
            'maintenance_slots' => 0,
            'disabled_slots' => 0,
            'unavailable_slots' => 0,
            'occupancy_rate' => 0.0,
        ];

        $areas = ParkingArea::withoutVendorScope()
            ->where('location_id', $location->id)
            ->whereNull('deleted_at')
            ->when($normCategory, fn ($q) => $q->where('vehicle_category', $normCategory))
            ->orderBy('name')
            ->get();

        $areaSummary = $this->getAreaAvailabilitySummary($areas->pluck('id')->all(), $normCategory);

        $slots = ParkingSlot::withoutVendorScope()
            ->where('location_id', $location->id)
            ->whereNull('deleted_at')
            ->when($normCategory, fn ($q) => $q->where('vehicle_type', $normCategory))
            ->orderBy('slot_code')
            ->get();

        $activeSessionSlotIds = ParkingSession::withoutVendorScope()
            ->where('location_id', $location->id)
            ->whereIn('status', ['active', 'pending_entry', 'payment_pending', 'awaiting_payment', 'exit_authorized'])
            ->whereNotNull('parking_slot_id')
            ->pluck('parking_slot_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $overlappingReservations = Reservation::withoutVendorScope()
            ->where('location_id', $location->id)
            ->whereIn('status', ReservationStatus::activeHoldValues())
            ->where('scheduled_start_at', '<', $end)
            ->where('scheduled_end_at', '>', $start)
            ->get(['id', 'parking_area_id', 'parking_slot_id', 'reservation_type', 'status']);

        $reservedSlotIdsInWindow = $overlappingReservations
            ->whereNotNull('parking_slot_id')
            ->pluck('parking_slot_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $slotsByArea = $slots->groupBy('parking_area_id');
        $locationOperational = $location->status === 'operational';

        $areasPayload = $areas->map(function (ParkingArea $area) use (
            $areaSummary,
            $slotsByArea,
            $activeSessionSlotIds,
            $reservedSlotIdsInWindow,
            $overlappingReservations,
            $locationOperational,
            $isImmediateWindow
        ): array {
            $areaStats = $areaSummary[$area->id] ?? [
                'managed_slots' => 0,
                'available_slots' => 0,
                'occupied_slots' => 0,
                'reserved_slots' => 0,
                'maintenance_slots' => 0,
                'disabled_slots' => 0,
                'unavailable_slots' => 0,
            ];

            $areaActive = $area->status === 'active' && $locationOperational;
            $areaSlots = $slotsByArea->get($area->id, collect());

            $slotItems = $areaSlots->map(function (ParkingSlot $slot) use (
                $areaActive,
                $activeSessionSlotIds,
                $reservedSlotIdsInWindow,
                $isImmediateWindow
            ): array {
                $status = strtolower((string) $slot->occupancy_status);
                $inActiveSession = in_array((int) $slot->id, $activeSessionSlotIds, true);
                $hasWindowReservation = in_array((int) $slot->id, $reservedSlotIdsInWindow, true);
                $usablePhysicalState = $slot->is_active && $slot->is_reservable && ! in_array($status, ['maintenance', 'disabled'], true);

                $bookable = $areaActive
                    && $usablePhysicalState
                    && ! $hasWindowReservation
                    && (! $isImmediateWindow || ($status === 'available' && ! $inActiveSession))
                    && $status !== 'occupied';

                return [
                    'id' => $slot->id,
                    'slot_code' => $slot->slot_code,
                    'slot_number' => $slot->slot_number,
                    'vehicle_type' => $slot->vehicle_type,
                    'occupancy_status' => $slot->occupancy_status,
                    'is_active' => (bool) $slot->is_active,
                    'is_reservable' => (bool) $slot->is_reservable,
                    'is_bookable_for_window' => $bookable,
                ];
            })->values()->all();

            $usableCount = $areaSlots->filter(function (ParkingSlot $slot) use ($activeSessionSlotIds, $isImmediateWindow): bool {
                $st = strtolower((string) $slot->occupancy_status);
                if (! $slot->is_active || ! $slot->is_reservable || in_array($st, ['maintenance', 'disabled'], true)) {
                    return false;
                }
                if ($isImmediateWindow && ($st === 'occupied' || in_array((int) $slot->id, $activeSessionSlotIds, true))) {
                    return false;
                }

                return true;
            })->count();

            $capacityPool = $areaSlots->isNotEmpty() ? $usableCount : max(0, (int) $area->capacity);
            $overlappingInArea = $overlappingReservations->where('parking_area_id', $area->id)->count();
            $bookableCapacity = $areaActive ? max(0, $capacityPool - $overlappingInArea) : 0;

            return [
                'id' => $area->id,
                'code' => $area->code,
                'name' => $area->name,
                'vehicle_category' => $area->vehicle_category,
                'floor_label' => $area->floor_label,
                'zone_type' => $area->zone_type,
                'capacity' => (int) $area->capacity,
                'status' => $area->status,
                'bookable_capacity' => $bookableCapacity,
                'counts' => $areaStats,
                'slots' => $slotItems,
            ];
        })->values()->all();

        $windowBookableSlotsTotal = collect($areasPayload)->sum('bookable_capacity');

        return [
            'location_id' => $location->id,
            'location_code' => $location->code,
            'location_name' => $location->name,
            'location_status' => $location->status,
            'supports_reservation' => (bool) $location->supports_reservation,
            'window' => [
                'start_at' => $start->toIso8601String(),
                'end_at' => $end->toIso8601String(),
            ],
            'summary' => array_merge($baseSummary, [
                'window_bookable_slots' => (int) $windowBookableSlotsTotal,
            ]),
            'areas' => $areasPayload,
            'updated_at' => now()->toIso8601String(),
            'refresh_mode' => 'polling',
            'polling_interval_seconds' => (int) config('reservation.polling_interval_seconds', 15),
        ];
    }

    /**
     * Retrieve OpenStreetMap markers & availability metadata for Admin or Vendor portal/API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMapMarkersForActor(User $actor, array $filters = []): array
    {
        $query = ParkingDomainHelper::scopeQueryForActor(Location::query(), $actor, true)
            ->with(['vendor'])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices']);

        if (! empty($filters['vendor_id']) && $filters['vendor_id'] !== 'all' && ParkingDomainHelper::canManageAllLocations($actor)) {
            $query->where('vendor_id', (int) $filters['vendor_id']);
        }

        if (! empty($filters['province']) && $filters['province'] !== 'all') {
            $query->where('province', $filters['province']);
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', ParkingDomainHelper::normalizeLocationStatus((string) $filters['status']));
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('city', 'like', "%{$q}%")
                    ->orWhere('address', 'like', "%{$q}%");
            });
        }

        $vehicleCategory = $filters['vehicle_category'] ?? null;
        if ($vehicleCategory && $vehicleCategory !== 'all') {
            $normCat = ParkingDomainHelper::normalizeVehicleCategory((string) $vehicleCategory);
            $query->where(function ($sub) use ($normCat) {
                $sub->whereHas('parkingAreas', fn ($q) => $q->where('vehicle_category', $normCat))
                    ->orWhereHas('parkingSlots', fn ($q) => $q->where('vehicle_type', $normCat));
            });
        }

        $locations = $query->orderBy('name')->get();
        $availabilityByLoc = $this->getLocationAvailabilitySummary(
            $locations->pluck('id')->all(),
            $vehicleCategory
        );

        return $locations->map(function (Location $loc) use ($availabilityByLoc) {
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

            $hasCoords = $loc->hasValidCoordinates();

            return [
                'id' => $loc->id,
                'vendor_id' => $loc->vendor_id,
                'vendor_name' => $loc->vendor?->name ?? 'Unassigned Vendor',
                'vendor_code' => $loc->vendor?->code ?? '',
                'vendor_tier' => 'Enterprise Partner',
                'code' => $loc->code,
                'name' => $loc->name,
                'address' => $loc->address,
                'city' => $loc->city,
                'province' => $loc->province ?? '-',
                'postal_code' => $loc->postal_code,
                'facility_type' => $loc->facility_type ?? 'Commercial Mall',
                'status' => ParkingDomainHelper::locationAdminLabel($loc->status),
                'status_slug' => $loc->status,
                'status_note' => $loc->status_note ?: 'Telemetry synchronized.',
                'total_capacity' => (int) $loc->total_capacity,
                'areas_count' => (int) ($loc->parking_areas_count ?? 0),
                'gates_count' => (int) ($loc->parking_gates_count ?? 0),
                'cameras_count' => (int) ($loc->iot_devices_count ?? 0),
                'managed_slots' => $avail['managed_slots'],
                'available' => $avail['available_slots'],
                'occupied' => $avail['occupied_slots'],
                'reserved' => $avail['reserved_slots'],
                'maintenance' => $avail['maintenance_slots'],
                'disabled' => $avail['disabled_slots'],
                'occupancy_rate' => $avail['occupancy_rate'],
                'operating_hours' => $loc->operatingHoursLabel(),
                'contact_phone' => $loc->contact_phone ?? '-',
                'last_telemetry_at' => $loc->updated_at?->diffForHumans() ?? 'Synced',
                'created_at' => $loc->created_at?->toDateTimeString() ?? '-',
                'coordinates' => $hasCoords ? [
                    'lat' => (float) $loc->latitude,
                    'lng' => (float) $loc->longitude,
                ] : null,
            ];
        })->all();
    }
}
