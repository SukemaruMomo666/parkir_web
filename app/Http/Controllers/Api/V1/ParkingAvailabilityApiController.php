<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Services\Parking\ParkingAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingAvailabilityApiController extends Controller
{
    public function __construct(
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function markers(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', Location::class);

        $markers = $this->availabilityService->getMapMarkersForActor($request->user(), $request->query());

        return response()->json([
            'status' => 'success',
            'data' => $markers,
            'meta' => [
                'total' => count($markers),
            ],
        ]);
    }
}
