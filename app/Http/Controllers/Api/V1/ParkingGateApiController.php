<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IoT\ManualGateCommandRequest;
use App\Http\Requests\Api\StoreParkingGateRequest;
use App\Http\Requests\Api\UpdateParkingGateRequest;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\ParkingGateResource;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Services\IoT\GateCommandService;
use App\Services\Parking\ParkingGateManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingGateApiController extends Controller
{
    public function __construct(
        protected ParkingGateManagementService $gateService,
        protected GateCommandService $gateCommandService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', ParkingGate::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->gateService->paginateForActor($request->user(), $request->query(), $perPage);

        return response()->json([
            'status' => 'success',
            'data' => ParkingGateResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreParkingGateRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', ParkingGate::class);

        $validated = $request->validated();
        $location = Location::withoutVendorScope()->find($validated['location_id']);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $location);

        $gate = $this->gateService->create($request->user(), $location, $validated);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingGateResource($gate))->resolve($request),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $gate = ParkingGate::withoutVendorScope()
            ->with(['location', 'parkingArea', 'associatedDevice'])
            ->find($id);

        if (! $gate) {
            return response()->json(['status' => 'error', 'message' => 'Parking gate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $gate);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingGateResource($gate))->resolve($request),
        ]);
    }

    public function update(UpdateParkingGateRequest $request, int $id): JsonResponse
    {
        $gate = ParkingGate::withoutVendorScope()->find($id);
        if (! $gate) {
            return response()->json(['status' => 'error', 'message' => 'Parking gate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $gate);

        $updated = $this->gateService->update($request->user(), $gate, $request->validated());

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingGateResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $gate = ParkingGate::withoutVendorScope()->find($id);
        if (! $gate) {
            return response()->json(['status' => 'error', 'message' => 'Parking gate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $gate);

        $this->gateService->delete($request->user(), $gate);

        return response()->json([
            'status' => 'success',
            'message' => 'Parking gate deleted successfully.',
        ]);
    }

    public function issueManualCommand(ManualGateCommandRequest $request, int $id): JsonResponse
    {
        $gate = ParkingGate::withoutVendorScope()->find($id);
        if (! $gate) {
            return response()->json(['status' => 'error', 'message' => 'Parking gate not found.'], 404);
        }

        try {
            $result = $this->gateCommandService->issueManualCommand(
                $request->user(),
                $gate,
                (string) $request->validated('command'),
                (string) $request->validated('reason'),
                (bool) $request->validated('safety_acknowledged')
            );
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Manual gate command authorized and queued for controller.',
            'data' => (new GateCommandResource($result['command']))->resolve($request),
        ], 201);
    }
}
