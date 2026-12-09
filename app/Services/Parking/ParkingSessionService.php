<?php

namespace App\Services\Parking;

use App\Enums\ParkingSessionStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AuditLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Notification\EventCenterService;
use App\Support\Auth\RoleRegistry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ParkingSessionService
{
    public function __construct(
        protected ParkingPricingEngine $pricingEngine,
        protected ParkingTicketService $ticketService,
    ) {}

    public static function normalizePlateKey(string $plate): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', trim($plate)));
    }

    public static function formatPlateDisplay(string $plate): string
    {
        return strtoupper((string) preg_replace('/\s+/', ' ', trim($plate)));
    }

    /**
     * Record vehicle entry into a parking location, issue a unique ticket,
     * capture an immutable tariff snapshot, and transition session to active.
     *
     * @return array{session: ParkingSession, ticket: \App\Models\ParkingTicket, idempotent_replay: bool}
     */
    public function recordEntry(User $actor, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'vehicle'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                Gate::forUser($actor)->authorize('view', $existing);

                return [
                    'session' => $existing,
                    'ticket' => $existing->ticket,
                    'idempotent_replay' => true,
                ];
            }
        }

        $location = Location::withoutVendorScope()->find($data['location_id'] ?? 0);
        if (! $location) {
            throw ValidationException::withMessages(['location_id' => ['Parking location not found.']]);
        }

        Gate::forUser($actor)->authorize('create', [ParkingSession::class, (int) $location->vendor_id]);

        if (! in_array($location->status, ['operational', 'active'], true)) {
            throw ValidationException::withMessages(['location_id' => ['Parking location is not currently operational.']]);
        }

        return $this->executeEntryTransaction($actor, $location, $data, $idempotencyKey);
    }

    /**
     * Record automated vehicle entry triggered by an authenticated IoT gate device.
     *
     * @return array{session: ParkingSession, ticket: \App\Models\ParkingTicket, idempotent_replay: bool}
     */
    public function recordEntryForDevice(IoTDevice $device, ParkingGate $entryGate, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'vehicle'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->vendor_id !== (int) $device->vendor_id || (int) $existing->location_id !== (int) $device->location_id) {
                    throw new DomainConflictException('Entry idempotency key belongs to another vendor or location.', 'IDEMPOTENCY_KEY_CONFLICT');
                }

                return [
                    'session' => $existing,
                    'ticket' => $existing->ticket,
                    'idempotent_replay' => true,
                ];
            }
        }

        $location = Location::withoutVendorScope()->findOrFail($entryGate->location_id);
        if (! in_array($location->status, ['operational', 'active'], true)) {
            throw ValidationException::withMessages(['location_id' => ['Parking location is not currently operational.']]);
        }

        $data['entry_gate_id'] = $entryGate->id;

        return $this->executeEntryTransaction(null, $location, $data, $idempotencyKey);
    }

    /**
     * Record self-service vehicle entry triggered by an authenticated driver (Mobile QR / Tap-to-Open).
     *
     * @return array{session: ParkingSession, ticket: \App\Models\ParkingTicket, idempotent_replay: bool}
     */
    public function recordDriverEntry(User $driver, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'vehicle'])
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->user_id !== (int) $driver->id) {
                    throw new DomainConflictException('Entry idempotency key belongs to another driver.', 'IDEMPOTENCY_KEY_CONFLICT');
                }

                return [
                    'session' => $existing,
                    'ticket' => $existing->ticket,
                    'idempotent_replay' => true,
                ];
            }
        }

        $location = Location::withoutVendorScope()->find($data['location_id'] ?? 0);
        if (! $location) {
            throw ValidationException::withMessages(['location_id' => ['Parking location not found.']]);
        }

        if (! in_array($location->status, ['operational', 'active'], true)) {
            throw ValidationException::withMessages(['location_id' => ['Parking location is not currently operational.']]);
        }

        if (! empty($data['vehicle_id'])) {
            $ownsVehicle = Vehicle::where('id', (int) $data['vehicle_id'])
                ->where('user_id', $driver->id)
                ->exists();

            if (! $ownsVehicle) {
                throw ValidationException::withMessages(['vehicle_id' => ['Selected vehicle does not belong to your account.']]);
            }
        }

        if (empty($data['entry_gate_id'])) {
            $defaultGate = ParkingGate::withoutVendorScope()
                ->where('location_id', $location->id)
                ->whereIn('operational_status', ['operational', 'open'])
                ->whereIn('direction', ['entry', 'bidirectional'])
                ->orderBy('id')
                ->first();

            if ($defaultGate) {
                $data['entry_gate_id'] = $defaultGate->id;
            }
        }

        $data['entry_method'] = $data['entry_method'] ?? 'qr';

        return $this->executeEntryTransaction($driver, $location, $data, $idempotencyKey);
    }

    /**
     * Authorize exit without marking completed yet (used when waiting for ESP32 sensor vehicle-passed confirmation).
     */
    public function authorizeExitForDevice(ParkingSession $session, ParkingGate $exitGate): ParkingSession
    {
        return DB::transaction(function () use ($session, $exitGate): ParkingSession {
            $locked = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'location', 'parkingSlot'])
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ParkingSessionStatus::Completed) {
                throw new DomainConflictException('Parking session has already exited and been completed.', 'SESSION_ALREADY_COMPLETED');
            }

            if ($locked->status === ParkingSessionStatus::Cancelled) {
                throw new DomainConflictException('Cancelled parking session cannot exit.', 'SESSION_CANCELLED');
            }

            $now = now();
            $calc = $this->pricingEngine->calculateFinal($locked, $now);
            $finalFee = (int) $calc['total_fee'];
            $isPaid = $locked->isPaid();

            if (! $isPaid && $finalFee > 0) {
                throw new DomainConflictException('Payment is required before authorizing exit gate opening.', 'PAYMENT_REQUIRED');
            }

            $locked->update([
                'duration_minutes' => $calc['duration_minutes'],
                'calculated_fee' => $isPaid ? $locked->calculated_fee : $calc['calculated_fee'],
                'total_fee' => $isPaid ? $locked->total_fee : $finalFee,
                'payment_status' => $isPaid ? $locked->payment_status : 'waived',
                'exit_gate_id' => $exitGate->id,
                'exit_authorized_at' => $locked->exit_authorized_at ?? $now,
                'status' => ParkingSessionStatus::ExitAuthorized,
            ]);

            $this->writeAuditLog(null, (int) $locked->vendor_id, 'parking_session.exit_authorized', $locked, null, [
                'session_code' => $locked->session_code,
                'exit_gate_id' => $exitGate->id,
                'total_fee' => $locked->total_fee,
                'payment_status' => $locked->payment_status,
            ]);

            if ($locked->user_id) {
                app(EventCenterService::class)->recordAndDispatch('EXIT_AUTHORIZED', 'parking_session', [
                    'category' => 'parking',
                    'priority' => 'success',
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'related_type' => ParkingSession::class,
                    'related_id' => (string) $locked->id,
                    'dedupe_key' => 'exit-auth:' . $locked->id,
                    'payload' => [
                        'driver_user_id' => $locked->user_id,
                        'location_name' => $locked->location?->name ?? 'Parking Location',
                        'plate_number' => $locked->plate_number,
                        'reference_code' => $locked->session_code,
                    ],
                ]);
            }

            return $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate']);
        });
    }

    /**
     * Finalize an exit-authorized parking session once ESP32 magnetic/track sensor confirms vehicle passed.
     */
    public function completeAuthorizedExitBySensor(ParkingSession $session, ParkingGate $exitGate, IoTDevice $device): ParkingSession
    {
        return DB::transaction(function () use ($session, $exitGate, $device): ParkingSession {
            $locked = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'parkingSlot'])
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ParkingSessionStatus::Completed) {
                return $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate']);
            }

            $now = now();
            $calc = $this->pricingEngine->calculateFinal($locked, $now);
            $finalFee = (int) $calc['total_fee'];
            if (! $locked->isPaid() && $finalFee > 0 && $locked->status !== ParkingSessionStatus::ExitAuthorized) {
                throw new DomainConflictException('Unpaid parking session cannot be completed by exit sensor.', 'PAYMENT_REQUIRED');
            }

            $locked->update([
                'exit_gate_id' => $exitGate->id,
                'exited_at' => $now,
                'status' => ParkingSessionStatus::Completed,
                'payment_status' => $locked->isPaid() ? $locked->payment_status : 'waived',
            ]);

            if ($locked->ticket && ! $locked->ticket->isUsed()) {
                $this->ticketService->markUsed($locked->ticket);
            }

            if ($locked->parking_slot_id) {
                $slot = ParkingSlot::withoutVendorScope()->whereKey($locked->parking_slot_id)->lockForUpdate()->first();
                if ($slot && $slot->occupancy_status === 'occupied') {
                    $slot->update([
                        'occupancy_status' => 'available',
                        'last_status_changed_at' => $now,
                    ]);
                }
            }

            if ($locked->reservation_id) {
                $res = Reservation::withoutVendorScope()->whereKey($locked->reservation_id)->lockForUpdate()->first();
                if ($res && $res->status === ReservationStatus::CheckedIn) {
                    $res->update([
                        'status' => ReservationStatus::Completed,
                        'completed_at' => $now,
                    ]);
                }
            }

            $this->writeAuditLog(null, (int) $locked->vendor_id, 'parking_session.exited_by_sensor', $locked, null, [
                'session_code' => $locked->session_code,
                'exit_gate_id' => $exitGate->id,
                'iot_device_code' => $device->device_code,
                'released_slot_id' => $locked->parking_slot_id,
            ]);

            app(EventCenterService::class)->recordAndDispatch('VEHICLE_EXITED', 'parking_session', [
                'category' => 'parking',
                'priority' => 'success',
                'vendor_id' => $locked->vendor_id,
                'location_id' => $locked->location_id,
                'iot_device_id' => $device->id,
                'related_type' => ParkingSession::class,
                'related_id' => (string) $locked->id,
                'dedupe_key' => 'session-exited:' . $locked->id,
                'payload' => [
                    'driver_user_id' => $locked->user_id,
                    'location_name' => $locked->location?->name ?? 'Parking Location',
                    'plate_number' => $locked->plate_number,
                    'reference_code' => $locked->session_code,
                    'total_fee' => (int) $locked->total_fee,
                ],
            ]);

            return $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate']);
        });
    }

    /**
     * @return array{session: ParkingSession, ticket: \App\Models\ParkingTicket, idempotent_replay: bool}
     */
    protected function executeEntryTransaction(?User $actor, Location $location, array $data, ?string $idempotencyKey): array
    {
        return DB::transaction(function () use ($actor, $data, $location, $idempotencyKey): array {
            $entryGate = null;
            if (! empty($data['entry_gate_id'])) {
                $entryGate = ParkingGate::withoutVendorScope()
                    ->where('id', $data['entry_gate_id'])
                    ->where('location_id', $location->id)
                    ->first();

                if (! $entryGate) {
                    throw ValidationException::withMessages(['entry_gate_id' => ['Entry gate does not belong to the selected location.']]);
                }

                if (! in_array($entryGate->operational_status, ['operational', 'open'], true)) {
                    throw ValidationException::withMessages(['entry_gate_id' => ['Selected entry gate is not operational.']]);
                }

                if (! in_array($entryGate->direction, ['entry', 'bidirectional'], true)) {
                    throw ValidationException::withMessages(['entry_gate_id' => ['Selected gate is not configured for vehicle entry.']]);
                }
            }

            $areaId = isset($data['parking_area_id']) ? (int) $data['parking_area_id'] : null;
            if ($areaId !== null) {
                $area = ParkingArea::withoutVendorScope()
                    ->where('id', $areaId)
                    ->where('location_id', $location->id)
                    ->first();

                if (! $area || ! in_array($area->status, ['active', 'operational'], true)) {
                    throw ValidationException::withMessages(['parking_area_id' => ['Selected parking area is invalid or inactive.']]);
                }
            } elseif ($entryGate && $entryGate->parking_area_id) {
                $areaId = (int) $entryGate->parking_area_id;
            }

            $reservation = null;
            $reservationId = null;
            if (! empty($data['reservation_id'])) {
                $reservation = Reservation::withoutVendorScope()
                    ->where('id', $data['reservation_id'])
                    ->where('location_id', $location->id)
                    ->first();
                if ($reservation) {
                    $reservationId = $reservation->id;
                }
            }

            $slot = null;
            if (! empty($data['parking_slot_id'])) {
                $slot = ParkingSlot::withoutVendorScope()
                    ->where('id', $data['parking_slot_id'])
                    ->where('location_id', $location->id)
                    ->lockForUpdate()
                    ->first();

                if (! $slot || ! $slot->is_active) {
                    throw ValidationException::withMessages(['parking_slot_id' => ['Parking slot does not exist or is inactive.']]);
                }

                if ($areaId !== null && (int) $slot->parking_area_id !== $areaId) {
                    throw ValidationException::withMessages(['parking_slot_id' => ['Parking slot does not belong to the selected area.']]);
                }

                $reservedForThisBooking = $slot->occupancy_status === 'reserved'
                    && $reservation !== null
                    && (int) $reservation->parking_slot_id === (int) $slot->id;

                if ($slot->occupancy_status !== 'available' && ! $reservedForThisBooking) {
                    throw new DomainConflictException(
                        "Parking slot '{$slot->slot_code}' is currently {$slot->occupancy_status}.",
                        'SLOT_UNAVAILABLE'
                    );
                }

                if ($areaId === null) {
                    $areaId = (int) $slot->parking_area_id;
                }
            }

            // Resolve vehicle / plate / guest ownership
            $vehicle = null;
            if (! empty($data['vehicle_id'])) {
                $vehicle = Vehicle::find($data['vehicle_id']);
                if (! $vehicle) {
                    throw ValidationException::withMessages(['vehicle_id' => ['Vehicle record not found.']]);
                }
            }

            $rawPlate = $data['plate_number'] ?? $vehicle?->plate_number ?? '';
            $displayPlate = self::formatPlateDisplay((string) $rawPlate);
            $normalizedKey = self::normalizePlateKey($displayPlate);

            if ($normalizedKey === '') {
                throw ValidationException::withMessages(['plate_number' => ['Vehicle plate number is required.']]);
            }

            if (! $vehicle) {
                $vehicle = Vehicle::whereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$normalizedKey])->first();
            }

            $allowGuest = array_key_exists('allow_guest', $data)
                ? (bool) $data['allow_guest']
                : (bool) config('payments.allow_guest_vehicles_default', true);

            if (! $vehicle && ! $allowGuest) {
                throw ValidationException::withMessages(['plate_number' => ['Guest vehicle entry is not permitted at this location.']]);
            }

            $vehicleType = strtolower(trim((string) ($data['vehicle_type'] ?? $vehicle?->vehicle_type ?? 'car')));

            // Enforce duplicate active session guard (inside lockForUpdate transaction)
            if (! config('payments.allow_duplicate_active_sessions', false)) {
                $openSessions = ParkingSession::withoutVendorScope()
                    ->where('location_id', $location->id)
                    ->whereIn('status', ParkingSessionStatus::activeValues())
                    ->lockForUpdate()
                    ->get();

                $duplicate = $openSessions->first(
                    fn (ParkingSession $s) => self::normalizePlateKey($s->plate_number) === $normalizedKey
                );

                if ($duplicate) {
                    throw new DomainConflictException(
                        "Vehicle '{$displayPlate}' already has an active parking session ({$duplicate->session_code}) at this location.",
                        'DUPLICATE_ACTIVE_SESSION',
                        ['existing_session_id' => $duplicate->id, 'existing_session_code' => $duplicate->session_code]
                    );
                }
            }

            $enteredAt = now();
            $rate = null;
            if (! empty($data['parking_rate_id'])) {
                $rate = ParkingRate::withoutVendorScope()
                    ->where('id', $data['parking_rate_id'])
                    ->where('location_id', $location->id)
                    ->where('is_active', true)
                    ->first();
            } else {
                $rate = $this->pricingEngine->selectApplicableRate($location, $vehicleType, $areaId, $enteredAt);
            }

            if (! $rate) {
                throw ValidationException::withMessages(['parking_rate_id' => ['No active parking rate is configured for this location.']]);
            }

            $entryMethod = strtolower(trim((string) ($data['entry_method'] ?? 'manual')));
            $prepaidDiscount = max(0, (int) ($data['prepaid_discount_amount'] ?? 0));
            $snapshot = array_merge($rate->toSnapshot(), [
                'timezone' => $location->timezone ?? 'Asia/Jakarta',
            ]);

            // Create as pending_entry then transition cleanly to active after ticket & slot allocation
            $session = ParkingSession::withoutVendorScope()->create([
                'session_code' => $this->generateUniqueSessionCode(),
                'idempotency_key' => $idempotencyKey,
                'vendor_id' => $location->vendor_id,
                'location_id' => $location->id,
                'parking_area_id' => $areaId,
                'parking_slot_id' => $slot?->id,
                'entry_gate_id' => $entryGate?->id,
                'user_id' => $vehicle?->user_id ?? $reservation?->user_id,
                'vehicle_id' => $vehicle?->id,
                'parking_rate_id' => $rate->id,
                'reservation_id' => $reservationId,
                'plate_number' => $displayPlate,
                'anpr_raw_plate' => $entryMethod === 'anpr' ? $displayPlate : ($data['anpr_raw_plate'] ?? null),
                'anpr_confidence' => isset($data['anpr_confidence']) ? (float) $data['anpr_confidence'] : null,
                'vehicle_type' => $vehicleType,
                'entry_method' => $entryMethod,
                'entry_image_path' => $data['entry_image_path'] ?? null,
                'entered_at' => $enteredAt,
                'duration_minutes' => 0,
                'rate_snapshot_json' => $snapshot,
                'calculated_fee' => 0,
                'discount_amount' => $prepaidDiscount,
                'total_fee' => 0,
                'status' => ParkingSessionStatus::PendingEntry,
                'payment_status' => 'unpaid',
            ]);

            if ($slot) {
                $slot->update([
                    'occupancy_status' => 'occupied',
                    'last_status_changed_at' => $enteredAt,
                ]);
            }

            $ticket = $this->ticketService->issueForSession($session);

            $session->update(['status' => ParkingSessionStatus::Active]);

            $this->writeAuditLog($actor, (int) $location->vendor_id, 'parking_session.entered', $session, null, [
                'session_code' => $session->session_code,
                'ticket_code' => $ticket->ticket_code,
                'plate_number' => $session->plate_number,
                'entry_method' => $session->entry_method,
                'anpr_confidence' => $session->anpr_confidence,
                'location_id' => $session->location_id,
                'parking_slot_id' => $session->parking_slot_id,
            ]);

            $session = $session->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'vehicle', 'parkingRate']);

            app(EventCenterService::class)->recordAndDispatch('VEHICLE_ENTERED', 'parking_session', [
                'category' => 'parking',
                'priority' => 'info',
                'vendor_id' => $session->vendor_id,
                'location_id' => $session->location_id,
                'related_type' => ParkingSession::class,
                'related_id' => (string) $session->id,
                'dedupe_key' => 'session-entered:' . $session->id,
                'payload' => [
                    'driver_user_id' => $session->user_id,
                    'location_name' => $location->name,
                    'plate_number' => $session->plate_number,
                    'reference_code' => $session->session_code,
                    'ticket_code' => $ticket->ticket_code,
                ],
            ]);

            return [
                'session' => $session,
                'ticket' => $ticket,
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Manual operator correction of recognized license plate (e.g., low-confidence ANPR misread).
     */
    public function correctPlate(User $actor, ParkingSession $session, string $newPlate, string $reason): ParkingSession
    {
        Gate::forUser($actor)->authorize('correctPlate', $session);

        $displayPlate = self::formatPlateDisplay($newPlate);
        $normalizedKey = self::normalizePlateKey($displayPlate);

        if ($normalizedKey === '') {
            throw ValidationException::withMessages(['plate_number' => ['Corrected plate number cannot be empty.']]);
        }

        return DB::transaction(function () use ($actor, $session, $displayPlate, $normalizedKey, $reason): ParkingSession {
            $locked = ParkingSession::withoutVendorScope()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw new DomainConflictException('Cannot correct plate on a closed parking session.', 'SESSION_CLOSED');
            }

            $oldPlate = $locked->plate_number;
            $matchedVehicle = Vehicle::whereRaw("REPLACE(UPPER(plate_number), ' ', '') = ?", [$normalizedKey])->first();

            $locked->update([
                'anpr_raw_plate' => $locked->anpr_raw_plate ?: $oldPlate,
                'plate_number' => $displayPlate,
                'vehicle_id' => $matchedVehicle?->id ?? $locked->vehicle_id,
                'user_id' => $matchedVehicle?->user_id ?? $locked->user_id,
                'plate_corrected_at' => now(),
                'plate_corrected_by' => $actor->id,
                'resolved_notes' => trim(($locked->resolved_notes ? $locked->resolved_notes . "\n" : '') . "Plate corrected ({$oldPlate} -> {$displayPlate}): {$reason}"),
            ]);

            $this->writeAuditLog($actor, (int) $locked->vendor_id, 'parking_session.plate_corrected', $locked, [
                'plate_number' => $oldPlate,
            ], [
                'plate_number' => $displayPlate,
                'anpr_raw_plate' => $locked->anpr_raw_plate,
                'reason' => $reason,
            ]);

            return $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'vehicle']);
        });
    }

    /**
     * Estimate current parking fee for an active session (does not mutate DB).
     */
    public function estimate(ParkingSession $session, ?CarbonInterface $asOf = null): array
    {
        $session->loadMissing('location');

        return $this->pricingEngine->estimate($session, $asOf);
    }

    /**
     * Calculate & persist authoritative fee onto an open session prior to payment/exit.
     */
    public function calculateFee(User $actor, ParkingSession $session, ?CarbonInterface $asOf = null): array
    {
        Gate::forUser($actor)->authorize('calculate', $session);

        return DB::transaction(function () use ($session, $asOf): array {
            $locked = ParkingSession::withoutVendorScope()
                ->with('location')
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw new DomainConflictException('Cannot recalculate a completed or cancelled parking session.', 'SESSION_CLOSED');
            }

            $calcTime = $asOf ?? now();
            $calc = $this->pricingEngine->calculateFinal($locked, $calcTime);

            if (! $locked->isPaid()) {
                $locked->update([
                    'duration_minutes' => $calc['duration_minutes'],
                    'calculated_fee' => $calc['calculated_fee'],
                    'total_fee' => $calc['total_fee'],
                ]);
            }

            return [
                'session' => $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'transactions']),
                'calculation' => $calc,
            ];
        });
    }

    /**
     * Process vehicle exit request using QR ticket token, session ID, or plate+location.
     * Backend authorizes exit ONLY if fee == 0 (within grace period) or payment is verified.
     * Does NOT perform physical hardware/servo actuation.
     *
     * @return array{
     *   exit_authorized: bool,
     *   completed: bool,
     *   payment_required: bool,
     *   idempotent_replay: bool,
     *   fee_due: int,
     *   calculation: array,
     *   session: ParkingSession
     * }
     */
    public function processExit(User $actor, array $data, ?ParkingSession $targetSession = null): array
    {
        $exitIdempotencyKey = isset($data['exit_idempotency_key']) && trim((string) $data['exit_idempotency_key']) !== ''
            ? trim((string) $data['exit_idempotency_key'])
            : null;

        if ($exitIdempotencyKey !== null) {
            $replayed = ParkingSession::withoutVendorScope()
                ->with(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'transactions'])
                ->where('exit_idempotency_key', $exitIdempotencyKey)
                ->first();

            if ($replayed) {
                Gate::forUser($actor)->authorize('exit', $replayed);
                $calc = $this->pricingEngine->calculateFinal($replayed, $replayed->exited_at ?? now());

                return [
                    'exit_authorized' => true,
                    'completed' => $replayed->status === ParkingSessionStatus::Completed,
                    'payment_required' => false,
                    'idempotent_replay' => true,
                    'fee_due' => 0,
                    'calculation' => $calc,
                    'session' => $replayed,
                ];
            }
        }

        // Resolve target session if not passed via route
        $ticketFromToken = null;
        if (! empty($data['ticket_token'])) {
            $validation = $this->ticketService->validateToken((string) $data['ticket_token'], $actor);
            if (! $validation['valid']) {
                throw ValidationException::withMessages(['ticket_token' => [$validation['message']]]);
            }
            $ticketFromToken = $validation['ticket'];
            $resolvedFromToken = $validation['session'];

            if ($targetSession && (int) $targetSession->id !== (int) $resolvedFromToken->id) {
                throw ValidationException::withMessages(['ticket_token' => ['Ticket QR token does not match this parking session.']]);
            }
            $targetSession = $resolvedFromToken;
        } elseif (! $targetSession && ! empty($data['plate_number']) && ! empty($data['location_id'])) {
            $normalizedKey = self::normalizePlateKey((string) $data['plate_number']);
            $targetSession = ParkingSession::withoutVendorScope()
                ->where('location_id', $data['location_id'])
                ->whereIn('status', ParkingSessionStatus::activeValues())
                ->get()
                ->first(fn (ParkingSession $s) => self::normalizePlateKey($s->plate_number) === $normalizedKey);
        }

        if (! $targetSession) {
            throw ValidationException::withMessages(['session' => ['Active parking session could not be located.']]);
        }

        Gate::forUser($actor)->authorize('exit', $targetSession);

        return DB::transaction(function () use ($actor, $data, $targetSession, $ticketFromToken, $exitIdempotencyKey): array {
            $locked = ParkingSession::withoutVendorScope()
                ->with(['location', 'ticket', 'parkingSlot'])
                ->whereKey($targetSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ParkingSessionStatus::Completed) {
                throw new DomainConflictException('Parking session has already exited and been completed.', 'SESSION_ALREADY_COMPLETED');
            }

            if ($locked->status === ParkingSessionStatus::Cancelled) {
                throw new DomainConflictException('Cancelled parking session cannot process exit.', 'SESSION_CANCELLED');
            }

            // Re-validate linked ticket unless already used
            $ticket = $ticketFromToken ?? $locked->ticket;
            if ($ticket && $ticket->isUsed()) {
                throw new DomainConflictException('Parking ticket has already been used.', 'TICKET_ALREADY_USED');
            }

            $exitGate = null;
            if (! empty($data['exit_gate_id'])) {
                $exitGate = ParkingGate::withoutVendorScope()
                    ->where('id', $data['exit_gate_id'])
                    ->where('location_id', $locked->location_id)
                    ->first();

                if (! $exitGate) {
                    throw ValidationException::withMessages(['exit_gate_id' => ['Exit gate does not belong to the session location.']]);
                }

                if (! in_array($exitGate->direction, ['exit', 'bidirectional'], true)) {
                    throw ValidationException::withMessages(['exit_gate_id' => ['Selected gate is not configured for vehicle exit.']]);
                }
            }

            $exitTime = now();
            $calc = $this->pricingEngine->calculateFinal($locked, $exitTime);
            $finalFee = (int) $calc['total_fee'];

            // Reconcile paid state vs extra overstay if paid earlier and expired
            $isPaid = $locked->isPaid();
            $feeDue = $isPaid ? 0 : $finalFee;

            if (! $isPaid && $finalFee > 0) {
                $locked->update([
                    'duration_minutes' => $calc['duration_minutes'],
                    'calculated_fee' => $calc['calculated_fee'],
                    'total_fee' => $finalFee,
                    'status' => ParkingSessionStatus::PaymentPending,
                    'payment_status' => 'unpaid',
                    'exit_gate_id' => $exitGate?->id ?? $locked->exit_gate_id,
                ]);

                $this->writeAuditLog($actor, (int) $locked->vendor_id, 'parking_session.exit_payment_required', $locked, null, [
                    'session_code' => $locked->session_code,
                    'fee_due' => $finalFee,
                    'duration_minutes' => $calc['duration_minutes'],
                ]);

                return [
                    'exit_authorized' => false,
                    'completed' => false,
                    'payment_required' => true,
                    'idempotent_replay' => false,
                    'fee_due' => $feeDue,
                    'calculation' => $calc,
                    'session' => $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'transactions']),
                ];
            }

            // Paid OR zero-fee (within grace period): authorize exit
            $confirmExit = array_key_exists('confirm_exit', $data) ? (bool) $data['confirm_exit'] : true;
            $paymentStatus = $isPaid ? $locked->payment_status : 'waived';

            $updatePayload = [
                'duration_minutes' => $calc['duration_minutes'],
                'calculated_fee' => $isPaid ? $locked->calculated_fee : $calc['calculated_fee'],
                'total_fee' => $isPaid ? $locked->total_fee : $finalFee,
                'payment_status' => $paymentStatus,
                'exit_gate_id' => $exitGate?->id ?? $locked->exit_gate_id,
                'exit_image_path' => $data['exit_image_path'] ?? $locked->exit_image_path,
                'exit_authorized_at' => $locked->exit_authorized_at ?? $exitTime,
                'status' => $confirmExit ? ParkingSessionStatus::Completed : ParkingSessionStatus::ExitAuthorized,
            ];

            if ($confirmExit) {
                $updatePayload['exited_at'] = $exitTime;
                $updatePayload['exit_idempotency_key'] = $exitIdempotencyKey;
            }

            $locked->update($updatePayload);

            if ($confirmExit) {
                if ($ticket && ! $ticket->isUsed()) {
                    $this->ticketService->markUsed($ticket);
                }

                if ($locked->parking_slot_id) {
                    $slot = ParkingSlot::withoutVendorScope()->whereKey($locked->parking_slot_id)->lockForUpdate()->first();
                    if ($slot && $slot->occupancy_status === 'occupied') {
                        $slot->update([
                            'occupancy_status' => 'available',
                            'last_status_changed_at' => $exitTime,
                        ]);
                    }
                }

                if ($locked->reservation_id) {
                    $res = Reservation::withoutVendorScope()->whereKey($locked->reservation_id)->lockForUpdate()->first();
                    if ($res && $res->status === ReservationStatus::CheckedIn) {
                        $res->update([
                            'status' => ReservationStatus::Completed,
                            'completed_at' => $exitTime,
                        ]);
                    }
                }
            }

            $this->writeAuditLog(
                $actor,
                (int) $locked->vendor_id,
                $confirmExit ? 'parking_session.exited' : 'parking_session.exit_authorized',
                $locked,
                null,
                [
                    'session_code' => $locked->session_code,
                    'total_fee' => $locked->total_fee,
                    'payment_status' => $locked->payment_status,
                    'released_slot_id' => $confirmExit ? $locked->parking_slot_id : null,
                ]
            );

            if ($confirmExit) {
                app(EventCenterService::class)->recordAndDispatch('VEHICLE_EXITED', 'parking_session', [
                    'category' => 'parking',
                    'priority' => 'success',
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'related_type' => ParkingSession::class,
                    'related_id' => (string) $locked->id,
                    'dedupe_key' => 'session-exited:' . $locked->id,
                    'payload' => [
                        'driver_user_id' => $locked->user_id,
                        'location_name' => $locked->location?->name ?? 'Parking Location',
                        'plate_number' => $locked->plate_number,
                        'reference_code' => $locked->session_code,
                        'total_fee' => (int) $locked->total_fee,
                    ],
                ]);
            }

            return [
                'exit_authorized' => true,
                'completed' => $confirmExit,
                'payment_required' => false,
                'idempotent_replay' => false,
                'fee_due' => 0,
                'calculation' => $calc,
                'session' => $locked->fresh(['ticket', 'location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'transactions', 'payments']),
            ];
        });
    }

    private function generateUniqueSessionCode(): string
    {
        do {
            $code = 'SES-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (ParkingSession::withoutVendorScope()->where('session_code', $code)->exists());

        return $code;
    }

    private function writeAuditLog(
        ?User $actor,
        int $vendorId,
        string $action,
        ParkingSession $session,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        AuditLog::withoutVendorScope()->create([
            'vendor_id' => $vendorId,
            'actor_user_id' => $actor?->id,
            'actor_role' => $actor ? (RoleRegistry::normalizeRoleSlug($actor->role, $actor->account_type) ?? $actor->role) : null,
            'action' => $action,
            'auditable_type' => ParkingSession::class,
            'auditable_id' => $session->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }
}
