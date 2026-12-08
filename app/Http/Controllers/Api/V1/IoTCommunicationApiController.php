<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IoT\AcknowledgeDeviceCommandRequest;
use App\Http\Requests\Api\IoT\DeviceHeartbeatRequest;
use App\Http\Requests\Api\IoT\DeviceLogRequest;
use App\Http\Requests\Api\IoT\DeviceQrScanRequest;
use App\Http\Requests\Api\IoT\DeviceTelemetryRequest;
use App\Http\Requests\Api\IoT\ReportDeviceCommandResultRequest;
use App\Http\Resources\DeviceLogResource;
use App\Http\Resources\DeviceTelemetryResource;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\IoTDeviceResource;
use App\Models\IoTDevice;
use App\Services\IoT\GateCommandService;
use App\Services\IoT\IoTCommunicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IoTCommunicationApiController extends Controller
{
    public function __construct(
        protected IoTCommunicationService $communicationService,
        protected GateCommandService $gateCommandService,
    ) {}

    public function heartbeat(DeviceHeartbeatRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $result = $this->communicationService->recordHeartbeat($device, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Device heartbeat recorded.',
            'data' => [
                'device' => (new IoTDeviceResource($result['device']))->resolve($request),
                'connection_status' => $result['connection_status'],
                'server_time' => $result['server_time'],
                'telemetry' => $result['telemetry']
                    ? (new DeviceTelemetryResource($result['telemetry']))->resolve($request)
                    : null,
            ],
        ]);
    }

    public function telemetry(DeviceTelemetryRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->communicationService->recordTelemetry($device, $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay'] ? 'Telemetry retrieved idempotently.' : 'Telemetry recorded.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => (new DeviceTelemetryResource($result['telemetry']))->resolve($request),
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function logs(DeviceLogRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->communicationService->recordLog($device, $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay'] ? 'Device log retrieved idempotently.' : 'Device log recorded.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => (new DeviceLogResource($result['log']))->resolve($request),
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function config(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        return response()->json([
            'status' => 'success',
            'data' => $this->communicationService->getDeviceConfig($device),
        ]);
    }

    public function commands(Request $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);
        $commands = $this->communicationService->getPendingCommands($device);

        return response()->json([
            'status' => 'success',
            'data' => GateCommandResource::collection($commands)->resolve($request),
            'meta' => [
                'count' => $commands->count(),
                'server_time' => now()->toIso8601String(),
                'server_epoch' => now()->timestamp,
            ],
        ]);
    }

    public function acknowledgeCommand(AcknowledgeDeviceCommandRequest $request, int $id): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->communicationService->acknowledgeCommand($device, $id, $request->validated());
        } catch (DomainConflictException $e) {
            $status = $e->errorCode === 'COMMAND_NOT_FOUND' ? 404 : 409;

            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $status);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay'] ? 'Command already finalized.' : 'Command acknowledgement recorded.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => (new GateCommandResource($result['command']))->resolve($request),
        ]);
    }

    public function reportCommandResult(ReportDeviceCommandResultRequest $request, int $id): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateCommandService->reportCommandResult($device, $id, $request->validated());
        } catch (DomainConflictException $e) {
            $status = $e->errorCode === 'COMMAND_NOT_FOUND' ? 404 : 409;

            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $status);
        } catch (AuthorizationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Gate command execution result recorded cleanly.',
            'data' => [
                'command' => (new GateCommandResource($result['command']))->resolve($request),
                'barrier_state' => $result['gate']?->barrier_state,
            ],
        ]);
    }

    public function qrScan(DeviceQrScanRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $validation = $this->communicationService->validateQrScan($device, (string) $request->validated('qr_token'));
        } catch (AuthorizationException $e) {
            return response()->json([
                'status' => 'error',
                'valid' => false,
                'reason_code' => 'UNAUTHORIZED_LOCATION',
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json([
            'status' => $validation['valid'] ? 'success' : 'error',
            'valid' => $validation['valid'],
            'reason_code' => $validation['reason_code'],
            'message' => $validation['message'],
            'data' => [
                'session_id' => $validation['session']?->id,
                'session_code' => $validation['session']?->session_code,
                'session_status' => $validation['session']?->status?->value ?? $validation['session']?->status,
                'plate_number' => $validation['session']?->plate_number,
                'ticket_number' => $validation['ticket']?->ticket_number,
            ],
        ], $validation['valid'] ? 200 : 422);
    }

    protected function authenticatedDevice(Request $request): IoTDevice
    {
        $device = $request->attributes->get('iot_device');
        abort_unless($device instanceof IoTDevice, 401, 'Authenticated IoT device context missing.');

        return $device;
    }
}
