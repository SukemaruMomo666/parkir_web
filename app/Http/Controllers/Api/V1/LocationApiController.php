<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreLocationRequest;
use App\Http\Requests\Api\UpdateLocationRequest;
use App\Http\Resources\LocationResource;
use App\Http\Resources\ParkingAreaResource;
use App\Models\Location;
use App\Services\Parking\LocationManagementService;
use App\Services\Parking\ParkingAreaManagementService;
use App\Services\Parking\ParkingAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LocationApiController extends Controller
{
    public function __construct(
        protected LocationManagementService $locationService,
        protected ParkingAreaManagementService $areaService,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', Location::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->locationService->paginateForActor($request->user(), $request->query(), $perPage);

        $availabilityByLoc = $this->availabilityService->getLocationAvailabilitySummary(
            $paginator->getCollection()->pluck('id')->all(),
            $request->query('vehicle_category')
        );

        $items = $paginator->getCollection()->map(
            fn (Location $loc) => (new LocationResource($loc, $availabilityByLoc[$loc->id] ?? null))->resolve($request)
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

    public function store(StoreLocationRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', Location::class);

        $location = $this->locationService->create(
            $request->user(),
            $request->validated(),
            $request->file('photo')
        );

        return response()->json([
            'status' => 'success',
            'data' => (new LocationResource($location))->resolve($request),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()
            ->with(['vendor'])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices'])
            ->find($id);

        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $location);

        $availability = $this->availabilityService->getLocationAvailabilitySummary([$location->id]);

        return response()->json([
            'status' => 'success',
            'data' => (new LocationResource($location, $availability[$location->id] ?? null))->resolve($request),
        ]);
    }

    public function update(UpdateLocationRequest $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()->find($id);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $location);

        $updated = $this->locationService->update(
            $request->user(),
            $location,
            $request->validated(),
            $request->file('photo')
        );

        return response()->json([
            'status' => 'success',
            'data' => (new LocationResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()->find($id);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $location);

        $this->locationService->delete($request->user(), $location);

        return response()->json([
            'status' => 'success',
            'message' => 'Location deleted successfully.',
        ]);
    }

    public function areas(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()->find($id);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $location);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->areaService->paginateForActor(
            $request->user(),
            array_merge($request->query(), ['location_id' => $location->id]),
            $perPage
        );

        $availByArea = $this->availabilityService->getAreaAvailabilitySummary(
            $paginator->getCollection()->pluck('id')->all()
        );

        $items = $paginator->getCollection()->map(
            fn ($area) => (new ParkingAreaResource($area, $availByArea[$area->id] ?? null))->resolve($request)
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
}
