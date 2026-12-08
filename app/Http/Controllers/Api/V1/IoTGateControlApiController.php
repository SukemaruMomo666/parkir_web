<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IoT\GateAnprResultRequest;
use App\Http\Requests\Api\IoT\GateScanTicketRequest;
use App\Http\Requests\Api\IoT\GateSensorEventRequest;
use App\Http\Requests\Api\IoT\GateVehicleDetectedRequest;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingTicketResource;
use App\Http\Resources\ReservationResource;
use App\Models\IoTDevice;
use App\Services\IoT\GateControlService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IoTGateControlApiController extends Controller
{
    public function __construct(
        protected GateControlService $gateControlService,
    ) {}

    public function vehicleDetected(GateVehicleDetectedRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateControlService->handleVehicleDetected($device, $request->validated());
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Vehicle detection recorded at gate.',
            'data' => [
                'decision' => $result['decision'],
                'gate_id' => $result['gate']->id,
                'gate_code' => $result['gate']->code,
                'vehicle_present' => (bool) $result['gate']->vehicle_present,
                'event_id' => $result['event']->id,
                'lcd_command' => (new GateCommandResource($result['lcd_command']))->resolve($request),
            ],
        ], 201);
    }

    public function anprResult(GateAnprResultRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateControlService->handleAnprResult($device, $request->validated());
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'meta' => $e->context,
            ], 409);
        }

        $statusCode = $result['gate_opened']
            ? (! empty($result['idempotent_replay']) ? 200 : 201)
            : 202;

        return response()->json([
            'status' => $result['gate_opened'] ? 'success' : 'pending_review',
            'message' => $result['gate_opened']
                ? 'Vehicle verified and OPEN_GATE command issued.'
                : 'Low-confidence or unreadable ANPR capture held for manual operator verification.',
            'data' => [
                'decision' => $result['decision'],
                'reason_code' => $result['reason_code'] ?? null,
                'gate_opened' => $result['gate_opened'],
                'manual_review_required' => $result['manual_review_required'],
                'idempotent_replay' => $result['idempotent_replay'] ?? false,
                'anpr' => $result['anpr'],
                'event_id' => $result['event']->id,
                'reservation' => isset($result['reservation']) && $result['reservation'] ? (new ReservationResource($result['reservation']))->resolve($request) : null,
                'session' => $result['session'] ? (new ParkingSessionResource($result['session']))->resolve($request) : null,
                'ticket' => $result['ticket'] ? (new ParkingTicketResource($result['ticket']))->resolve($request) : null,
                'open_command' => $result['open_command'] ? (new GateCommandResource($result['open_command']))->resolve($request) : null,
                'lcd_command' => $result['lcd_command'] ? (new GateCommandResource($result['lcd_command']))->resolve($request) : null,
            ],
        ], $statusCode);
    }

    public function scanTicket(GateScanTicketRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateControlService->handleExitTicketScan($device, $request->validated());
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        if (! $result['valid']) {
            return response()->json([
                'status' => 'error',
                'valid' => false,
                'decision' => $result['decision'],
                'reason_code' => $result['reason_code'],
                'message' => $result['message'],
                'data' => [
                    'gate_opened' => false,
                    'command' => $result['command'] ? (new GateCommandResource($result['command']))->resolve($request) : null,
                ],
            ], 422);
        }

        if ($result['payment_required']) {
            return response()->json([
                'status' => 'payment_required',
                'valid' => true,
                'decision' => $result['decision'],
                'reason_code' => $result['reason_code'],
                'message' => $result['message'],
                'data' => [
                    'gate_opened' => false,
                    'payment_required' => true,
                    'amount_due' => (int) ($result['payment']?->amount ?? 0),
                    'payment' => $result['payment'] ? [
                        'payment_reference' => $result['payment']->payment_reference,
                        'gateway_provider' => $result['payment']->gateway_provider,
                        'amount' => (int) $result['payment']->amount,
                        'qr_payload' => $result['payment']->qr_payload,
                        'checkout_url' => $result['payment']->checkout_url,
                        'expires_at' => $result['payment']->expires_at?->toIso8601String(),
                    ] : null,
                    'session' => (new ParkingSessionResource($result['session']))->resolve($request),
                    'command' => (new GateCommandResource($result['command']))->resolve($request),
                ],
            ], 402);
        }

        return response()->json([
            'status' => 'success',
            'valid' => true,
            'decision' => $result['decision'],
            'reason_code' => $result['reason_code'],
            'message' => $result['message'],
            'data' => [
                'gate_opened' => true,
                'payment_required' => false,
                'session' => (new ParkingSessionResource($result['session']))->resolve($request),
                'command' => (new GateCommandResource($result['command']))->resolve($request),
                'lcd_command' => isset($result['lcd_command']) ? (new GateCommandResource($result['lcd_command']))->resolve($request) : null,
            ],
        ], 200);
    }

    public function sensorEvents(GateSensorEventRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateControlService->handleSensorEvent($device, $request->validated());
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Gate sensor event processed cleanly.',
            'data' => [
                'gate_id' => $result['gate']->id,
                'vehicle_present' => (bool) $result['gate']->vehicle_present,
                'sensor_status' => $result['gate']->sensor_status,
                'event_id' => $result['event']->id,
                'completed_session' => $result['completed_session']
                    ? (new ParkingSessionResource($result['completed_session']))->resolve($request)
                    : null,
                'close_command' => $result['close_command']
                    ? (new GateCommandResource($result['close_command']))->resolve($request)
                    : null,
            ],
        ], 201);
    }

    public function scanReservation(GateScanTicketRequest $request): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $result = $this->gateControlService->handleReservationQrScan($device, $request->validated());
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        }

        $statusCode = $result['valid']
            ? 200
            : ($result['manual_review_required'] ? 202 : 422);

        return response()->json([
            'status' => $result['valid'] ? 'success' : ($result['manual_review_required'] ? 'pending_review' : 'error'),
            'valid' => (bool) $result['valid'],
            'decision' => $result['decision'],
            'reason_code' => $result['reason_code'],
            'message' => $result['message'],
            'data' => [
                'gate_opened' => (bool) $result['gate_opened'],
                'manual_review_required' => (bool) $result['manual_review_required'],
                'reservation' => $result['reservation'] ? (new ReservationResource($result['reservation']))->resolve($request) : null,
                'session' => $result['session'] ? (new ParkingSessionResource($result['session']))->resolve($request) : null,
                'ticket' => $result['ticket'] ? (new ParkingTicketResource($result['ticket']))->resolve($request) : null,
                'command' => $result['command'] ? (new GateCommandResource($result['command']))->resolve($request) : null,
            ],
        ], $statusCode);
    }

    public function gateStatus(Request $request, int $id): JsonResponse
    {
        $device = $this->authenticatedDevice($request);

        try {
            $status = $this->gateControlService->getGateStatus($device, $id);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $status,
        ]);
    }

    protected function authenticatedDevice(Request $request): IoTDevice
    {
        $device = $request->attributes->get('iot_device');
        abort_unless($device instanceof IoTDevice, 401, 'Authenticated IoT device context missing.');

        return $device;
    }
}
