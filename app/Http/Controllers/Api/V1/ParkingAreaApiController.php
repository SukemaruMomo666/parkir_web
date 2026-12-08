<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreParkingAreaRequest;
use App\Http\Requests\Api\UpdateParkingAreaRequest;
use App\Http\Resources\ParkingAreaResource;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Services\Parking\ParkingAreaManagementService;
use App\Services\Parking\ParkingAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingAreaApiController extends Controller
{
    public function __construct(
        protected ParkingAreaManagementService $areaService,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', ParkingArea::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->areaService->paginateForActor($request->user(), $request->query(), $perPage);

        $availByArea = $this->availabilityService->getAreaAvailabilitySummary(
            $paginator->getCollection()->pluck('id')->all()
        );

        $items = $paginator->getCollection()->map(
            fn (ParkingArea $area) => (new ParkingAreaResource($area, $availByArea[$area->id] ?? null))->resolve($request)
        );

        return response()->json([
            'status' => 'success',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreParkingAreaRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', ParkingArea::class);

        $validated = $request->validated();
        $location = Location::withoutVendorScope()->find($validated['location_id']);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $location);

        $area = $this->areaService->create($request->user(), $location, $validated);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingAreaResource($area))->resolve($request),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $area = ParkingArea::withoutVendorScope()
            ->with(['location'])
            ->withCount('parkingSlots')
            ->find($id);

        if (! $area) {
            return response()->json(['status' => 'error', 'message' => 'Parking area not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $area);

        $avail = $this->availabilityService->getAreaAvailabilitySummary([$area->id]);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingAreaResource($area, $avail[$area->id] ?? null))->resolve($request),
        ]);
    }

    public function update(UpdateParkingAreaRequest $request, int $id): JsonResponse
    {
        $area = ParkingArea::withoutVendorScope()->find($id);
        if (! $area) {
            return response()->json(['status' => 'error', 'message' => 'Parking area not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $area);

        $updated = $this->areaService->update($request->user(), $area, $request->validated());

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingAreaResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $area = ParkingArea::withoutVendorScope()->find($id);
        if (! $area) {
            return response()->json(['status' => 'error', 'message' => 'Parking area not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $area);

        $this->areaService->delete($request->user(), $area);

        return response()->json([
            'status' => 'success',
            'message' => 'Parking area deleted successfully.',
        ]);
    }
}
