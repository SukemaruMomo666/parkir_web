<?php

namespace App\Services\Reservation;

use App\Enums\GateCommandType;
use App\Enums\ReservationStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AuditLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\IoT\GateCommandService;
use App\Services\Notification\EventCenterService;
use App\Services\Parking\LocationSearchService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingDomainHelper;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Parking\ParkingSessionService;
use App\Services\Payment\ParkingPaymentService;
use App\Support\Auth\RoleRegistry;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReservationService
{
    public function __construct(
        protected ParkingAvailabilityService $availabilityService,
        protected LocationSearchService $searchService,
        protected ParkingPricingEngine $pricingEngine,
        protected ParkingSessionService $sessionService,
        protected ReservationQrService $qrService,
        protected GateCommandService $commandService,
        protected ParkingPaymentService $paymentService,
    ) {}

    /**
     * Create a reservation supporting both specific_slot and area_capacity modes
     * under transactional row locking to prevent double booking.
     *
     * @return array{
     *   reservation: Reservation,
     *   payment: ?\App\Models\Payment,
     *   transaction: ?\App\Models\Transaction,
     *   idempotent_replay: bool
     * }
     */
    public function createReservation(User $actor, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Reservation::withoutVendorScope()
                ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'transactions.payments'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                Gate::forUser($actor)->authorize('view', $existing);
                $latestTx = $existing->transactions->sortByDesc('id')->first();
                $latestPayment = $latestTx?->payments?->sortByDesc('id')->first();

                return [
                    'reservation' => $existing,
                    'payment' => $latestPayment,
                    'transaction' => $latestTx,
                    'idempotent_replay' => true,
                ];
            }
        }

        Gate::forUser($actor)->authorize('create', Reservation::class);

        $location = Location::withoutVendorScope()->find((int) ($data['location_id'] ?? 0));
        if (! $location) {
            throw ValidationException::withMessages(['location_id' => ['Parking location not found.']]);
        }

        if ($location->status !== 'operational') {
            throw ValidationException::withMessages(['location_id' => ['Selected parking location is not currently operational.']]);
        }

        if (! $location->supports_reservation) {
            throw new DomainConflictException(
                'Online reservations are disabled at this parking location.',
                'RESERVATION_NOT_SUPPORTED'
            );
        }

        // Release any stale unpaid reservations first so released slots are reflected accurately
        $this->availabilityService->releaseExpiredReservations((int) $location->id);

        $created = DB::transaction(function () use ($actor, $location, $data, $idempotencyKey): Reservation {
            // 1. Resolve vehicle / plate ownership
            $vehicle = null;
            if (! empty($data['vehicle_id'])) {
                $vehicleQuery = Vehicle::query()->whereKey((int) $data['vehicle_id']);
                if (! $actor->isVendor() && ! $actor->isSuperAdmin()) {
                    $vehicleQuery->where('user_id', $actor->id);
                }
                $vehicle = $vehicleQuery->first();

                if (! $vehicle) {
                    throw ValidationException::withMessages(['vehicle_id' => ['Selected vehicle was not found or does not belong to you.']]);
                }
            }

            $rawPlate = $data['plate_number'] ?? $vehicle?->plate_number ?? '';
            $displayPlate = ParkingSessionService::formatPlateDisplay((string) $rawPlate);
            $normalizedPlateKey = ParkingSessionService::normalizePlateKey($displayPlate);

            if ($normalizedPlateKey === '') {
                throw ValidationException::withMessages(['plate_number' => ['Vehicle plate number is required.']]);
            }

            if (! $vehicle && ! empty($data['plate_number'])) {
                $vehicle = Vehicle::where('plate_normalized', $normalizedPlateKey)
                    ->when(! $actor->isVendor() && ! $actor->isSuperAdmin(), fn ($q) => $q->where('user_id', $actor->id))
                    ->first();
            }

            $vehicleCategory = ParkingDomainHelper::normalizeVehicleCategory(
                (string) ($data['vehicle_type'] ?? $vehicle?->vehicle_type ?? 'car')
            );

            $ownerUserId = (int) ($vehicle?->user_id ?? $data['user_id'] ?? $actor->id);

            // 2. Parse & validate reservation schedule + operational hours
            [$startUtc, $endUtc, $startLocal, $endLocal, $tz] = $this->resolveAndValidateSchedule($location, $data);

            // 3. Validate slot / area + availability + overlap with DB locks
            $slot = null;
            $area = null;
            $reservationType = ! empty($data['parking_slot_id']) ? 'specific_slot' : 'area_capacity';

            if ($reservationType === 'specific_slot') {
                $slot = ParkingSlot::withoutVendorScope()
                    ->where('id', (int) $data['parking_slot_id'])
                    ->where('location_id', $location->id)
                    ->lockForUpdate()
                    ->first();

                if (! $slot) {
                    throw ValidationException::withMessages(['parking_slot_id' => ['Parking slot does not belong to this location.']]);
                }

                $area = ParkingArea::withoutVendorScope()
                    ->where('id', $slot->parking_area_id)
                    ->lockForUpdate()
                    ->first();

                if (! $area || $area->status !== 'active') {
                    throw ValidationException::withMessages(['parking_area_id' => ['Selected parking area is inactive or under maintenance.']]);
                }

                if (! empty($data['parking_area_id']) && (int) $data['parking_area_id'] !== (int) $area->id) {
                    throw ValidationException::withMessages(['parking_slot_id' => ['Parking slot does not belong to the selected parking area.']]);
                }

                if (! $slot->is_active || ! $slot->is_reservable) {
                    throw new DomainConflictException(
                        "Parking slot '{$slot->slot_code}' is disabled or not open for reservations.",
                        'SLOT_NOT_RESERVABLE'
                    );
                }

                $slotStatus = strtolower((string) $slot->occupancy_status);
                if (in_array($slotStatus, ['maintenance', 'disabled'], true)) {
                    throw new DomainConflictException(
                        "Parking slot '{$slot->slot_code}' is currently {$slotStatus}.",
                        'SLOT_UNAVAILABLE'
                    );
                }

                if (strtolower((string) $slot->vehicle_type) !== $vehicleCategory) {
                    throw ValidationException::withMessages([
                        'vehicle_type' => ["Parking slot '{$slot->slot_code}' is designated for {$slot->vehicle_type} vehicles."],
                    ]);
                }

                $isImmediate = $startUtc->lte(now()->addMinutes(30));
                $hasActiveSessionOnSlot = ParkingSession::withoutVendorScope()
                    ->where('parking_slot_id', $slot->id)
                    ->whereIn('status', ['active', 'pending_entry', 'payment_pending', 'awaiting_payment', 'exit_authorized'])
                    ->exists();

                if ($slotStatus === 'occupied' || ($isImmediate && $hasActiveSessionOnSlot)) {
                    throw new DomainConflictException(
                        "Parking slot '{$slot->slot_code}' is currently occupied.",
                        'SLOT_OCCUPIED'
                    );
                }

                $slotOverlap = Reservation::withoutVendorScope()
                    ->where('parking_slot_id', $slot->id)
                    ->whereIn('status', ReservationStatus::activeHoldValues())
                    ->where('scheduled_start_at', '<', $endUtc)
                    ->where('scheduled_end_at', '>', $startUtc)
                    ->lockForUpdate()
                    ->exists();

                if ($slotOverlap) {
                    throw new DomainConflictException(
                        "Parking slot '{$slot->slot_code}' already has a reservation overlapping this schedule.",
                        'SLOT_TIME_CONFLICT'
                    );
                }
            } else {
                // Area capacity reservation mode (no specific slot chosen)
                $areaQuery = ParkingArea::withoutVendorScope()
                    ->where('location_id', $location->id)
                    ->where('status', 'active')
                    ->lockForUpdate();

                if (! empty($data['parking_area_id'])) {
                    $areaQuery->where('id', (int) $data['parking_area_id']);
                } else {
                    $areaQuery->orderByRaw('CASE WHEN vehicle_category = ? THEN 0 ELSE 1 END', [$vehicleCategory]);
                }

                $area = $areaQuery->first();

                if (! $area) {
                    throw ValidationException::withMessages(['parking_area_id' => ['No active parking area is available for this location.']]);
                }

                if (
                    strtolower((string) $area->vehicle_category) !== ''
                    && strtolower((string) $area->vehicle_category) !== $vehicleCategory
                    && ! empty($data['parking_area_id'])
                ) {
                    throw ValidationException::withMessages([
                        'vehicle_type' => ["Parking area '{$area->name}' only supports {$area->vehicle_category} vehicles."],
                    ]);
                }

                $areaSlots = ParkingSlot::withoutVendorScope()
                    ->where('parking_area_id', $area->id)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->get();

                $isImmediate = $startUtc->lte(now()->addMinutes(30));
                $activeSessionSlotIds = ParkingSession::withoutVendorScope()
                    ->where('location_id', $location->id)
                    ->whereIn('status', ['active', 'pending_entry', 'payment_pending', 'awaiting_payment', 'exit_authorized'])
                    ->whereNotNull('parking_slot_id')
                    ->pluck('parking_slot_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $usableCapacity = $areaSlots->isNotEmpty()
                    ? $areaSlots->filter(function (ParkingSlot $s) use ($isImmediate, $activeSessionSlotIds): bool {
                        $st = strtolower((string) $s->occupancy_status);
                        if (! $s->is_active || ! $s->is_reservable || in_array($st, ['maintenance', 'disabled'], true)) {
                            return false;
                        }
                        if ($isImmediate && ($st === 'occupied' || in_array((int) $s->id, $activeSessionSlotIds, true))) {
                            return false;
                        }

                        return true;
                    })->count()
                    : max(0, (int) $area->capacity);

                $overlappingAreaCount = Reservation::withoutVendorScope()
                    ->where('parking_area_id', $area->id)
                    ->whereIn('status', ReservationStatus::activeHoldValues())
                    ->where('scheduled_start_at', '<', $endUtc)
                    ->where('scheduled_end_at', '>', $startUtc)
                    ->lockForUpdate()
                    ->count();

                if (($usableCapacity - $overlappingAreaCount) <= 0) {
                    throw new DomainConflictException(
                        "Parking area '{$area->name}' has no remaining capacity for the selected schedule.",
                        'AREA_CAPACITY_FULL'
                    );
                }
            }

            // 4. Prevent overlapping reservation for the same vehicle at this location
            $vehicleConflicts = Reservation::withoutVendorScope()
                ->where('location_id', $location->id)
                ->whereIn('status', ReservationStatus::activeHoldValues())
                ->where('scheduled_start_at', '<', $endUtc)
                ->where('scheduled_end_at', '>', $startUtc)
                ->lockForUpdate()
                ->get();

            $duplicateVehicleBooking = $vehicleConflicts->first(
                fn (Reservation $r) => ParkingSessionService::normalizePlateKey($r->plate_number) === $normalizedPlateKey
            );

            if ($duplicateVehicleBooking) {
                throw new DomainConflictException(
                    "Vehicle '{$displayPlate}' already has an overlapping reservation ({$duplicateVehicleBooking->reservation_code}) at this location.",
                    'VEHICLE_RESERVATION_CONFLICT'
                );
            }

            // 5. Select pricing rate & calculate deterministic fee snapshot
            $rate = $this->pricingEngine->selectApplicableRate($location, $vehicleCategory, $area->id, $startLocal);
            if (! $rate) {
                throw ValidationException::withMessages([
                    'parking_rate_id' => ['No active parking rate is configured for this vehicle category at this location.'],
                ]);
            }

            $snapshot = array_merge($rate->toSnapshot(), ['timezone' => $tz]);
            $calc = $this->pricingEngine->calculateFromSnapshot($snapshot, $startLocal, $endLocal, $tz);
            $parkingFee = (int) $calc['calculated_fee'];
            $reservationFee = max(0, (int) ($rate->reservation_fee ?? 0));
            $totalAmount = $parkingFee + $reservationFee;

            $now = now();
            $timeoutMinutes = max(1, (int) ($location->reservationPolicy('payment_timeout_minutes', config('reservation.payment_timeout_minutes', 15))));
            $requiresPayment = $totalAmount > 0;
            $status = $requiresPayment ? ReservationStatus::AwaitingPayment : ReservationStatus::Confirmed;

            $qrToken = $this->qrService->generateSignedToken();
            $graceMinutes = max(0, (int) ($location->reservationPolicy('late_checkin_grace_minutes', config('reservation.late_checkin_grace_minutes', 30))));
            $qrExpiresAt = $endUtc->copy()->gt($startUtc->copy()->addMinutes($graceMinutes))
                ? $endUtc->copy()
                : $startUtc->copy()->addMinutes($graceMinutes);

            $reservation = Reservation::withoutVendorScope()->create([
                'reservation_code' => $this->generateUniqueCode(),
                'reservation_type' => $reservationType,
                'idempotency_key' => $idempotencyKey,
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'parking_area_id' => $area->id,
                'parking_slot_id' => $slot?->id,
                'user_id' => $ownerUserId,
                'vehicle_id' => $vehicle?->id,
                'parking_rate_id' => $rate->id,
                'plate_number' => $displayPlate,
                'vehicle_type' => $vehicleCategory,
                'scheduled_start_at' => $startUtc,
                'scheduled_end_at' => $endUtc,
                'parking_fee' => $parkingFee,
                'reservation_fee' => $reservationFee,
                'total_amount' => $totalAmount,
                'rate_snapshot_json' => $snapshot,
                'qr_checkin_code' => 'CHK-' . strtoupper(Str::random(10)),
                'qr_token' => $qrToken,
                'qr_payload' => $this->qrService->buildPayload($qrToken),
                'qr_expires_at' => $qrExpiresAt,
                'status' => $status,
                'payment_status' => $requiresPayment ? 'unpaid' : 'waived',
                'payment_expires_at' => $requiresPayment ? $now->copy()->addMinutes($timeoutMinutes) : null,
                'paid_at' => $requiresPayment ? null : $now,
                'metadata_json' => [
                    'created_by_user_id' => $actor->id,
                    'duration_minutes' => (int) $calc['duration_minutes'],
                    'rate_name' => $rate->name,
                ],
            ]);

            if ($slot && strtolower((string) $slot->occupancy_status) === 'available' && $startUtc->lte($now->copy()->addHours(24))) {
                $slot->update([
                    'occupancy_status' => 'reserved',
                    'last_status_changed_at' => $now,
                ]);
            }

            $this->writeAudit($actor, (int) $location->vendor_id, 'reservation.created', $reservation, null, [
                'reservation_code' => $reservation->reservation_code,
                'reservation_type' => $reservationType,
                'location_id' => $location->id,
                'parking_area_id' => $area->id,
                'parking_slot_id' => $slot?->id,
                'plate_number' => $displayPlate,
                'total_amount' => $totalAmount,
                'status' => $status->value,
            ]);

            app(EventCenterService::class)->recordAndDispatch('RESERVATION_CREATED', 'reservation', [
                'category' => 'reservation',
                'priority' => 'info',
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'related_type' => Reservation::class,
                'related_id' => (string) $reservation->id,
                'dedupe_key' => 'rsv-created:' . $reservation->id,
                'payload' => [
                    'driver_user_id' => $reservation->user_id,
                    'location_name' => $location->name,
                    'plate_number' => $reservation->plate_number,
                    'reference_code' => $reservation->reservation_code,
                    'reservation_code' => $reservation->reservation_code,
                    'total_amount' => (int) $reservation->total_amount,
                ],
            ]);

            return $reservation;
        });

        $payment = null;
        $transaction = null;
        if (! empty($data['initiate_payment']) && $created->total_amount > 0) {
            $payResult = $this->paymentService->initiateReservationPayment($actor, $created, [
                'payment_method_code' => $data['payment_method_code'] ?? 'qris',
                'gateway_provider' => $data['gateway_provider'] ?? 'sandbox',
            ]);
            $payment = $payResult['payment'];
            $transaction = $payResult['transaction'];
            $created = $payResult['reservation'];
        }

        return [
            'reservation' => $created->fresh(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'parkingRate', 'transactions.payments']),
            'payment' => $payment,
            'transaction' => $transaction,
            'idempotent_replay' => false,
        ];
    }

    /**
     * Cancel a reservation by driver (within cutoff) or authorized vendor operator.
     */
    public function cancelReservation(User $actor, Reservation $reservation, string $reason): Reservation
    {
        Gate::forUser($actor)->authorize('cancel', $reservation);

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['cancellation_reason' => ['Cancellation reason is required.']]);
        }

        return DB::transaction(function () use ($actor, $reservation, $cleanReason): Reservation {
            $locked = Reservation::withoutVendorScope()
                ->with(['location', 'parkingSlot'])
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ReservationStatus::Cancelled) {
                throw new DomainConflictException('This reservation has already been cancelled.', 'ALREADY_CANCELLED');
            }

            if ($locked->status === ReservationStatus::CheckedIn) {
                throw new DomainConflictException('Cannot cancel a reservation after vehicle has checked in.', 'ALREADY_CHECKED_IN');
            }

            if ($locked->status->isTerminal()) {
                throw new DomainConflictException("Cannot cancel reservation in '{$locked->status->value}' state.", 'RESERVATION_CLOSED');
            }

            $now = now();
            $isOperatorOverride = $actor->isSuperAdmin() || $actor->isVendor();
            $cutoffMinutes = max(0, (int) ($locked->location?->reservationPolicy('cancellation_cutoff_minutes', config('reservation.cancellation_cutoff_minutes', 60))));
            $cutoffAt = $locked->scheduled_start_at->copy()->subMinutes($cutoffMinutes);
            $withinDriverCutoff = $now->lte($cutoffAt);

            if (! $isOperatorOverride && ! $withinDriverCutoff) {
                throw new DomainConflictException(
                    "Driver cancellation is closed within {$cutoffMinutes} minutes before scheduled start.",
                    'CANCELLATION_CUTOFF_PASSED'
                );
            }

            $refundStatus = 'none';
            $refundAmount = 0;
            if ($locked->isPaid() && $locked->total_amount > 0) {
                $refundEligible = $withinDriverCutoff || $isOperatorOverride;
                $refundStatus = $refundEligible ? 'eligible' : 'not_eligible';
                $refundAmount = $refundEligible ? (int) $locked->total_amount : 0;
            }

            $oldValues = [
                'status' => $locked->status->value,
                'payment_status' => $locked->payment_status,
            ];

            $locked->update([
                'status' => ReservationStatus::Cancelled,
                'cancelled_at' => $now,
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => mb_substr($cleanReason, 0, 255),
                'refund_status' => $refundStatus,
                'refund_amount' => $refundAmount,
                'qr_cancelled_at' => $locked->qr_cancelled_at ?? $now,
            ]);

            if ($locked->parking_slot_id) {
                $this->availabilityService->releaseSlotIfUnused((int) $locked->parking_slot_id, $now);
            }

            $this->writeAudit($actor, (int) $locked->vendor_id, 'reservation.cancelled', $locked, $oldValues, [
                'status' => ReservationStatus::Cancelled->value,
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $cleanReason,
                'refund_status' => $refundStatus,
                'refund_amount' => $refundAmount,
            ]);

            app(EventCenterService::class)->recordAndDispatch('RESERVATION_CANCELLED', 'reservation', [
                'category' => 'reservation',
                'priority' => 'warning',
                'vendor_id' => $locked->vendor_id,
                'location_id' => $locked->location_id,
                'related_type' => Reservation::class,
                'related_id' => (string) $locked->id,
                'dedupe_key' => 'rsv-cancelled:' . $locked->id,
                'payload' => [
                    'driver_user_id' => $locked->user_id,
                    'location_name' => $locked->location?->name ?? 'Parking Location',
                    'plate_number' => $locked->plate_number,
                    'reference_code' => $locked->reservation_code,
                    'reservation_code' => $locked->reservation_code,
                    'refund_status' => $refundStatus,
                ],
            ]);

            return $locked->fresh(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'cancelledByUser']);
        });
    }

    /**
     * Check in a confirmed reservation via QR scan, ANPR match, or manual operator action,
     * creating a linked ParkingSession and optionally issuing an OPEN_GATE command.
     *
     * @return array{
     *   reservation: Reservation,
     *   session: ParkingSession,
     *   ticket: \App\Models\ParkingTicket,
     *   open_command: ?\App\Models\GateCommand
     * }
     */
    public function checkInReservation(?User $actor, Reservation $reservation, array $options = []): array
    {
        if ($actor !== null) {
            Gate::forUser($actor)->authorize('checkIn', $reservation);
        }

        return DB::transaction(function () use ($actor, $reservation, $options): array {
            $locked = Reservation::withoutVendorScope()
                ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle'])
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ReservationStatus::CheckedIn) {
                throw new DomainConflictException('This reservation has already checked in.', 'ALREADY_CHECKED_IN');
            }

            if ($locked->status->isTerminal()) {
                throw new DomainConflictException("Reservation is '{$locked->status->value}' and cannot check in.", 'RESERVATION_TERMINAL');
            }

            if ($locked->status !== ReservationStatus::Confirmed || ! $locked->isPaid()) {
                throw new DomainConflictException('Reservation must be confirmed and paid before check-in.', 'RESERVATION_NOT_CONFIRMED');
            }

            if ($locked->qr_used_at !== null || $locked->qr_cancelled_at !== null) {
                throw new DomainConflictException('Reservation QR ticket is no longer usable.', 'RESERVATION_QR_INVALID');
            }

            if (! empty($options['plate_number'])) {
                $incomingPlate = ParkingSessionService::normalizePlateKey((string) $options['plate_number']);
                $reservedPlate = ParkingSessionService::normalizePlateKey((string) $locked->plate_number);
                if ($incomingPlate !== '' && $incomingPlate !== $reservedPlate) {
                    throw new DomainConflictException(
                        "Vehicle plate '{$options['plate_number']}' does not match reserved plate '{$locked->plate_number}'.",
                        'VEHICLE_MISMATCH'
                    );
                }
            }

            $now = isset($options['at']) && $options['at'] instanceof CarbonInterface
                ? $options['at']
                : now();

            $location = $locked->location;
            $earlyMinutes = max(0, (int) ($location?->reservationPolicy('early_checkin_minutes', config('reservation.early_checkin_minutes', 30))));
            $lateGraceMinutes = max(0, (int) ($location?->reservationPolicy('late_checkin_grace_minutes', config('reservation.late_checkin_grace_minutes', 30))));
            $outOfSchedulePolicy = strtolower((string) ($location?->reservationPolicy('out_of_schedule_policy', config('reservation.out_of_schedule_policy', 'operator_review'))));

            $earliestAt = $locked->scheduled_start_at->copy()->subMinutes($earlyMinutes);
            $latestAt = $locked->scheduled_start_at->copy()->addMinutes($lateGraceMinutes);
            $forceOverride = ! empty($options['force_override']) && $actor !== null;

            if (! $forceOverride && $now->lt($earliestAt)) {
                throw new DomainConflictException(
                    "Arrival is earlier than allowed early check-in window ({$earlyMinutes} minutes before schedule).",
                    'CHECKIN_TOO_EARLY',
                    ['out_of_schedule_policy' => $outOfSchedulePolicy, 'earliest_checkin_at' => $earliestAt->toIso8601String()]
                );
            }

            if (! $forceOverride && $now->gt($latestAt)) {
                throw new DomainConflictException(
                    "Arrival exceeded the {$lateGraceMinutes}-minute late check-in grace period.",
                    'CHECKIN_GRACE_EXPIRED',
                    ['out_of_schedule_policy' => $outOfSchedulePolicy, 'latest_checkin_at' => $latestAt->toIso8601String()]
                );
            }

            $entryGate = null;
            if (! empty($options['entry_gate_id'])) {
                $entryGate = ParkingGate::withoutVendorScope()
                    ->where('id', (int) $options['entry_gate_id'])
                    ->where('location_id', $locked->location_id)
                    ->first();
            }

            /** @var ?IoTDevice $device */
            $device = $options['iot_device'] ?? null;

            $entryMethod = (string) ($options['entry_method'] ?? ($device ? 'qr_reservation' : 'operator_manual'));
            $entryData = [
                'idempotency_key' => $options['idempotency_key'] ?? ('rsv-checkin:' . $locked->reservation_code),
                'location_id' => $locked->location_id,
                'parking_area_id' => $locked->parking_area_id,
                'parking_slot_id' => $locked->parking_slot_id,
                'parking_rate_id' => $locked->parking_rate_id,
                'reservation_id' => $locked->id,
                'entry_gate_id' => $entryGate?->id,
                'vehicle_id' => $locked->vehicle_id,
                'plate_number' => $locked->plate_number,
                'vehicle_type' => $locked->vehicle_type,
                'entry_method' => $entryMethod,
                'anpr_raw_plate' => $options['anpr_raw_plate'] ?? null,
                'anpr_confidence' => $options['anpr_confidence'] ?? null,
                'entry_image_path' => $options['entry_image_path'] ?? null,
                'prepaid_discount_amount' => $locked->isPaid() ? (int) $locked->parking_fee : 0,
            ];

            $entryResult = $device && $entryGate
                ? $this->sessionService->recordEntryForDevice($device, $entryGate, $entryData)
                : $this->sessionService->recordEntry($actor ?? User::withoutVendorScope()->findOrFail($locked->user_id), $entryData);

            $session = $entryResult['session'];
            $ticket = $entryResult['ticket'];

            $locked->update([
                'status' => ReservationStatus::CheckedIn,
                'checked_in_at' => $now,
                'checked_in_by_user_id' => $actor?->id,
                'checked_in_method' => $entryMethod,
                'qr_used_at' => $now,
            ]);

            $openCommand = null;
            if ($entryGate && (($options['open_gate'] ?? true) === true)) {
                $openCommand = $this->commandService->issueCommand(
                    gate: $entryGate,
                    type: GateCommandType::OpenGate,
                    payload: [
                        'action' => 'open',
                        'direction' => 'entry',
                        'reservation_code' => $locked->reservation_code,
                        'session_code' => $session->session_code,
                        'ticket_number' => $ticket->ticket_number,
                        'plate_number' => $session->plate_number,
                        'auto_close_delay_seconds' => (int) config('iot.gate_control.auto_close_delay_seconds', 5),
                    ],
                    targetDevice: $device,
                    actor: $actor,
                    session: $session,
                    source: 'reservation_checkin',
                    reason: "Checked in reservation {$locked->reservation_code}",
                    idempotencyKey: 'rsv-open:' . $locked->reservation_code
                )['command'];
            }

            $this->writeAudit($actor, (int) $locked->vendor_id, 'reservation.checked_in', $locked, ['status' => ReservationStatus::Confirmed->value], [
                'status' => ReservationStatus::CheckedIn->value,
                'parking_session_id' => $session->id,
                'session_code' => $session->session_code,
                'checked_in_method' => $entryMethod,
                'force_override' => $forceOverride,
            ]);

            return [
                'reservation' => $locked->fresh(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'parkingSession.ticket']),
                'session' => $session,
                'ticket' => $ticket,
                'open_command' => $openCommand,
            ];
        });
    }

    /**
     * Find an active confirmed reservation matching a normalized plate at a location around arrival time.
     */
    public function findConfirmedReservationForPlate(int $locationId, string $normalizedPlateKey, ?CarbonInterface $at = null): ?Reservation
    {
        if ($normalizedPlateKey === '') {
            return null;
        }

        $ref = $at ?? now();

        return Reservation::withoutVendorScope()
            ->with(['location', 'parkingArea', 'parkingSlot'])
            ->where('location_id', $locationId)
            ->where('status', ReservationStatus::Confirmed->value)
            ->whereNull('checked_in_at')
            ->where('scheduled_end_at', '>', $ref->copy()->subHours(2))
            ->orderBy('scheduled_start_at')
            ->get()
            ->first(fn (Reservation $r) => ParkingSessionService::normalizePlateKey($r->plate_number) === $normalizedPlateKey);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: string}
     */
    private function resolveAndValidateSchedule(Location $location, array $data): array
    {
        $tz = $location->timezone ?: 'Asia/Jakarta';
        $nowUtc = now();
        $nowLocal = $nowUtc->copy()->setTimezone($tz);

        if (! empty($data['scheduled_start_at'])) {
            $startLocal = Carbon::parse((string) $data['scheduled_start_at'], $tz)->setTimezone($tz);
            if (! empty($data['scheduled_end_at'])) {
                $endLocal = Carbon::parse((string) $data['scheduled_end_at'], $tz)->setTimezone($tz);
            } else {
                $durationMinutes = isset($data['duration_minutes'])
                    ? (int) $data['duration_minutes']
                    : ((int) ($data['duration_hours'] ?? 2) * 60);
                $endLocal = $startLocal->copy()->addMinutes($durationMinutes);
            }
        } elseif (! empty($data['scheduled_date']) && ! empty($data['arrival_time'])) {
            $startLocal = Carbon::parse($data['scheduled_date'] . ' ' . $data['arrival_time'], $tz);
            $durationMinutes = isset($data['duration_minutes'])
                ? (int) $data['duration_minutes']
                : ((int) ($data['duration_hours'] ?? 2) * 60);
            $endLocal = $startLocal->copy()->addMinutes($durationMinutes);
        } else {
            throw ValidationException::withMessages([
                'scheduled_start_at' => ['Reservation start date and time are required.'],
            ]);
        }

        if ($endLocal->lte($startLocal)) {
            throw ValidationException::withMessages(['scheduled_end_at' => ['Reservation end time must be after start time.']]);
        }

        if ($startLocal->lt($nowLocal->copy()->subMinutes(5))) {
            throw ValidationException::withMessages(['scheduled_start_at' => ['Reservation start time cannot be in the past.']]);
        }

        $maxAdvanceDays = max(1, (int) ($location->reservationPolicy('max_advance_days', config('reservation.max_advance_days', 7))));
        if ($startLocal->gt($nowLocal->copy()->addDays($maxAdvanceDays))) {
            throw ValidationException::withMessages([
                'scheduled_start_at' => ["Reservations can only be booked up to {$maxAdvanceDays} days in advance."],
            ]);
        }

        $durationMinutes = (int) $startLocal->diffInMinutes($endLocal);
        $minDur = max(15, (int) config('reservation.min_duration_minutes', 60));
        $maxDur = max($minDur, (int) config('reservation.max_duration_minutes', 1440));
        if ($durationMinutes < $minDur || $durationMinutes > $maxDur) {
            throw ValidationException::withMessages([
                'duration_hours' => ["Reservation duration must be between {$minDur} and {$maxDur} minutes."],
            ]);
        }

        if (! $this->searchService->isOpenAt($location, $startLocal)) {
            throw ValidationException::withMessages([
                'scheduled_start_at' => ['Requested arrival time falls outside the location operational schedule.'],
            ]);
        }

        if (! $location->is_24_hours && ! $this->searchService->isOpenAt($location, $endLocal->copy()->subSecond())) {
            throw ValidationException::withMessages([
                'scheduled_end_at' => ['Requested end time falls outside the location operational closing hours.'],
            ]);
        }

        return [$startLocal->copy()->utc(), $endLocal->copy()->utc(), $startLocal, $endLocal, $tz];
    }

    private function generateUniqueCode(): string
    {
        do {
            $code = 'RSV-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (Reservation::withoutVendorScope()->where('reservation_code', $code)->exists());

        return $code;
    }

    private function writeAudit(
        ?User $actor,
        int $vendorId,
        string $action,
        Reservation $reservation,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        AuditLog::withoutVendorScope()->create([
            'vendor_id' => $vendorId,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor ? (RoleRegistry::normalizeRoleSlug($actor->role, $actor->account_type) ?? $actor->role) : null,
            'action' => $action,
            'auditable_type' => Reservation::class,
            'auditable_id' => $reservation->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }
}
