<?php

namespace App\Services\Anpr;

use App\Enums\AnprProcessingStatus;
use App\Enums\AnprReviewStatus;
use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AnprCapture;
use App\Models\AnprRecognition;
use App\Models\DeviceLog;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Audit\AuditLogger;
use App\Services\IoT\GateCommandService;
use App\Services\Notification\EventCenterService;
use App\Services\Parking\ParkingSessionService;
use App\Services\Reservation\ReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AnprProcessingService
{
    public function __construct(
        protected AnprProviderManager $providerManager,
        protected PlateNormalizationService $normalizer,
        protected ParkingSessionService $sessionService,
        protected GateCommandService $commandService,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Process an ANPR capture image through provider engine, plate normalization, confidence policy,
     * registered vehicle/location checks, parking session creation, and Phase 7 gate control.
     *
     * @return array{
     *   capture: AnprCapture,
     *   recognition: AnprRecognition,
     *   session: ?ParkingSession,
     *   ticket: ?\App\Models\ParkingTicket,
     *   open_command: ?\App\Models\GateCommand,
     *   lcd_command: ?\App\Models\GateCommand
     * }
     */
    public function processCapture(AnprCapture $capture, array $hints = []): array
    {
        if ($capture->recognition()->exists() && $capture->processing_status !== AnprProcessingStatus::Pending) {
            $existingRec = $capture->recognition()->with(['parkingSession.ticket', 'gateEvent'])->first();

            return [
                'capture' => $capture,
                'recognition' => $existingRec,
                'session' => $existingRec?->parkingSession,
                'ticket' => $existingRec?->parkingSession?->ticket,
                'open_command' => null,
                'lcd_command' => null,
            ];
        }

        $capture->update(['processing_status' => AnprProcessingStatus::Processing]);

        $device = IoTDevice::withoutVendorScope()->findOrFail($capture->iot_device_id);
        $gate = $capture->gate_id ? ParkingGate::withoutVendorScope()->find($capture->gate_id) : null;
        $provider = $this->providerManager->driver($hints['provider'] ?? null);

        $startedNs = hrtime(true);

        try {
            $providerPayload = array_merge($hints, [
                'capture_uuid' => $capture->capture_uuid,
                'location_id' => $capture->location_id,
                'gate_id' => $capture->gate_id,
                'image_disk' => $capture->image_disk,
                'image_path' => $capture->image_path,
            ]);
            $result = $provider->analyzeCapture($providerPayload);
        } catch (Throwable $e) {
            $elapsedMs = (int) max(1, round((hrtime(true) - $startedNs) / 1_000_000));

            return $this->handleProviderFailure($capture, $device, $gate, $provider->providerName(), $provider->isSimulated(), $e->getMessage(), $elapsedMs);
        }

        $elapsedMs = (int) max(1, round((hrtime(true) - $startedNs) / 1_000_000));
        $normalized = $this->normalizer->normalize($result['plate_number'] ?? null);
        $confidence = $result['confidence_score'];

        $thresholds = config('anpr.confidence_thresholds.' . $provider->providerName())
            ?? config('anpr.confidence_thresholds.default', ['high' => 85.0, 'medium' => 65.0]);
        $highMin = (float) ($thresholds['high'] ?? 85.0);
        $medMin = (float) ($thresholds['medium'] ?? 65.0);

        $tier = match (true) {
            $normalized['normalized_plate'] === null || $confidence === null => 'low',
            $confidence >= $highMin && $normalized['pattern_valid'] => 'high',
            $confidence >= $medMin => 'medium',
            default => 'low',
        };

        $vehicle = $normalized['plate_key'] !== null
            ? Vehicle::where('plate_normalized', $normalized['plate_key'])->first()
            : null;

        $unregisteredPolicy = strtolower((string) config('anpr.unregistered_vehicle_policy', 'allow_guest'));
        $blockedUnregistered = $vehicle === null && in_array($unregisteredPolicy, ['manual_review', 'deny'], true);

        $canAutoVerify = $normalized['normalized_plate'] !== null
            && $normalized['pattern_valid']
            && $confidence !== null
            && $confidence >= $highMin
            && ! $blockedUnregistered;

        $processingStatus = $canAutoVerify ? AnprProcessingStatus::Completed : AnprProcessingStatus::NeedsReview;
        $reviewStatus = match (true) {
            $canAutoVerify => AnprReviewStatus::AutoVerified,
            $vehicle === null && $unregisteredPolicy === 'deny' => AnprReviewStatus::Rejected,
            default => AnprReviewStatus::PendingReview,
        };

        $eventType = match (true) {
            $normalized['normalized_plate'] === null => 'no_plate',
            ! $canAutoVerify => 'unreadable_plate',
            default => 'anpr_capture',
        };

        $now = now();
        $gateEvent = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'gate_id' => $gate?->id ?? $device->gate_id,
            'iot_device_id' => $device->id,
            'event_type' => $eventType,
            'plate_number' => $normalized['normalized_plate'],
            'confidence_score' => $confidence,
            'image_path' => $capture->image_path,
            'payload_json' => [
                'capture_uuid' => $capture->capture_uuid,
                'raw_plate' => $normalized['raw_plate'],
                'original_plate' => $normalized['raw_plate'],
                'plate_key' => $normalized['plate_key'],
                'pattern_valid' => $normalized['pattern_valid'],
                'provider' => $result['provider'],
                'simulated' => (bool) $result['simulated'],
                'vehicle_type' => $result['vehicle_type'] ?? 'car',
                'confidence_tier' => $tier,
                'review_status' => $canAutoVerify ? 'Verified' : 'Pending Review',
            ],
            'occurred_at' => $now,
        ]);

        $session = null;
        $ticket = null;
        $openCommand = null;
        $lcdCommand = null;
        $errorMessage = null;

        if ($canAutoVerify && $gate && in_array($gate->direction, ['entry', 'bidirectional'], true)) {
            $handledViaReservation = false;

            try {
                $reservationService = app(ReservationService::class);
                $matchedReservation = $reservationService->findConfirmedReservationForPlate(
                    (int) $capture->location_id,
                    (string) $normalized['plate_key'],
                    $now
                );

                if ($matchedReservation) {
                    try {
                        $checkIn = $reservationService->checkInReservation(null, $matchedReservation, [
                            'iot_device' => $device,
                            'entry_gate_id' => $gate->id,
                            'plate_number' => $normalized['normalized_plate'],
                            'entry_method' => 'anpr',
                            'anpr_raw_plate' => $normalized['raw_plate'],
                            'anpr_confidence' => $confidence,
                            'entry_image_path' => $capture->image_path,
                            'idempotency_key' => 'anpr-cap:' . $capture->capture_uuid,
                            'open_gate' => false,
                            'at' => $now,
                        ]);

                        $session = $checkIn['session'];
                        $ticket = $checkIn['ticket'];
                        $gateEvent->update(['parking_session_id' => $session->id]);
                        $handledViaReservation = true;

                        $openCommand = $this->commandService->issueCommand(
                            gate: $gate,
                            type: GateCommandType::OpenGate,
                            payload: [
                                'action' => 'open',
                                'direction' => 'entry',
                                'reservation_code' => $checkIn['reservation']->reservation_code,
                                'session_code' => $session->session_code,
                                'ticket_number' => $ticket->ticket_number,
                                'plate_number' => $session->plate_number,
                                'auto_close_delay_seconds' => (int) config('iot.gate_control.auto_close_delay_seconds', 5),
                            ],
                            targetDevice: $device,
                            session: $session,
                            source: 'anpr_reservation_checkin',
                            reason: "Verified ANPR reservation check-in for {$session->plate_number}",
                            idempotencyKey: 'anpr-open:' . $capture->capture_uuid
                        )['command'];

                        $lcdCommand = $this->commandService->issueCommand(
                            gate: $gate,
                            type: GateCommandType::DisplayMessage,
                            payload: [
                                'screen' => 'reservation_entry_granted',
                                'title' => 'NusaPark',
                                'gate_name' => $gate->name,
                                'plate_number' => $session->plate_number,
                                'reservation_code' => $checkIn['reservation']->reservation_code,
                                'line_1' => 'RESERVASI OK',
                                'line_2' => $session->plate_number,
                            ],
                            targetDevice: $device,
                            session: $session,
                            source: 'anpr_reservation_lcd',
                            reason: 'ANPR reservation entry granted'
                        )['command'];
                    } catch (DomainConflictException $resEx) {
                        $policy = strtolower((string) ($resEx->context['out_of_schedule_policy'] ?? config('reservation.out_of_schedule_policy', 'operator_review')));
                        if ($policy !== 'regular_parking') {
                            throw $resEx;
                        }
                    }
                }

                if (! $handledViaReservation) {
                    $entry = $this->sessionService->recordEntryForDevice($device, $gate, [
                        'idempotency_key' => 'anpr-cap:' . $capture->capture_uuid,
                        'plate_number' => $normalized['normalized_plate'],
                        'vehicle_id' => $vehicle?->id,
                        'vehicle_type' => $result['vehicle_type'] ?? ($vehicle?->type ?? 'car'),
                        'entry_method' => 'anpr',
                        'anpr_raw_plate' => $normalized['raw_plate'],
                        'anpr_confidence' => $confidence,
                        'entry_image_path' => $capture->image_path,
                        'parking_area_id' => $hints['parking_area_id'] ?? $gate->parking_area_id,
                        'parking_slot_id' => $hints['parking_slot_id'] ?? null,
                        'allow_guest' => $unregisteredPolicy === 'allow_guest' || $vehicle !== null,
                    ]);

                    $session = $entry['session'];
                    $ticket = $entry['ticket'];
                    $gateEvent->update(['parking_session_id' => $session->id]);

                    $openCommand = $this->commandService->issueCommand(
                        gate: $gate,
                        type: GateCommandType::OpenGate,
                        payload: [
                            'action' => 'open',
                            'direction' => 'entry',
                            'session_code' => $session->session_code,
                            'ticket_number' => $ticket->ticket_number,
                            'plate_number' => $session->plate_number,
                            'auto_close_delay_seconds' => (int) config('iot.gate_control.auto_close_delay_seconds', 5),
                        ],
                        targetDevice: $device,
                        session: $session,
                        source: 'anpr_auto_entry',
                        reason: "Verified ANPR entry for {$session->plate_number}",
                        idempotencyKey: 'anpr-open:' . $capture->capture_uuid
                    )['command'];

                    $lcdCommand = $this->commandService->issueCommand(
                        gate: $gate,
                        type: GateCommandType::DisplayMessage,
                        payload: [
                            'screen' => 'entry_granted',
                            'title' => 'NusaPark',
                            'gate_name' => $gate->name,
                            'plate_number' => $session->plate_number,
                            'ticket_number' => $ticket->ticket_number,
                            'line_1' => 'AKSES DITERIMA',
                            'line_2' => $session->plate_number,
                        ],
                        targetDevice: $device,
                        session: $session,
                        source: 'anpr_lcd',
                        reason: 'ANPR entry granted'
                    )['command'];
                }
            } catch (DomainConflictException | ValidationException $e) {
                $processingStatus = AnprProcessingStatus::NeedsReview;
                $reviewStatus = AnprReviewStatus::PendingReview;
                $errorMessage = $e->getMessage();

                $lcdCommand = $this->commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::DisplayMessage,
                    payload: [
                        'screen' => 'entry_denied',
                        'title' => 'NusaPark',
                        'gate_name' => $gate->name,
                        'line_1' => 'BUTUH VERIFIKASI',
                        'line_2' => 'SESI AKTIF / HOLD',
                    ],
                    targetDevice: $device,
                    source: 'anpr_conflict_hold',
                    reason: $errorMessage
                )['command'];
            }
        } elseif ($gate && ! $canAutoVerify) {
            $lcdCommand = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => 'entry_hold',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => 'BUTUH VERIFIKASI',
                    'line_2' => 'HUBUNGI OPERATOR',
                ],
                targetDevice: $device,
                source: 'anpr_manual_hold',
                reason: $blockedUnregistered ? 'Unregistered vehicle requires verification' : 'ANPR requires manual verification'
            )['command'];
        }

        $recognition = AnprRecognition::withoutVendorScope()->create([
            'recognition_uuid' => (string) Str::uuid(),
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'gate_id' => $gate?->id,
            'iot_device_id' => $device->id,
            'anpr_capture_id' => $capture->id,
            'gate_event_id' => $gateEvent->id,
            'parking_session_id' => $session?->id,
            'vehicle_id' => $vehicle?->id,
            'raw_plate' => $normalized['raw_plate'],
            'normalized_plate' => $normalized['normalized_plate'],
            'plate_key' => $normalized['plate_key'],
            'pattern_valid' => $normalized['pattern_valid'],
            'confidence_score' => $confidence,
            'confidence_tier' => $tier,
            'processing_status' => $processingStatus,
            'processing_time_ms' => $elapsedMs,
            'provider_name' => $result['provider'],
            'is_simulated' => (bool) $result['simulated'],
            'review_status' => $reviewStatus,
            'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 255) : null,
            'raw_result_json' => $result['raw_payload'] ?? [],
        ]);

        $capture->update(['processing_status' => $processingStatus]);

        return [
            'capture' => $capture->fresh(),
            'recognition' => $recognition->fresh(['capture', 'gateEvent', 'parkingSession', 'vehicle', 'location', 'gate', 'iotDevice']),
            'session' => $session,
            'ticket' => $ticket,
            'open_command' => $openCommand,
            'lcd_command' => $lcdCommand,
        ];
    }

    /**
     * Operator manual review: approve, correct (preserving raw_plate), or reject an ANPR recognition.
     *
     * @return array{recognition: AnprRecognition, session: ?ParkingSession, open_command: ?\App\Models\GateCommand}
     */
    public function reviewRecognition(User $actor, AnprRecognition $recognition, array $data): array
    {
        Gate::forUser($actor)->authorize('review', $recognition);

        return DB::transaction(function () use ($actor, $recognition, $data): array {
            $locked = AnprRecognition::withoutVendorScope()
                ->with(['capture', 'gateEvent', 'parkingSession', 'gate'])
                ->whereKey($recognition->id)
                ->lockForUpdate()
                ->firstOrFail();

            $action = strtolower(trim((string) $data['action']));
            $notes = trim((string) $data['review_notes']);
            $now = now();

            $oldValues = [
                'normalized_plate' => $locked->normalized_plate,
                'plate_key' => $locked->plate_key,
                'processing_status' => $locked->processing_status?->value,
                'review_status' => $locked->review_status?->value,
            ];

            $newNormalizedPlate = $locked->normalized_plate;
            $newPlateKey = $locked->plate_key;
            $newPatternValid = $locked->pattern_valid;
            $newVehicleId = $locked->vehicle_id;

            if ($action === 'correct') {
                $norm = $this->normalizer->normalize((string) ($data['corrected_plate'] ?? ''));
                if ($norm['normalized_plate'] === null || $norm['plate_key'] === null) {
                    throw ValidationException::withMessages(['corrected_plate' => ['Corrected plate number cannot be empty.']]);
                }
                $newNormalizedPlate = $norm['normalized_plate'];
                $newPlateKey = $norm['plate_key'];
                $newPatternValid = $norm['pattern_valid'];
                $newVehicleId = Vehicle::where('plate_normalized', $newPlateKey)->value('id');
            }

            $newReviewStatus = match ($action) {
                'correct' => AnprReviewStatus::Corrected,
                'reject' => AnprReviewStatus::Rejected,
                default => AnprReviewStatus::Approved,
            };

            $newProcessingStatus = $action === 'reject'
                ? AnprProcessingStatus::Failed
                : AnprProcessingStatus::Completed;

            // raw_plate stays strictly immutable
            $locked->update([
                'normalized_plate' => $newNormalizedPlate,
                'plate_key' => $newPlateKey,
                'pattern_valid' => $newPatternValid,
                'vehicle_id' => $newVehicleId,
                'processing_status' => $newProcessingStatus,
                'review_status' => $newReviewStatus,
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => $now,
                'review_notes' => $notes,
            ]);

            if ($locked->capture) {
                $locked->capture->update(['processing_status' => $newProcessingStatus]);
            }

            if ($locked->gateEvent) {
                $gePayload = is_array($locked->gateEvent->payload_json) ? $locked->gateEvent->payload_json : [];
                $gePayload['review_status'] = match ($newReviewStatus) {
                    AnprReviewStatus::Corrected => 'Manually Corrected',
                    AnprReviewStatus::Rejected => 'Flagged',
                    default => 'Verified',
                };
                $gePayload['review_reason'] = $notes;
                $gePayload['reviewed_by'] = $actor->name;
                $gePayload['reviewed_at'] = $now->toIso8601String();

                $locked->gateEvent->update([
                    'plate_number' => $newNormalizedPlate,
                    'payload_json' => $gePayload,
                ]);
            }

            $session = $locked->parkingSession;
            if ($action === 'correct' && $session && ! $session->status->isTerminal() && $newNormalizedPlate) {
                $session->update([
                    'plate_number' => $newNormalizedPlate,
                    'vehicle_id' => $newVehicleId ?? $session->vehicle_id,
                ]);
            }

            $openCommand = null;
            if (
                ! empty($data['trigger_entry'])
                && in_array($action, ['approve', 'correct'], true)
                && ! $session
                && $locked->gate
                && in_array($locked->gate->direction, ['entry', 'bidirectional'], true)
                && $newNormalizedPlate
                && Gate::forUser($actor)->allows('control', $locked->gate)
            ) {
                $device = IoTDevice::withoutVendorScope()->findOrFail($locked->iot_device_id);
                $entry = $this->sessionService->recordEntryForDevice($device, $locked->gate, [
                    'idempotency_key' => 'anpr-review-cap:' . ($locked->capture?->capture_uuid ?? $locked->recognition_uuid),
                    'plate_number' => $newNormalizedPlate,
                    'vehicle_id' => $newVehicleId,
                    'entry_method' => 'anpr',
                    'anpr_raw_plate' => $locked->raw_plate,
                    'anpr_confidence' => $locked->confidence_score,
                    'entry_image_path' => $locked->capture?->image_path,
                    'parking_area_id' => $locked->gate->parking_area_id,
                ]);
                $session = $entry['session'];
                $locked->update(['parking_session_id' => $session->id]);
                $locked->gateEvent?->update(['parking_session_id' => $session->id]);

                $openCommand = $this->commandService->issueCommand(
                    gate: $locked->gate,
                    type: GateCommandType::OpenGate,
                    payload: [
                        'action' => 'open',
                        'direction' => 'entry',
                        'session_code' => $session->session_code,
                        'plate_number' => $session->plate_number,
                    ],
                    targetDevice: $device,
                    actor: $actor,
                    session: $session,
                    source: 'anpr_manual_review',
                    reason: "Operator {$action} ANPR entry: {$notes}"
                )['command'];
            }

            $this->auditLogger->record(
                action: 'anpr_recognition.reviewed',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: [
                    'normalized_plate' => $locked->normalized_plate,
                    'plate_key' => $locked->plate_key,
                    'processing_status' => $locked->processing_status?->value,
                    'review_status' => $locked->review_status?->value,
                    'review_notes' => $notes,
                ],
                actor: $actor,
                vendorId: (int) $locked->vendor_id
            );

            return [
                'recognition' => $locked->fresh(['capture', 'gateEvent', 'parkingSession', 'vehicle', 'location', 'gate', 'iotDevice', 'reviewedByUser']),
                'session' => $session?->fresh(['ticket']),
                'open_command' => $openCommand,
            ];
        });
    }

    protected function handleProviderFailure(
        AnprCapture $capture,
        IoTDevice $device,
        ?ParkingGate $gate,
        string $providerName,
        bool $isSimulated,
        string $errorMessage,
        int $elapsedMs,
    ): array {
        $now = now();
        $gateEvent = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'gate_id' => $gate?->id ?? $device->gate_id,
            'iot_device_id' => $device->id,
            'event_type' => 'processing_failed',
            'image_path' => $capture->image_path,
            'payload_json' => [
                'capture_uuid' => $capture->capture_uuid,
                'provider' => $providerName,
                'simulated' => $isSimulated,
                'error' => $errorMessage,
                'review_status' => 'Pending Review',
            ],
            'occurred_at' => $now,
        ]);

        $recognition = AnprRecognition::withoutVendorScope()->create([
            'recognition_uuid' => (string) Str::uuid(),
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'gate_id' => $gate?->id,
            'iot_device_id' => $device->id,
            'anpr_capture_id' => $capture->id,
            'gate_event_id' => $gateEvent->id,
            'processing_status' => AnprProcessingStatus::Failed,
            'processing_time_ms' => $elapsedMs,
            'provider_name' => $providerName,
            'is_simulated' => $isSimulated,
            'review_status' => AnprReviewStatus::PendingReview,
            'error_message' => mb_substr($errorMessage, 0, 255),
        ]);

        $capture->update(['processing_status' => AnprProcessingStatus::Failed]);

        DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $gate?->id,
            'log_level' => 'error',
            'event_type' => 'anpr_processing_failed',
            'message' => "ANPR processing failed ({$providerName}): {$errorMessage}",
            'logged_at' => $now,
        ]);

        app(EventCenterService::class)->recordAndDispatch('ANPR_FAILED', 'anpr_processing', [
            'category' => 'vehicle',
            'priority' => 'warning',
            'vendor_id' => $capture->vendor_id,
            'location_id' => $capture->location_id,
            'iot_device_id' => $device->id,
            'related_type' => AnprCapture::class,
            'related_id' => (string) $capture->id,
            'dedupe_key' => 'anpr-failed:' . ($gate?->id ?? $device->id),
            'payload' => [
                'device_code' => $device->device_code,
                'location_name' => Location::withoutVendorScope()->whereKey($capture->location_id)->value('name') ?? 'Location',
                'provider' => $providerName,
                'message' => "ANPR recognition failed on {$device->device_code}: {$errorMessage}",
            ],
        ]);

        $lcdCommand = null;
        if ($gate) {
            $lcdCommand = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => 'entry_hold',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => 'BUTUH VERIFIKASI',
                    'line_2' => 'HUBUNGI OPERATOR',
                ],
                targetDevice: $device,
                source: 'anpr_failure_hold',
                reason: 'ANPR provider failure fallback to manual review'
            )['command'];
        }

        return [
            'capture' => $capture->fresh(),
            'recognition' => $recognition->fresh(['capture', 'gateEvent', 'location', 'gate', 'iotDevice']),
            'session' => null,
            'ticket' => null,
            'open_command' => null,
            'lcd_command' => $lcdCommand,
        ];
    }
}
