<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AnprProcessingStatus;
use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Anpr\StoreAnprCaptureRequest;
use App\Http\Resources\AnprCaptureResource;
use App\Http\Resources\AnprRecognitionResource;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingTicketResource;
use App\Jobs\ProcessAnprCaptureJob;
use App\Models\IoTDevice;
use App\Services\Anpr\AnprImageCaptureService;
use App\Services\Anpr\AnprProcessingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class AnprCaptureApiController extends Controller
{
    public function __construct(
        protected AnprImageCaptureService $captureService,
        protected AnprProcessingService $processingService,
    ) {}

    public function store(StoreAnprCaptureRequest $request): JsonResponse
    {
        $device = $request->attributes->get('iot_device');
        abort_unless($device instanceof IoTDevice, 401, 'Authenticated IoT device context missing.');

        $validated = $request->validated();

        try {
            $stored = $this->captureService->storeCapture($device, $request->file('image'), [
                'gate_id' => $validated['gate_id'] ?? null,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
                'captured_at' => $validated['captured_at'] ?? null,
                'sensor_trigger' => $validated['sensor_trigger'] ?? null,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        $capture = $stored['capture'];
        $hints = Arr::only($validated, [
            'provider',
            'plate_number',
            'confidence_score',
            'vehicle_type',
            'parking_area_id',
            'parking_slot_id',
        ]);

        if ($stored['duplicate']) {
            $existingRec = $capture->recognition()
                ->with(['capture', 'location', 'gate', 'iotDevice', 'parkingSession.ticket'])
                ->first();

            return response()->json([
                'status' => 'success',
                'message' => 'Duplicate image capture ignored idempotently.',
                'duplicate' => true,
                'data' => [
                    'capture' => (new AnprCaptureResource($capture))->resolve($request),
                    'recognition' => $existingRec ? (new AnprRecognitionResource($existingRec))->resolve($request) : null,
                ],
            ], $existingRec ? 200 : 202);
        }

        $useQueue = array_key_exists('async', $validated)
            ? (bool) $validated['async']
            : (bool) config('anpr.queue_processing', false);

        if ($useQueue) {
            ProcessAnprCaptureJob::dispatch($capture->id, $hints);

            return response()->json([
                'status' => 'queued',
                'message' => 'Vehicle capture stored securely and queued for ANPR processing.',
                'duplicate' => false,
                'data' => [
                    'capture' => (new AnprCaptureResource($capture))->resolve($request),
                    'recognition' => null,
                ],
            ], 202);
        }

        $processed = $this->processingService->processCapture($capture, $hints);
        $rec = $processed['recognition'];
        $statusVal = $rec->processing_status?->value ?? (string) $rec->processing_status;

        $httpStatus = $statusVal === AnprProcessingStatus::Completed->value ? 201 : 202;

        return response()->json([
            'status' => $statusVal === AnprProcessingStatus::Completed->value ? 'success' : $statusVal,
            'message' => match ($statusVal) {
                AnprProcessingStatus::Completed->value => 'ANPR capture processed and verified.',
                AnprProcessingStatus::Failed->value => 'ANPR recognition failed; fallback to manual review.',
                default => 'ANPR capture stored and held for manual operator review.',
            },
            'duplicate' => false,
            'data' => [
                'capture' => (new AnprCaptureResource($processed['capture']))->resolve($request),
                'recognition' => (new AnprRecognitionResource($rec))->resolve($request),
                'session' => $processed['session'] ? (new ParkingSessionResource($processed['session']))->resolve($request) : null,
                'ticket' => $processed['ticket'] ? (new ParkingTicketResource($processed['ticket']))->resolve($request) : null,
                'open_command' => $processed['open_command'] ? (new GateCommandResource($processed['open_command']))->resolve($request) : null,
                'lcd_command' => $processed['lcd_command'] ? (new GateCommandResource($processed['lcd_command']))->resolve($request) : null,
            ],
        ], $httpStatus);
    }
}
