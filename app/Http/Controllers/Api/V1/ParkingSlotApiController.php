<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreParkingSlotRequest;
use App\Http\Requests\Api\UpdateParkingSlotRequest;
use App\Http\Resources\ParkingSlotResource;
use App\Models\ParkingArea;
use App\Models\ParkingSlot;
use App\Services\Parking\ParkingSlotManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingSlotApiController extends Controller
{
    public function __construct(
        protected ParkingSlotManagementService $slotService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', ParkingSlot::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->slotService->paginateForActor($request->user(), $request->query(), $perPage);

        return response()->json([
            'status' => 'success',
            'data' => ParkingSlotResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreParkingSlotRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', ParkingSlot::class);

        $validated = $request->validated();
        $area = ParkingArea::withoutVendorScope()->find($validated['parking_area_id']);
        if (! $area) {
            return response()->json(['status' => 'error', 'message' => 'Parking area not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $area);

        $slot = $this->slotService->create($request->user(), $area, $validated);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingSlotResource($slot))->resolve($request),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $slot = ParkingSlot::withoutVendorScope()
            ->with(['location', 'parkingArea', 'sensor'])
            ->find($id);

        if (! $slot) {
            return response()->json(['status' => 'error', 'message' => 'Parking slot not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $slot);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingSlotResource($slot))->resolve($request),
        ]);
    }

    public function update(UpdateParkingSlotRequest $request, int $id): JsonResponse
    {
        $slot = ParkingSlot::withoutVendorScope()->find($id);
        if (! $slot) {
            return response()->json(['status' => 'error', 'message' => 'Parking slot not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $slot);

        $updated = $this->slotService->update($request->user(), $slot, $request->validated());

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingSlotResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $slot = ParkingSlot::withoutVendorScope()->find($id);
        if (! $slot) {
            return response()->json(['status' => 'error', 'message' => 'Parking slot not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $slot);

        $this->slotService->delete($request->user(), $slot);

        return response()->json([
            'status' => 'success',
            'message' => 'Parking slot deleted successfully.',
        ]);
    }
}
