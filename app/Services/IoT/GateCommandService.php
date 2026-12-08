<?php

namespace App\Services\IoT;

use App\Enums\DeviceOperationalStatus;
use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Exceptions\DomainConflictException;
use App\Models\AuditLog;
use App\Models\DeviceLog;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\EventCenterService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GateCommandService
{
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Issue a backend-authorized command for a gate and target ESP32/edge device.
     *
     * @return array{command: GateCommand, idempotent_replay: bool}
     */
    public function issueCommand(
        ParkingGate $gate,
        GateCommandType $type,
        array $payload = [],
        ?IoTDevice $targetDevice = null,
        ?User $actor = null,
        ?ParkingSession $session = null,
        string $source = 'system',
        ?string $reason = null,
        ?string $idempotencyKey = null,
        ?int $ttlSeconds = null,
    ): array {
        return DB::transaction(function () use (
            $gate,
            $type,
            $payload,
            $targetDevice,
            $actor,
            $session,
            $source,
            $reason,
            $idempotencyKey,
            $ttlSeconds,
        ): array {
            $lockedGate = ParkingGate::withoutVendorScope()->whereKey($gate->id)->lockForUpdate()->firstOrFail();

            $cleanIdem = $idempotencyKey !== null && trim($idempotencyKey) !== ''
                ? trim($idempotencyKey)
                : null;

            if ($cleanIdem !== null) {
                $existing = GateCommand::withoutVendorScope()
                    ->where('idempotency_key', $cleanIdem)
                    ->first();

                if ($existing) {
                    if ((int) $existing->gate_id !== (int) $lockedGate->id || (int) $existing->vendor_id !== (int) $lockedGate->vendor_id) {
                        throw new DomainConflictException(
                            'Command idempotency key belongs to another gate.',
                            'COMMAND_IDEMPOTENCY_CONFLICT'
                        );
                    }

                    return ['command' => $existing, 'idempotent_replay' => true];
                }
            }

            // Prevent duplicate active/executed OPEN_GATE commands for the exact same session
            if ($type === GateCommandType::OpenGate && $session !== null) {
                $existingOpen = GateCommand::withoutVendorScope()
                    ->where('gate_id', $lockedGate->id)
                    ->where('parking_session_id', $session->id)
                    ->where('command_type', GateCommandType::OpenGate->value)
                    ->whereIn('status', [
                        GateCommandStatus::Pending->value,
                        GateCommandStatus::Queued->value,
                        GateCommandStatus::Delivered->value,
                        GateCommandStatus::Sent->value,
                        GateCommandStatus::Acknowledged->value,
                        GateCommandStatus::Executing->value,
                        GateCommandStatus::Executed->value,
                    ])
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->latest('id')
                    ->first();

                if ($existingOpen) {
                    return ['command' => $existingOpen, 'idempotent_replay' => true];
                }
            }

            // Safety interlock: never issue CLOSE_GATE while magnetic/track sensor detects vehicle
            if ($type === GateCommandType::CloseGate && $lockedGate->vehicle_present && ! ($payload['force_override'] ?? false)) {
                throw new DomainConflictException(
                    'Safety interlock active: cannot close barrier gate while a vehicle is detected in the gate lane.',
                    'VEHICLE_PRESENT_SAFETY_INTERLOCK'
                );
            }

            $device = $targetDevice ?? $this->resolveGateControllerDevice($lockedGate);
            if ($device && ((int) $device->vendor_id !== (int) $lockedGate->vendor_id || (int) $device->location_id !== (int) $lockedGate->location_id)) {
                throw new AuthorizationException('Forbidden: Target IoT device does not belong to this gate vendor/location.');
            }

            $now = now();
            $ttl = max(5, $ttlSeconds ?? (int) config('iot.gate_control.default_command_ttl_seconds', 30));

            $command = GateCommand::withoutVendorScope()->create([
                'command_uuid' => (string) Str::uuid(),
                'vendor_id' => $lockedGate->vendor_id,
                'location_id' => $lockedGate->location_id,
                'gate_id' => $lockedGate->id,
                'iot_device_id' => $device?->id,
                'parking_session_id' => $session?->id,
                'issued_by_user_id' => $actor?->id,
                'idempotency_key' => $cleanIdem,
                'command_type' => $type->value,
                'source' => $source,
                'reason' => $reason,
                'payload_json' => array_merge($payload, [
                    'gate_code' => $lockedGate->code,
                    'gate_id' => $lockedGate->id,
                ]),
                'status' => GateCommandStatus::Pending,
                'issued_at' => $now,
                'expires_at' => $now->copy()->addSeconds($ttl),
            ]);

            $lockedGate->update([
                'last_command_id' => $command->id,
                'last_command_at' => $now,
            ]);

            if ($device) {
                DeviceLog::withoutVendorScope()->create([
                    'vendor_id' => $lockedGate->vendor_id,
                    'location_id' => $lockedGate->location_id,
                    'iot_device_id' => $device->id,
                    'gate_id' => $lockedGate->id,
                    'log_level' => 'info',
                    'event_type' => 'command_issued',
                    'message' => "Gate command [{$command->command_type}] ({$command->command_uuid}) queued for gate [{$lockedGate->code}].",
                    'context_json' => [
                        'command_id' => $command->id,
                        'command_uuid' => $command->command_uuid,
                        'source' => $source,
                    ],
                    'logged_at' => $now,
                ]);
            }

            $this->auditLogger->record(
                action: 'gate_command.issued',
                auditable: $command,
                newValues: [
                    'command_uuid' => $command->command_uuid,
                    'command_type' => $command->command_type,
                    'gate_id' => $lockedGate->id,
                    'iot_device_id' => $device?->id,
                    'source' => $source,
                    'reason' => $reason,
                ],
                actor: $actor,
                vendorId: (int) $lockedGate->vendor_id
            );

            return ['command' => $command, 'idempotent_replay' => false];
        });
    }

    /**
     * Issue a manual operator gate control command strictly via backend policy + safety confirmation.
     *
     * @return array{command: GateCommand, idempotent_replay: bool}
     */
    public function issueManualCommand(
        User $actor,
        ParkingGate $gate,
        string $rawCommand,
        string $reason,
        bool $safetyAcknowledged,
    ): array {
        Gate::forUser($actor)->authorize('control', $gate);

        if (! $safetyAcknowledged) {
            throw ValidationException::withMessages([
                'safety_acknowledged' => ['Safety clearance acknowledgement is required before sending manual gate commands.'],
            ]);
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 4) {
            throw ValidationException::withMessages([
                'reason' => ['A clear operational reason (at least 4 characters) is required for manual gate overrides.'],
            ]);
        }

        $normalized = strtoupper(trim($rawCommand));
        $type = match ($normalized) {
            'OPEN', 'RAISE', 'OPEN_GATE' => GateCommandType::OpenGate,
            'CLOSE', 'LOWER', 'CLOSE_GATE' => GateCommandType::CloseGate,
            'RESET', 'RESET_DEVICE' => GateCommandType::ResetDevice,
            'STATUS', 'TEST_CYCLE', 'GET_DEVICE_STATUS' => GateCommandType::GetDeviceStatus,
            default => throw ValidationException::withMessages([
                'command' => ["Unsupported manual gate command [{$rawCommand}]."],
            ]),
        };

        $result = $this->issueCommand(
            gate: $gate,
            type: $type,
            payload: [
                'manual_override' => true,
                'operator_name' => $actor->name,
                'safety_acknowledged' => true,
            ],
            actor: $actor,
            source: 'manual_operator',
            reason: $cleanReason
        );

        $this->auditLogger->record(
            action: 'gate_command.manual_issued',
            auditable: $gate,
            newValues: [
                'command_id' => $result['command']->id,
                'command_uuid' => $result['command']->command_uuid,
                'command_type' => $type->value,
                'operator_id' => $actor->id,
                'operator_name' => $actor->name,
                'reason' => $cleanReason,
            ],
            actor: $actor,
            vendorId: (int) $gate->vendor_id
        );

        return $result;
    }

    /**
     * Poll unexpired pending commands scoped strictly to the authenticated device and its connected gate.
     *
     * @return Collection<int, GateCommand>
     */
    public function pollPendingCommands(IoTDevice $device): Collection
    {
        return DB::transaction(function () use ($device): Collection {
            $now = now();

            // First mark stale/expired commands for this device/gate as expired
            GateCommand::withoutVendorScope()
                ->where('vendor_id', $device->vendor_id)
                ->where('location_id', $device->location_id)
                ->whereIn('status', GateCommandStatus::pollableValues())
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $now)
                ->where(function ($q) use ($device) {
                    $q->where('iot_device_id', $device->id);
                    if ($device->gate_id !== null) {
                        $q->orWhere(function ($q2) use ($device) {
                            $q2->whereNull('iot_device_id')->where('gate_id', $device->gate_id);
                        });
                    }
                })
                ->update(['status' => GateCommandStatus::Expired]);

            $commands = GateCommand::withoutVendorScope()
                ->where('vendor_id', $device->vendor_id)
                ->where('location_id', $device->location_id)
                ->whereIn('status', GateCommandStatus::pollableValues())
                ->where(function ($q) use ($now) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->where(function ($q) use ($device) {
                    $q->where('iot_device_id', $device->id);
                    if ($device->gate_id !== null) {
                        $q->orWhere(function ($q2) use ($device) {
                            $q2->whereNull('iot_device_id')->where('gate_id', $device->gate_id);
                        });
                    }
                })
                ->orderBy('issued_at')
                ->lockForUpdate()
                ->get();

            foreach ($commands as $cmd) {
                if ($cmd->status === GateCommandStatus::Pending) {
                    $cmd->update([
                        'status' => GateCommandStatus::Delivered,
                        'delivered_at' => $cmd->delivered_at ?? $now,
                    ]);
                } elseif ($cmd->status === GateCommandStatus::Queued) {
                    // Preserves Phase 6 test compatibility ('queued' -> 'sent')
                    $cmd->update([
                        'status' => GateCommandStatus::Sent,
                        'delivered_at' => $cmd->delivered_at ?? $now,
                    ]);
                }
            }

            return $commands->fresh();
        });
    }

    /**
     * Record device receipt acknowledgement (`acknowledged`, `executing`, `failed`).
     *
     * @return array{command: GateCommand, idempotent_replay: bool}
     */
    public function acknowledgeCommand(IoTDevice $device, int $commandId, array $data): array
    {
        $txResult = DB::transaction(function () use ($device, $commandId, $data): array {
            $command = $this->lockAndAuthorizeDeviceCommand($device, $commandId);

            $rawStatus = strtolower((string) ($data['status'] ?? 'acknowledged'));
            $targetStatus = match ($rawStatus) {
                'failed' => GateCommandStatus::Failed,
                'executing' => GateCommandStatus::Executing,
                default => GateCommandStatus::Acknowledged,
            };

            if ($command->status === $targetStatus && $command->acknowledged_at !== null) {
                return ['command' => $command, 'idempotent_replay' => true];
            }

            if ($command->status->isTerminal()) {
                throw new DomainConflictException(
                    "Command [{$command->command_uuid}] is already in terminal state [{$command->status->value}].",
                    'COMMAND_TERMINAL_STATE',
                    [],
                    409
                );
            }

            if ($command->isExpired()) {
                $command->update(['status' => GateCommandStatus::Expired]);

                return ['__expired_command' => $command->fresh()];
            }

            $now = now();
            $ackPayload = is_array($data['ack_payload'] ?? null)
                ? $data['ack_payload']
                : array_filter(['message' => $data['message'] ?? null], fn ($v) => $v !== null);

            $command->update([
                'status' => $targetStatus,
                'ack_payload_json' => $ackPayload,
                'acknowledged_at' => $command->acknowledged_at ?? $now,
                'error_message' => $targetStatus === GateCommandStatus::Failed ? ($data['message'] ?? $command->error_message) : $command->error_message,
            ]);

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $command->gate_id,
                'log_level' => $targetStatus === GateCommandStatus::Failed ? 'warning' : 'info',
                'event_type' => $targetStatus === GateCommandStatus::Failed ? 'command_rejected' : 'command_acknowledged',
                'message' => "Command [{$command->command_uuid}] ({$command->command_type}) {$targetStatus->value} by [{$device->device_code}].",
                'context_json' => [
                    'command_id' => $command->id,
                    'command_uuid' => $command->command_uuid,
                    'status' => $targetStatus->value,
                ],
                'logged_at' => $now,
            ]);

            return ['command' => $command->fresh(), 'idempotent_replay' => false];
        });

        if (isset($txResult['__expired_command'])) {
            throw new DomainConflictException(
                'Command has expired and can no longer be acknowledged.',
                'COMMAND_EXPIRED',
                [],
                409
            );
        }

        return $txResult;
    }

    /**
     * Record physical execution outcome reported by ESP32 (`executed` or `failed`) and update gate state.
     *
     * @return array{command: GateCommand, gate: ?ParkingGate}
     */
    public function reportCommandResult(IoTDevice $device, int $commandId, array $data): array
    {
        $txResult = DB::transaction(function () use ($device, $commandId, $data): array {
            $command = $this->lockAndAuthorizeDeviceCommand($device, $commandId);

            if ($command->status === GateCommandStatus::Executed) {
                throw new DomainConflictException(
                    "Command [{$command->command_uuid}] has already been executed and cannot be re-executed.",
                    'COMMAND_ALREADY_EXECUTED',
                    [],
                    409
                );
            }

            if ($command->isExpired()) {
                $command->update(['status' => GateCommandStatus::Expired]);

                return ['__expired_command' => $command->fresh()];
            }

            if (in_array($command->status, [GateCommandStatus::Cancelled, GateCommandStatus::Expired], true)) {
                throw new DomainConflictException(
                    "Command [{$command->command_uuid}] is {$command->status->value}.",
                    'COMMAND_TERMINAL_STATE',
                    [],
                    409
                );
            }

            $resultStatus = strtolower((string) ($data['status'] ?? 'executed')) === 'failed'
                ? GateCommandStatus::Failed
                : GateCommandStatus::Executed;

            $now = now();
            $resultPayload = is_array($data['result_payload'] ?? null) ? $data['result_payload'] : [];
            $errorMessage = $data['error_message'] ?? ($resultStatus === GateCommandStatus::Failed ? 'Execution failed on device.' : null);

            $command->update([
                'status' => $resultStatus,
                'executed_at' => $now,
                'acknowledged_at' => $command->acknowledged_at ?? $now,
                'result_payload_json' => $resultPayload,
                'error_message' => $errorMessage ? mb_substr((string) $errorMessage, 0, 255) : null,
            ]);

            $gate = ParkingGate::withoutVendorScope()->whereKey($command->gate_id)->lockForUpdate()->first();
            if ($gate) {
                $gateUpdates = ['last_activity_at' => $now];

                if ($resultStatus === GateCommandStatus::Executed) {
                    if ($command->command_type === GateCommandType::OpenGate->value) {
                        $gateUpdates['barrier_state'] = 'open';
                        $gateUpdates['servo_status'] = $resultPayload['servo_status'] ?? 'open';
                    } elseif ($command->command_type === GateCommandType::CloseGate->value) {
                        $gateUpdates['barrier_state'] = 'closed';
                        $gateUpdates['servo_status'] = $resultPayload['servo_status'] ?? 'closed';
                    } elseif (in_array($command->command_type, [GateCommandType::DisplayMessage->value, GateCommandType::DisplayPaymentQr->value], true)) {
                        $gateUpdates['lcd_status'] = $resultPayload['lcd_status'] ?? 'ready';
                    }
                } elseif ($resultStatus === GateCommandStatus::Failed && in_array($command->command_type, [GateCommandType::OpenGate->value, GateCommandType::CloseGate->value], true)) {
                    $gateUpdates['servo_status'] = 'error';
                }

                $gate->update($gateUpdates);
            }

            DeviceLog::withoutVendorScope()->create([
                'vendor_id' => $device->vendor_id,
                'location_id' => $device->location_id,
                'iot_device_id' => $device->id,
                'gate_id' => $command->gate_id,
                'log_level' => $resultStatus === GateCommandStatus::Failed ? 'error' : 'info',
                'event_type' => $resultStatus === GateCommandStatus::Failed ? 'command_execution_failed' : 'command_executed',
                'message' => "Command [{$command->command_uuid}] ({$command->command_type}) {$resultStatus->value} on [{$device->device_code}]."
                    . ($errorMessage ? " Error: {$errorMessage}" : ''),
                'context_json' => array_merge($resultPayload, [
                    'command_id' => $command->id,
                    'command_uuid' => $command->command_uuid,
                    'status' => $resultStatus->value,
                ]),
                'logged_at' => $now,
            ]);

            $this->auditLogger->record(
                action: $resultStatus === GateCommandStatus::Executed ? 'gate_command.executed' : 'gate_command.failed',
                auditable: $command,
                newValues: [
                    'status' => $resultStatus->value,
                    'executed_at' => $now->toIso8601String(),
                    'error_message' => $command->error_message,
                ],
                vendorId: (int) $device->vendor_id
            );

            $locName = $device->location_id
                ? (\App\Models\Location::withoutVendorScope()->whereKey($device->location_id)->value('name') ?? 'Location')
                : 'Location';

            if ($resultStatus === GateCommandStatus::Failed) {
                app(EventCenterService::class)->recordAndDispatch('GATE_ERROR', 'gate_control', [
                    'category' => 'gate',
                    'priority' => 'critical',
                    'vendor_id' => $device->vendor_id,
                    'location_id' => $device->location_id,
                    'iot_device_id' => $device->id,
                    'related_type' => GateCommand::class,
                    'related_id' => (string) $command->id,
                    'dedupe_key' => 'gate-error:' . $command->gate_id . ':' . ($command->command_type),
                    'payload' => [
                        'location_name' => $locName,
                        'gate_code' => $gate?->code ?? '',
                        'device_code' => $device->device_code,
                        'command_uuid' => $command->command_uuid,
                        'message' => "Gate [{$gate?->code}] command {$command->command_type} failed: {$errorMessage}",
                    ],
                ]);
            } elseif ($command->command_type === GateCommandType::OpenGate->value) {
                app(EventCenterService::class)->recordAndDispatch('GATE_OPENED', 'gate_control', [
                    'category' => 'gate',
                    'priority' => 'info',
                    'vendor_id' => $device->vendor_id,
                    'location_id' => $device->location_id,
                    'iot_device_id' => $device->id,
                    'related_type' => GateCommand::class,
                    'related_id' => (string) $command->id,
                    'dedupe_key' => 'gate-opened:' . $command->id,
                    'payload' => [
                        'location_name' => $locName,
                        'gate_code' => $gate?->code ?? '',
                        'device_code' => $device->device_code,
                    ],
                ]);
            }

            return [
                'command' => $command->fresh(),
                'gate' => $gate?->fresh(),
            ];
        });

        if (isset($txResult['__expired_command'])) {
            $expired = $txResult['__expired_command'];
            throw new DomainConflictException(
                "Command [{$expired->command_uuid}] has expired and execution result cannot be accepted.",
                'COMMAND_EXPIRED',
                [],
                409
            );
        }

        return $txResult;
    }

    protected function lockAndAuthorizeDeviceCommand(IoTDevice $device, int $commandId): GateCommand
    {
        $command = GateCommand::withoutVendorScope()->whereKey($commandId)->lockForUpdate()->first();

        if (! $command) {
            throw new DomainConflictException('Command record not found.', 'COMMAND_NOT_FOUND', [], 404);
        }

        $belongsToDevice = (int) $command->vendor_id === (int) $device->vendor_id
            && (int) $command->location_id === (int) $device->location_id
            && (
                (int) $command->iot_device_id === (int) $device->id
                || ($command->iot_device_id === null && $device->gate_id !== null && (int) $command->gate_id === (int) $device->gate_id)
            );

        if (! $belongsToDevice) {
            throw new AuthorizationException('Forbidden: Device is not authorized for this gate command.');
        }

        return $command;
    }

    protected function resolveGateControllerDevice(ParkingGate $gate): ?IoTDevice
    {
        if ($gate->associated_device_id) {
            $linked = IoTDevice::withoutVendorScope()->find($gate->associated_device_id);
            if ($linked) {
                return $linked;
            }
        }

        return IoTDevice::withoutVendorScope()
            ->where('gate_id', $gate->id)
            ->where('operational_status', DeviceOperationalStatus::Active->value)
            ->orderByRaw("CASE WHEN device_type IN ('esp32_controller', 'servo_controller', 'barrier_controller') THEN 0 ELSE 1 END")
            ->orderByDesc('last_heartbeat_at')
            ->first();
    }
}
