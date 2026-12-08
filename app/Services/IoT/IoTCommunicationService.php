<?php

namespace App\Services\IoT;

use App\Enums\DeviceConnectionStatus;
use App\Enums\GateCommandStatus;
use App\Exceptions\DomainConflictException;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\ParkingTicket;
use App\Services\Notification\EventCenterService;
use App\Services\Parking\ParkingTicketService;
use App\Services\Reservation\ReservationQrService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class IoTCommunicationService
{
    private const SENSITIVE_KEY_FRAGMENTS = [
        'secret',
        'token',
        'password',
        'authorization',
        'api_key',
        'plaintext',
        'credential',
    ];

    public function __construct(
        protected ParkingTicketService $ticketService,
        protected GateCommandService $gateCommandService,
    ) {}

    /**
     * Record periodic heartbeat from an authenticated IoT device and recompute server connection state.
     *
     * @return array{device: IoTDevice, connection_status: string, telemetry: ?DeviceTelemetry, server_time: string}
     */
    public function recordHeartbeat(IoTDevice $device, array $data): array
    {
        return DB::transaction(function () use ($device, $data): array {
            $locked = IoTDevice::withoutVendorScope()->whereKey($device->id)->lockForUpdate()->firstOrFail();
            $previousComputed = $locked->computedConnectionStatus();
            $now = now();

            if (in_array($previousComputed, [DeviceConnectionStatus::Offline, DeviceConnectionStatus::Unknown], true)) {
                DeviceLog::withoutVendorScope()->create([
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'iot_device_id' => $locked->id,
                    'gate_id' => $locked->gate_id,
                    'log_level' => 'info',
                    'event_type' => 'device_connected',
                    'message' => "Device [{$locked->device_code}] connected and resumed heartbeat.",
                    'logged_at' => $now,
                ]);

                if ($previousComputed === DeviceConnectionStatus::Offline) {
                    app(EventCenterService::class)->recordAndDispatch('DEVICE_ONLINE', 'iot_heartbeat', [
                        'category' => 'iot',
                        'priority' => 'success',
                        'vendor_id' => $locked->vendor_id,
                        'location_id' => $locked->location_id,
                        'iot_device_id' => $locked->id,
                        'related_type' => IoTDevice::class,
                        'related_id' => (string) $locked->id,
                        'dedupe_key' => 'device-online:' . $locked->id,
                        'payload' => [
                            'device_code' => $locked->device_code,
                            'location_name' => $locked->location?->name ?? 'Parking Location',
                        ],
                    ]);
                }
            }

            $reportedConn = strtolower((string) ($data['connection_status'] ?? 'online'));
            $nextConn = $reportedConn === 'degraded'
                ? DeviceConnectionStatus::Degraded
                : DeviceConnectionStatus::Online;

            $metadata = is_array($locked->metadata_json) ? $locked->metadata_json : [];
            if (! empty($data['network']) && is_array($data['network'])) {
                $metadata['network'] = $this->sanitizePayload($data['network']);
            }
            if (! empty($data['device_condition'])) {
                $metadata['device_condition'] = (string) $data['device_condition'];
            }
            if (! empty($data['device_time'])) {
                $metadata['last_reported_device_time'] = (string) $data['device_time'];
            }

            $locked->update([
                'connection_status' => $nextConn,
                'last_seen_at' => $now,
                'last_heartbeat_at' => $now,
                'firmware_version' => $data['firmware_version'] ?? $locked->firmware_version,
                'local_ip' => $data['ip_address'] ?? ($data['local_ip'] ?? $locked->local_ip),
                'uptime_seconds' => isset($data['uptime_seconds']) ? (int) $data['uptime_seconds'] : $locked->uptime_seconds,
                'metadata_json' => $metadata,
            ]);

            if ($locked->gate_id) {
                ParkingGate::withoutVendorScope()->whereKey($locked->gate_id)->update([
                    'connection_status' => $nextConn === DeviceConnectionStatus::Degraded ? 'degraded' : 'online',
                    'last_activity_at' => $now,
                ]);
            }

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $locked->vendor_id,
                'location_id' => $locked->location_id,
                'iot_device_id' => $locked->id,
                'gate_id' => $locked->gate_id,
                'log_level' => 'info',
                'event_type' => 'heartbeat_received',
                'message' => "Heartbeat received from [{$locked->device_code}].",
                'context_json' => $this->sanitizePayload([
                    'firmware_version' => $locked->firmware_version,
                    'uptime_seconds' => $locked->uptime_seconds,
                    'local_ip' => $locked->local_ip,
                    'device_time' => $data['device_time'] ?? null,
                ]),
                'logged_at' => $now,
            ]);

            $telemetry = null;
            if (
                isset($data['cpu_temp'])
                || isset($data['free_heap'])
                || isset($data['rssi'])
                || isset($data['voltage'])
                || isset($data['sensor_state'])
                || isset($data['servo_angle'])
            ) {
                $telemetry = DeviceTelemetry::withoutVendorScope()->create([
                    'vendor_id' => $locked->vendor_id,
                    'location_id' => $locked->location_id,
                    'iot_device_id' => $locked->id,
                    'gate_id' => $locked->gate_id,
                    'metric_type' => 'heartbeat_snapshot',
                    'metric_value' => $data['device_condition'] ?? 'ok',
                    'cpu_temp' => $data['cpu_temp'] ?? null,
                    'free_heap' => $data['free_heap'] ?? null,
                    'rssi' => $data['rssi'] ?? null,
                    'voltage' => $data['voltage'] ?? null,
                    'sensor_state' => $data['sensor_state'] ?? null,
                    'servo_angle' => $data['servo_angle'] ?? null,
                    'payload_json' => $this->sanitizePayload($data['network'] ?? []),
                    'recorded_at' => $now,
                    'device_measured_at' => ! empty($data['device_time']) ? Carbon::parse($data['device_time']) : null,
                ]);
            }

            $fresh = $locked->fresh();

            return [
                'device' => $fresh,
                'connection_status' => $fresh->computedConnectionStatus($now)->value,
                'telemetry' => $telemetry,
                'server_time' => $now->toIso8601String(),
            ];
        });
    }

    /**
     * Record flexible validated sensor/hardware telemetry with idempotency support.
     *
     * @return array{telemetry: DeviceTelemetry, idempotent_replay: bool}
     */
    public function recordTelemetry(IoTDevice $device, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = DeviceTelemetry::withoutVendorScope()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->iot_device_id !== (int) $device->id) {
                    throw new DomainConflictException(
                        'Idempotency key belongs to another device.',
                        'IDEMPOTENCY_KEY_CONFLICT'
                    );
                }

                return [
                    'telemetry' => $existing,
                    'idempotent_replay' => true,
                ];
            }
        }

        $targetGateId = isset($data['gate_id']) ? (int) $data['gate_id'] : $device->gate_id;
        if ($targetGateId !== null) {
            $gate = ParkingGate::withoutVendorScope()->find($targetGateId);
            if (! $gate || (int) $gate->vendor_id !== (int) $device->vendor_id || (int) $gate->location_id !== (int) $device->location_id) {
                throw new AuthorizationException('Forbidden: Device is not authorized to report telemetry for the specified gate.');
            }
        }

        return DB::transaction(function () use ($device, $data, $idempotencyKey, $targetGateId): array {
            $now = now();
            $payload = $this->sanitizePayload($data['payload'] ?? ($data['readings'] ?? []));
            $metricType = $data['metric_type'] ?? ($data['data_type'] ?? null);
            $metricValue = isset($data['metric_value'])
                ? (string) $data['metric_value']
                : (isset($data['value']) ? (is_scalar($data['value']) ? (string) $data['value'] : json_encode($data['value'])) : ($data['sensor_state'] ?? null));

            $telemetry = DeviceTelemetry::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $targetGateId,
                'idempotency_key' => $idempotencyKey,
                'metric_type' => $metricType,
                'metric_value' => $metricValue,
                'cpu_temp' => $data['cpu_temp'] ?? null,
                'free_heap' => $data['free_heap'] ?? null,
                'rssi' => $data['rssi'] ?? null,
                'voltage' => $data['voltage'] ?? null,
                'sensor_state' => $data['sensor_state'] ?? null,
                'servo_angle' => $data['servo_angle'] ?? null,
                'payload_json' => $payload,
                'recorded_at' => $now,
                'device_measured_at' => ! empty($data['measured_at'])
                    ? Carbon::parse($data['measured_at'])
                    : (! empty($data['device_measured_at']) ? Carbon::parse($data['device_measured_at']) : null),
            ]);

            $device->forceFill([
                'last_seen_at' => $now,
                'connection_status' => DeviceConnectionStatus::Online,
            ])->save();

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $targetGateId,
                'log_level' => 'info',
                'event_type' => 'telemetry_received',
                'message' => 'Telemetry received (' . ($metricType ?: 'sensor_payload') . ') from [' . $device->device_code . '].',
                'context_json' => ['telemetry_id' => $telemetry->id, 'metric_type' => $metricType],
                'logged_at' => $now,
            ]);

            return [
                'telemetry' => $telemetry,
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Append-only log recording from an authenticated IoT device with secret sanitization and idempotency.
     *
     * @return array{log: DeviceLog, idempotent_replay: bool}
     */
    public function recordLog(IoTDevice $device, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = DeviceLog::withoutVendorScope()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((int) $existing->iot_device_id !== (int) $device->id) {
                    throw new DomainConflictException(
                        'Idempotency key belongs to another device.',
                        'IDEMPOTENCY_KEY_CONFLICT'
                    );
                }

                return [
                    'log' => $existing,
                    'idempotent_replay' => true,
                ];
            }
        }

        $now = now();
        $level = strtolower((string) ($data['log_level'] ?? 'info'));
        $eventType = (string) ($data['event_type'] ?? 'device_event');
        $message = (string) $data['message'];
        $context = $this->sanitizePayload(is_array($data['context'] ?? null) ? $data['context'] : []);

        $log = DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'idempotency_key' => $idempotencyKey,
            'log_level' => $level,
            'event_type' => $eventType,
            'message' => $message,
            'context_json' => $context,
            'logged_at' => ! empty($data['logged_at']) ? Carbon::parse($data['logged_at']) : $now,
        ]);

        if (in_array($level, ['error', 'critical'], true)) {
            $device->forceFill([
                'last_error_message' => mb_substr($message, 0, 255),
                'last_seen_at' => $now,
            ])->save();
        }

        return [
            'log' => $log,
            'idempotent_replay' => false,
        ];
    }

    public function getDeviceConfig(IoTDevice $device): array
    {
        $device->loadMissing(['location', 'gate']);

        return [
            'device_id' => $device->id,
            'device_code' => $device->device_code,
            'device_name' => $device->device_name,
            'device_type' => $device->device_type,
            'vendor_id' => $device->vendor_id,
            'location' => $device->location ? [
                'id' => $device->location->id,
                'code' => $device->location->code,
                'name' => $device->location->name,
                'timezone' => $device->location->timezone ?? 'Asia/Jakarta',
            ] : null,
            'gate' => $device->gate ? [
                'id' => $device->gate->id,
                'code' => $device->gate->code,
                'name' => $device->gate->name,
                'direction' => $device->gate->direction,
            ] : null,
            'operational_status' => $device->operational_status?->value ?? (string) $device->operational_status,
            'heartbeat_interval_seconds' => (int) ($device->heartbeat_interval_seconds ?? config('iot.default_heartbeat_interval_seconds', 30)),
            'heartbeat_timeout_seconds' => (int) config('iot.heartbeat_timeout_seconds', 120),
            'config_version' => (int) ($device->config_version ?? 1),
            'config' => $device->config_json ?? [],
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * Fetch non-expired pending commands scoped strictly to the authenticated device / its assigned gate.
     *
     * @return Collection<int, GateCommand>
     */
    public function getPendingCommands(IoTDevice $device): Collection
    {
        return $this->gateCommandService->pollPendingCommands($device);
    }

    /**
     * Acknowledge or reject a queued gate command (strictly scoped to the owning device).
     *
     * @return array{command: GateCommand, idempotent_replay: bool}
     */
    public function acknowledgeCommand(IoTDevice $device, int $commandId, array $data): array
    {
        if (isset($data['ack_payload']) && is_array($data['ack_payload'])) {
            $data['ack_payload'] = $this->sanitizePayload($data['ack_payload']);
        }

        return $this->gateCommandService->acknowledgeCommand($device, $commandId, $data);
    }

    /**
     * Validate a QR ticket scanned by an authenticated QR scanner / ESP32-CAM device at its location.
     */
    public function validateQrScan(IoTDevice $device, string $qrToken): array
    {
        if (app(ReservationQrService::class)->isReservationQr($qrToken)) {
            $now = now();
            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $device->gate_id,
                'log_level' => 'warning',
                'event_type' => 'qr_scan_wrong_type',
                'message' => 'Rejected reservation QR on exit ticket validation endpoint.',
                'logged_at' => $now,
            ]);

            return [
                'valid' => false,
                'reason_code' => 'WRONG_QR_TYPE',
                'message' => 'Reservation check-in QR cannot be used as an active exit parking ticket.',
                'ticket' => null,
                'session' => null,
            ];
        }

        $validation = $this->ticketService->validateToken($qrToken, null);
        $now = now();
        $session = $validation['session'];

        if (! $session) {
            $cleanToken = trim(str_replace('nusapark://ticket/', '', $qrToken));
            $ticket = ParkingTicket::withoutVendorScope()
                ->where('qr_token', $cleanToken)
                ->first();
            if ($ticket) {
                $session = ParkingSession::withoutVendorScope()->find($ticket->parking_session_id);
            }
        }

        if ($session) {
            if ((int) $session->vendor_id !== (int) $device->vendor_id || (int) $session->location_id !== (int) $device->location_id) {
                DeviceLog::withoutVendorScope()->create([
                    'vendor_id' => $device->vendor_id,
                    'location_id' => $device->location_id,
                    'iot_device_id' => $device->id,
                    'gate_id' => $device->gate_id,
                    'log_level' => 'warning',
                    'event_type' => 'qr_scan_unauthorized_location',
                    'message' => 'QR scan rejected: ticket belongs to another vendor or parking location.',
                    'logged_at' => $now,
                ]);

                throw new AuthorizationException('Forbidden: Ticket does not belong to this device location or vendor.');
            }
        }

        DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'log_level' => $validation['valid'] ? 'info' : 'warning',
            'event_type' => 'qr_scanned',
            'message' => "QR scan validation [{$validation['reason_code']}]: {$validation['message']}",
            'context_json' => [
                'valid' => $validation['valid'],
                'reason_code' => $validation['reason_code'],
                'session_code' => $validation['session']?->session_code,
            ],
            'logged_at' => $now,
        ]);

        return $validation;
    }

    public function sanitizePayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
                if (str_contains($lowerKey, $fragment)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitizePayload($value) : $value;
        }

        return $clean;
    }
}
