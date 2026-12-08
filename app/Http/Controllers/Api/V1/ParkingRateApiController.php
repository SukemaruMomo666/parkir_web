<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreParkingRateRequest;
use App\Http\Requests\Api\UpdateParkingRateRequest;
use App\Http\Resources\ParkingRateHistoryResource;
use App\Http\Resources\ParkingRateResource;
use App\Models\Location;
use App\Models\ParkingRate;
use App\Services\Parking\ParkingRateManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingRateApiController extends Controller
{
    public function __construct(
        protected ParkingRateManagementService $rateService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', ParkingRate::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $this->rateService->paginateForActor($request->user(), $request->query(), $perPage);

        return response()->json([
            'status' => 'success',
            'data' => ParkingRateResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreParkingRateRequest $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', ParkingRate::class);

        $validated = $request->validated();
        $location = Location::withoutVendorScope()->find($validated['location_id']);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $location);

        $rate = $this->rateService->create($request->user(), $location, $validated);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingRateResource($rate))->resolve($request),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $rate = ParkingRate::withoutVendorScope()
            ->with(['location', 'parkingArea'])
            ->withCount('histories')
            ->find($id);

        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Parking rate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $rate);

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingRateResource($rate))->resolve($request),
        ]);
    }

    public function update(UpdateParkingRateRequest $request, int $id): JsonResponse
    {
        $rate = ParkingRate::withoutVendorScope()->find($id);
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Parking rate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $rate);

        $updated = $this->rateService->update($request->user(), $rate, $request->validated());

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingRateResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $rate = ParkingRate::withoutVendorScope()->find($id);
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Parking rate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $rate);

        $this->rateService->delete($request->user(), $rate, $request->input('change_reason'));

        return response()->json([
            'status' => 'success',
            'message' => 'Parking rate deleted successfully.',
        ]);
    }

    public function histories(Request $request, int $id): JsonResponse
    {
        $rate = ParkingRate::withoutVendorScope()->find($id);
        if (! $rate) {
            return response()->json(['status' => 'error', 'message' => 'Parking rate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $rate);

        $histories = $rate->histories()
            ->withoutVendorScope()
            ->with('changedBy')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => ParkingRateHistoryResource::collection($histories)->resolve($request),
        ]);
    }
}
