<?php

namespace App\Services\IoT;

use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\DeviceLog;
use App\Models\GateCommand;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Services\Audit\AuditLogger;
use App\Services\IoT\Anpr\Contracts\AnprProviderInterface;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Parking\ParkingSessionService;
use App\Services\Parking\ParkingTicketService;
use App\Services\Payment\ParkingPaymentService;
use App\Services\Reservation\ReservationQrService;
use App\Services\Reservation\ReservationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GateControlService
{
    public function __construct(
        protected GateCommandService $commandService,
        protected AnprProviderInterface $anprProvider,
        protected ParkingSessionService $sessionService,
        protected ParkingTicketService $ticketService,
        protected ParkingPricingEngine $pricingEngine,
        protected ParkingPaymentService $paymentService,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Stage A (Entry): Vehicle approached & triggered sensor/camera capture.
     * Backend validates gate/device binding and logs event; optionally evaluates inline capture data.
     */
    public function handleVehicleDetected(IoTDevice $device, array $data): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($data['gate_id']) ? (int) $data['gate_id'] : null);
        $now = now();

        $gate->update([
            'vehicle_present' => true,
            'last_sensor_event_at' => $now,
            'last_activity_at' => $now,
            'camera_status' => $data['camera_status'] ?? $gate->camera_status ?? 'ready',
            'sensor_status' => $data['sensor_status'] ?? $gate->sensor_status ?? 'triggered',
        ]);

        $event = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $gate->vendor_id,
            'location_id' => $gate->location_id,
            'gate_id' => $gate->id,
            'iot_device_id' => $device->id,
            'event_type' => 'vehicle_detected',
            'image_path' => $data['image_path'] ?? null,
            'payload_json' => [
                'sensor_type' => $data['sensor_type'] ?? 'magnetic_sensor',
                'distance_cm' => $data['distance_cm'] ?? null,
                'capture_status' => $data['capture_status'] ?? 'captured',
                'simulated' => (bool) ($data['simulated'] ?? false),
            ],
            'occurred_at' => $now,
        ]);

        $displayCmd = $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::DisplayMessage,
            payload: [
                'screen' => 'vehicle_detected',
                'title' => 'NusaPark',
                'gate_name' => $gate->name,
                'line_1' => 'KENDARAAN TERDETEKSI',
                'line_2' => 'MEMPROSES VALIDASI...',
            ],
            targetDevice: $device,
            source: 'entry_flow',
            reason: 'Vehicle detection LCD prompt'
        )['command'];

        return [
            'gate' => $gate->fresh(),
            'event' => $event,
            'lcd_command' => $displayCmd,
            'decision' => 'awaiting_anpr_or_ticket',
        ];
    }

    /**
     * Stage B & C (Entry): Evaluate ANPR capture via adapter, create idempotent session + ticket + OPEN_GATE.
     */
    public function handleAnprResult(IoTDevice $device, array $data): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($data['gate_id']) ? (int) $data['gate_id'] : null);
        if (! in_array($gate->direction, ['entry', 'bidirectional'], true)) {
            throw ValidationException::withMessages(['gate_id' => ['Selected gate is not configured as an entry gate.']]);
        }

        $analysis = $this->anprProvider->analyzeCapture($data);
        $minConfidence = (float) config('iot.gate_control.anpr_min_confidence', 85.0);
        $now = now();

        $plate = $analysis['plate_number'];
        $confidence = $analysis['confidence_score'];
        $needsManualReview = $plate === null || $confidence === null || $confidence < $minConfidence;

        $eventType = match (true) {
            $plate === null => 'no_plate',
            $needsManualReview => 'unreadable_plate',
            default => 'anpr_capture',
        };

        $event = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $gate->vendor_id,
            'location_id' => $gate->location_id,
            'gate_id' => $gate->id,
            'iot_device_id' => $device->id,
            'event_type' => $eventType,
            'plate_number' => $plate,
            'confidence_score' => $confidence,
            'image_path' => $data['image_path'] ?? null,
            'payload_json' => [
                'provider' => $analysis['provider'],
                'simulated' => $analysis['simulated'],
                'vehicle_type' => $analysis['vehicle_type'],
                'review_status' => $needsManualReview ? 'Pending Review' : 'Verified',
                'min_confidence_threshold' => $minConfidence,
            ],
            'occurred_at' => $now,
        ]);

        if ($needsManualReview) {
            $holdCmd = $this->commandService->issueCommand(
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
                source: 'entry_anpr_hold',
                reason: 'Low confidence or unreadable ANPR result'
            )['command'];

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $gate->vendor_id,
                'location_id' => $gate->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $gate->id,
                'log_level' => 'warning',
                'event_type' => 'anpr_manual_review_required',
                'message' => "Entry held at [{$gate->code}]: ANPR plate [" . ($plate ?: 'NONE') . '] confidence [' . ($confidence ?? 'N/A') . "%] below {$minConfidence}%.",
                'logged_at' => $now,
            ]);

            return [
                'decision' => 'manual_review_required',
                'gate_opened' => false,
                'manual_review_required' => true,
                'anpr' => $analysis,
                'event' => $event,
                'session' => null,
                'ticket' => null,
                'open_command' => null,
                'lcd_command' => $holdCmd,
            ];
        }

        $entryIdem = ! empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;

        // Check confirmed reservation matching this plate at entry gate (Phase 9)
        $reservationService = app(ReservationService::class);
        $matchedReservation = $reservationService->findConfirmedReservationForPlate(
            (int) $gate->location_id,
            ParkingSessionService::normalizePlateKey($plate),
            $now
        );

        if ($matchedReservation) {
            try {
                $checkIn = $reservationService->checkInReservation(null, $matchedReservation, [
                    'iot_device' => $device,
                    'entry_gate_id' => $gate->id,
                    'plate_number' => $plate,
                    'entry_method' => 'anpr',
                    'anpr_raw_plate' => $plate,
                    'anpr_confidence' => $confidence,
                    'entry_image_path' => $data['image_path'] ?? null,
                    'idempotency_key' => $entryIdem,
                    'open_gate' => true,
                    'at' => $now,
                ]);

                $session = $checkIn['session'];
                $ticket = $checkIn['ticket'];
                $event->update(['parking_session_id' => $session->id]);

                $lcdResult = $this->commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::DisplayMessage,
                    payload: [
                        'screen' => 'reservation_entry_granted',
                        'title' => 'NusaPark',
                        'gate_name' => $gate->name,
                        'plate_number' => $session->plate_number,
                        'reservation_code' => $checkIn['reservation']->reservation_code,
                        'ticket_number' => $ticket->ticket_number,
                        'line_1' => 'RESERVASI OK',
                        'line_2' => $session->plate_number,
                    ],
                    targetDevice: $device,
                    session: $session,
                    source: 'reservation_anpr_lcd',
                    reason: 'Reservation ANPR entry granted'
                );

                return [
                    'decision' => 'reservation_checked_in',
                    'gate_opened' => true,
                    'idempotent_replay' => false,
                    'manual_review_required' => false,
                    'anpr' => $analysis,
                    'event' => $event->fresh(),
                    'reservation' => $checkIn['reservation'],
                    'session' => $session,
                    'ticket' => $ticket,
                    'open_command' => $checkIn['open_command'],
                    'lcd_command' => $lcdResult['command'],
                ];
            } catch (DomainConflictException $e) {
                $policy = strtolower((string) ($e->context['out_of_schedule_policy'] ?? config('reservation.out_of_schedule_policy', 'operator_review')));

                if ($policy === 'operator_review' && in_array($e->errorCode, ['CHECKIN_TOO_EARLY', 'CHECKIN_GRACE_EXPIRED'], true)) {
                    $holdCmd = $this->commandService->issueCommand(
                        gate: $gate,
                        type: GateCommandType::DisplayMessage,
                        payload: [
                            'screen' => 'reservation_out_of_schedule',
                            'title' => 'NusaPark',
                            'gate_name' => $gate->name,
                            'line_1' => 'LUAR JADWAL',
                            'line_2' => 'VERIFIKASI OPERATOR',
                        ],
                        targetDevice: $device,
                        source: 'reservation_schedule_hold',
                        reason: $e->getMessage()
                    )['command'];

                    return [
                        'decision' => 'manual_review_required',
                        'reason_code' => $e->errorCode,
                        'gate_opened' => false,
                        'manual_review_required' => true,
                        'anpr' => $analysis,
                        'event' => $event->fresh(),
                        'reservation' => $matchedReservation,
                        'session' => null,
                        'ticket' => null,
                        'open_command' => null,
                        'lcd_command' => $holdCmd,
                    ];
                }

                if ($policy !== 'regular_parking') {
                    throw $e;
                }
                // Otherwise fall through to regular walk-in parking session
            }
        }

        try {
            $entry = $this->sessionService->recordEntryForDevice($device, $gate, [
                'idempotency_key' => $entryIdem,
                'plate_number' => $plate,
                'vehicle_type' => $analysis['vehicle_type'],
                'entry_method' => 'anpr',
                'anpr_raw_plate' => $plate,
                'anpr_confidence' => $confidence,
                'entry_image_path' => $data['image_path'] ?? null,
                'parking_area_id' => $data['parking_area_id'] ?? $gate->parking_area_id,
                'parking_slot_id' => $data['parking_slot_id'] ?? null,
            ]);
        } catch (DomainConflictException | ValidationException $e) {
            $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => 'entry_denied',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => 'AKSES DITOLAK',
                    'line_2' => mb_substr($e->getMessage(), 0, 32),
                ],
                targetDevice: $device,
                source: 'entry_denied',
                reason: $e->getMessage()
            );

            throw $e;
        }

        $session = $entry['session'];
        $ticket = $entry['ticket'];
        $event->update(['parking_session_id' => $session->id]);

        $openResult = $this->commandService->issueCommand(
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
            source: 'entry_anpr_verified',
            reason: "Authorized entry for {$session->plate_number}",
            idempotencyKey: $entryIdem ? "cmd-open:{$entryIdem}" : null
        );

        $lcdResult = $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::DisplayMessage,
            payload: [
                'screen' => 'entry_granted',
                'title' => 'NusaPark',
                'gate_name' => $gate->name,
                'plate_number' => $session->plate_number,
                'ticket_number' => $ticket->ticket_number,
                'qr_payload' => $ticket->qr_payload,
                'line_1' => 'AKSES DITERIMA',
                'line_2' => $session->plate_number,
            ],
            targetDevice: $device,
            session: $session,
            source: 'entry_lcd',
            reason: 'Entry access granted display'
        );

        return [
            'decision' => 'access_granted',
            'gate_opened' => true,
            'idempotent_replay' => $entry['idempotent_replay'],
            'manual_review_required' => false,
            'anpr' => $analysis,
            'event' => $event->fresh(),
            'session' => $session,
            'ticket' => $ticket,
            'open_command' => $openResult['command'],
            'lcd_command' => $lcdResult['command'],
        ];
    }

    /**
     * Stage A, B, C (Exit): Scan QR ticket, compute fee, issue authentic payment QR if unpaid OR authorize exit + OPEN_GATE if paid/grace.
     */
    public function handleExitTicketScan(IoTDevice $device, array $data): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($data['gate_id']) ? (int) $data['gate_id'] : null);
        if (! in_array($gate->direction, ['exit', 'bidirectional'], true)) {
            throw ValidationException::withMessages(['gate_id' => ['Selected gate is not configured as an exit gate.']]);
        }

        $qrToken = (string) $data['qr_token'];
        $commService = app(IoTCommunicationService::class);
        $validation = $commService->validateQrScan($device, $qrToken);

        if (! $validation['valid'] || ! $validation['session']) {
            $denyCmd = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => 'exit_denied',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => 'TIKET TIDAK VALID',
                    'line_2' => $validation['reason_code'],
                ],
                targetDevice: $device,
                source: 'exit_qr_invalid',
                reason: $validation['message']
            )['command'];

            return [
                'valid' => false,
                'decision' => 'ticket_invalid',
                'reason_code' => $validation['reason_code'],
                'message' => $validation['message'],
                'gate_opened' => false,
                'payment_required' => false,
                'session' => null,
                'payment' => null,
                'command' => $denyCmd,
            ];
        }

        /** @var ParkingSession $session */
        $session = $validation['session'];
        $now = now();
        $calc = $this->pricingEngine->calculateFinal($session, $now);
        $finalFee = (int) $calc['total_fee'];
        $isPaid = $session->isPaid();

        if (! $isPaid && $finalFee > 0) {
            $payResult = $this->paymentService->initiatePaymentForDevice(
                $session,
                $gate,
                $data['payment_method_code'] ?? 'qris'
            );
            $payment = $payResult['payment'];
            $updatedSession = $payResult['session'];

            $qrCmd = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayPaymentQr,
                payload: [
                    'screen' => 'payment_qr',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'ticket_number' => $updatedSession->ticket?->ticket_number,
                    'duration_minutes' => $updatedSession->duration_minutes,
                    'amount_idr' => (int) $payment->amount,
                    'payment_status' => 'pending',
                    'payment_reference' => $payment->payment_reference,
                    'qr_payload' => $payment->qr_payload,
                    'expires_at' => $payment->expires_at?->toIso8601String(),
                    'line_1' => 'SCAN QRIS',
                    'line_2' => 'Rp ' . number_format((int) $payment->amount, 0, ',', '.'),
                ],
                targetDevice: $device,
                session: $updatedSession,
                source: 'exit_payment_required',
                reason: "Awaiting payment verification for {$updatedSession->session_code}",
                ttlSeconds: max(60, (int) config('payments.payment_expiry_minutes', 15) * 60)
            )['command'];

            return [
                'valid' => true,
                'decision' => 'payment_required',
                'reason_code' => 'PAYMENT_REQUIRED',
                'message' => 'Payment required before exit gate can open.',
                'gate_opened' => false,
                'payment_required' => true,
                'calculation' => $calc,
                'session' => $updatedSession,
                'payment' => $payment,
                'command' => $qrCmd,
            ];
        }

        // Paid or free grace period: authorize exit and issue OPEN_GATE (DO NOT close session yet until sensor passed!)
        $authorizedSession = $this->sessionService->authorizeExitForDevice($session, $gate);

        $openCmd = $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::OpenGate,
            payload: [
                'action' => 'open',
                'direction' => 'exit',
                'session_code' => $authorizedSession->session_code,
                'ticket_number' => $authorizedSession->ticket?->ticket_number,
                'payment_status' => $authorizedSession->payment_status,
                'auto_close_delay_seconds' => (int) config('iot.gate_control.auto_close_delay_seconds', 5),
            ],
            targetDevice: $device,
            session: $authorizedSession,
            source: 'exit_authorized',
            reason: "Authorized exit for {$authorizedSession->session_code}"
        )['command'];

        $lcdCmd = $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::DisplayMessage,
            payload: [
                'screen' => 'exit_granted',
                'title' => 'NusaPark',
                'gate_name' => $gate->name,
                'ticket_number' => $authorizedSession->ticket?->ticket_number,
                'duration_minutes' => $authorizedSession->duration_minutes,
                'amount_idr' => (int) $authorizedSession->total_fee,
                'payment_status' => $authorizedSession->payment_status,
                'line_1' => 'TERIMA KASIH',
                'line_2' => 'SILAKAN KELUAR',
            ],
            targetDevice: $device,
            session: $authorizedSession,
            source: 'exit_lcd',
            reason: 'Exit access granted display'
        )['command'];

        return [
            'valid' => true,
            'decision' => 'exit_authorized',
            'reason_code' => 'EXIT_AUTHORIZED',
            'message' => 'Payment verified; gate opening authorized pending vehicle passage.',
            'gate_opened' => true,
            'payment_required' => false,
            'calculation' => $calc,
            'session' => $authorizedSession,
            'payment' => null,
            'command' => $openCmd,
            'lcd_command' => $lcdCmd,
        ];
    }

    /**
     * Triggered automatically after a payment webhook cryptographically verifies settlement.
     */
    public function onPaymentSettledForSession(ParkingSession $session): ?GateCommand
    {
        if (! $session->exit_gate_id) {
            return null;
        }

        $gate = ParkingGate::withoutVendorScope()->find($session->exit_gate_id);
        if (! $gate) {
            return null;
        }

        $openCmd = $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::OpenGate,
            payload: [
                'action' => 'open',
                'direction' => 'exit',
                'session_code' => $session->session_code,
                'ticket_number' => $session->ticket?->ticket_number,
                'payment_status' => 'paid',
                'auto_close_delay_seconds' => (int) config('iot.gate_control.auto_close_delay_seconds', 5),
            ],
            session: $session,
            source: 'payment_webhook_verified',
            reason: "Payment settled via webhook for {$session->session_code}"
        )['command'];

        $this->commandService->issueCommand(
            gate: $gate,
            type: GateCommandType::DisplayMessage,
            payload: [
                'screen' => 'exit_granted',
                'title' => 'NusaPark',
                'gate_name' => $gate->name,
                'ticket_number' => $session->ticket?->ticket_number,
                'duration_minutes' => $session->duration_minutes,
                'amount_idr' => (int) $session->total_fee,
                'payment_status' => 'paid',
                'line_1' => 'LUNAS - TERIMA KASIH',
                'line_2' => 'SILAKAN KELUAR',
            ],
            session: $session,
            source: 'payment_webhook_lcd',
            reason: 'Payment settled LCD confirmation'
        );

        return $openCmd;
    }

    /**
     * Stage E (Entry) & Stage D (Exit): Process magnetic/track sensor events, protect vehicle under arm, and finalize exit.
     */
    public function handleSensorEvent(IoTDevice $device, array $data): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($data['gate_id']) ? (int) $data['gate_id'] : null);
        $eventType = strtolower(trim((string) ($data['event_type'] ?? '')));
        $vehiclePresent = array_key_exists('vehicle_present', $data)
            ? (bool) $data['vehicle_present']
            : in_array($eventType, ['vehicle_arrived', 'vehicle_present', 'loop_triggered'], true);

        $now = now();
        $gate->update([
            'vehicle_present' => $vehiclePresent,
            'last_sensor_event_at' => $now,
            'last_activity_at' => $now,
            'sensor_status' => $eventType === 'sensor_timeout_recovery' ? 'timeout_recovery' : ($vehiclePresent ? 'triggered' : 'clear'),
        ]);

        $completedSession = null;
        $closeCommand = null;

        $session = null;
        if (! empty($data['parking_session_id'])) {
            $session = ParkingSession::withoutVendorScope()
                ->where('id', (int) $data['parking_session_id'])
                ->where('location_id', $gate->location_id)
                ->first();
        }

        if ($eventType === 'vehicle_passed') {
            if (! $session) {
                // Match latest exit-authorized session at this gate
                $session = ParkingSession::withoutVendorScope()
                    ->where('exit_gate_id', $gate->id)
                    ->where('status', ParkingSessionStatus::ExitAuthorized->value)
                    ->latest('exit_authorized_at')
                    ->first();
            }

            if ($session && $session->status === ParkingSessionStatus::ExitAuthorized) {
                $completedSession = $this->sessionService->completeAuthorizedExitBySensor($session, $gate, $device);
            }

            if (! $vehiclePresent) {
                $closeCommand = $this->commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::CloseGate,
                    payload: [
                        'action' => 'close',
                        'trigger' => 'vehicle_passed',
                        'vehicle_present' => false,
                    ],
                    targetDevice: $device,
                    session: $completedSession ?? $session,
                    source: 'sensor_vehicle_passed',
                    reason: 'Vehicle passed gate; safe to close barrier'
                )['command'];

                $this->commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::DisplayMessage,
                    payload: $this->idleLcdPayload($gate),
                    targetDevice: $device,
                    source: 'sensor_idle_reset',
                    reason: 'Reset LCD to idle after vehicle passage'
                );
            }
        } elseif ($eventType === 'sensor_timeout_recovery') {
            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $gate->vendor_id,
                'location_id' => $gate->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $gate->id,
                'log_level' => 'warning',
                'event_type' => 'sensor_timeout_recovery',
                'message' => "Sensor timeout at gate [{$gate->code}]; safety state preserved (vehicle_present=" . ($vehiclePresent ? 'true' : 'false') . ').',
                'logged_at' => $now,
            ]);
        }

        $gateEvent = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $gate->vendor_id,
            'location_id' => $gate->location_id,
            'gate_id' => $gate->id,
            'iot_device_id' => $device->id,
            'parking_session_id' => $completedSession?->id ?? $session?->id,
            'event_type' => $eventType,
            'payload_json' => [
                'vehicle_present' => $vehiclePresent,
                'sensor_type' => $data['sensor_type'] ?? 'magnetic_sensor',
            ],
            'occurred_at' => $now,
        ]);

        return [
            'gate' => $gate->fresh(),
            'event' => $gateEvent,
            'completed_session' => $completedSession,
            'close_command' => $closeCommand,
        ];
    }

    public function getGateStatus(IoTDevice $device, int $gateId): array
    {
        $gate = $this->resolveAuthorizedGate($device, $gateId);
        $gate->loadMissing(['latestCommand', 'location']);

        return [
            'gate' => [
                'id' => $gate->id,
                'code' => $gate->code,
                'name' => $gate->name,
                'direction' => $gate->direction,
                'operational_status' => $gate->operational_status,
                'connection_status' => $device->computedConnectionStatus()->value,
                'barrier_state' => $gate->barrier_state ?? 'closed',
                'vehicle_present' => (bool) $gate->vehicle_present,
                'servo_status' => $gate->servo_status ?? 'closed',
                'sensor_status' => $gate->sensor_status ?? 'clear',
                'camera_status' => $gate->camera_status ?? 'ready',
                'qr_scanner_status' => $gate->qr_scanner_status ?? 'ready',
                'lcd_status' => $gate->lcd_status ?? 'ready',
                'last_sensor_event_at' => $gate->last_sensor_event_at?->toIso8601String(),
                'last_activity_at' => $gate->last_activity_at?->toIso8601String(),
            ],
            'idle_lcd_payload' => $this->idleLcdPayload($gate),
            'latest_command' => $gate->latestCommand ? [
                'id' => $gate->latestCommand->id,
                'command_uuid' => $gate->latestCommand->command_uuid,
                'command_type' => $gate->latestCommand->command_type,
                'status' => $gate->latestCommand->status?->value ?? $gate->latestCommand->status,
                'issued_at' => $gate->latestCommand->issued_at?->toIso8601String(),
                'executed_at' => $gate->latestCommand->executed_at?->toIso8601String(),
            ] : null,
            'server_time' => now()->toIso8601String(),
        ];
    }

    protected function resolveAuthorizedGate(IoTDevice $device, ?int $requestedGateId): ParkingGate
    {
        $gateId = $requestedGateId ?: $device->gate_id;
        if (! $gateId) {
            throw ValidationException::withMessages(['gate_id' => ['No parking gate is linked to this IoT device.']]);
        }

        $gate = ParkingGate::withoutVendorScope()->find($gateId);
        if (! $gate) {
            throw ValidationException::withMessages(['gate_id' => ['Referenced parking gate not found.']]);
        }

        if ((int) $gate->vendor_id !== (int) $device->vendor_id || (int) $gate->location_id !== (int) $device->location_id) {
            throw new AuthorizationException('Forbidden: Device is not authorized to control or report for this parking gate.');
        }

        if ($device->gate_id !== null && (int) $device->gate_id !== (int) $gate->id) {
            throw new AuthorizationException('Forbidden: Device is strictly bound to another gate ID.');
        }

        return $gate;
    }

    /**
     * Entry Gate: Validate reservation QR token, check schedule/vehicle, check-in & issue OPEN_GATE.
     */
    public function handleReservationQrScan(IoTDevice $device, array $data): array
    {
        $gate = $this->resolveAuthorizedGate($device, isset($data['gate_id']) ? (int) $data['gate_id'] : null);
        if (! in_array($gate->direction, ['entry', 'bidirectional'], true)) {
            throw ValidationException::withMessages(['gate_id' => ['Selected gate is not configured as an entry gate for reservation check-in.']]);
        }

        $qrService = app(ReservationQrService::class);
        $validation = $qrService->validateToken((string) $data['qr_token'], (int) $gate->location_id);
        $now = now();

        if (! $validation['valid'] || ! $validation['reservation']) {
            $denyCmd = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => 'reservation_denied',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => 'QR RESERVASI DITOLAK',
                    'line_2' => $validation['reason_code'],
                ],
                targetDevice: $device,
                source: 'reservation_qr_invalid',
                reason: $validation['message']
            )['command'];

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $gate->vendor_id,
                'location_id' => $gate->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $gate->id,
                'log_level' => 'warning',
                'event_type' => 'reservation_qr_rejected',
                'message' => "Reservation QR rejected at [{$gate->code}]: {$validation['reason_code']} - {$validation['message']}",
                'logged_at' => $now,
            ]);

            return [
                'valid' => false,
                'decision' => 'reservation_rejected',
                'reason_code' => $validation['reason_code'],
                'message' => $validation['message'],
                'gate_opened' => false,
                'manual_review_required' => false,
                'reservation' => $validation['reservation'],
                'session' => null,
                'ticket' => null,
                'command' => $denyCmd,
            ];
        }

        /** @var \App\Models\Reservation $reservation */
        $reservation = $validation['reservation'];
        $reservationService = app(ReservationService::class);

        try {
            $checkIn = $reservationService->checkInReservation(null, $reservation, [
                'iot_device' => $device,
                'entry_gate_id' => $gate->id,
                'plate_number' => $data['plate_number'] ?? null,
                'entry_method' => 'qr_reservation',
                'idempotency_key' => $data['idempotency_key'] ?? ('rsv-qr:' . $reservation->reservation_code),
                'open_gate' => true,
                'at' => $now,
            ]);
        } catch (DomainConflictException $e) {
            $policy = strtolower((string) ($e->context['out_of_schedule_policy'] ?? config('reservation.out_of_schedule_policy', 'operator_review')));
            $requiresOperator = $policy === 'operator_review' && in_array($e->errorCode, ['CHECKIN_TOO_EARLY', 'CHECKIN_GRACE_EXPIRED'], true);

            $holdCmd = $this->commandService->issueCommand(
                gate: $gate,
                type: GateCommandType::DisplayMessage,
                payload: [
                    'screen' => $requiresOperator ? 'reservation_operator_hold' : 'reservation_denied',
                    'title' => 'NusaPark',
                    'gate_name' => $gate->name,
                    'line_1' => $requiresOperator ? 'LUAR JADWAL' : 'CHECK-IN DITOLAK',
                    'line_2' => $e->errorCode,
                ],
                targetDevice: $device,
                source: 'reservation_qr_conflict',
                reason: $e->getMessage()
            )['command'];

            return [
                'valid' => false,
                'decision' => $requiresOperator ? 'manual_review_required' : 'reservation_rejected',
                'reason_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'gate_opened' => false,
                'manual_review_required' => $requiresOperator,
                'reservation' => $reservation,
                'session' => null,
                'ticket' => null,
                'command' => $holdCmd,
            ];
        }

        return [
            'valid' => true,
            'decision' => 'reservation_checked_in',
            'reason_code' => 'CHECKED_IN',
            'message' => "Reservation {$checkIn['reservation']->reservation_code} checked in and gate opened.",
            'gate_opened' => true,
            'manual_review_required' => false,
            'reservation' => $checkIn['reservation'],
            'session' => $checkIn['session'],
            'ticket' => $checkIn['ticket'],
            'command' => $checkIn['open_command'],
        ];
    }

    protected function idleLcdPayload(ParkingGate $gate): array
    {
        return [
            'screen' => 'idle',
            'title' => 'NusaPark',
            'gate_name' => $gate->name,
            'gate_code' => $gate->code,
            'system_status' => $gate->operational_status,
            'line_1' => 'SELAMAT DATANG',
            'line_2' => $gate->name,
        ];
    }
}
