<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\ParkingRate;
use App\Services\Parking\LocationSearchService;
use App\Services\Parking\ParkingAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingDiscoveryApiController extends Controller
{
    public function __construct(
        protected LocationSearchService $searchService,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function locations(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', Location::class);

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $result = $this->searchService->search($request->query(), $request->user(), $perPage);

        return response()->json([
            'status' => 'success',
            'data' => $result['items'],
            'meta' => array_merge($result['meta'], [
                'cities' => $result['cities'],
                'updated_at' => $result['updated_at'],
                'refresh_mode' => 'polling',
                'polling_interval_seconds' => (int) config('reservation.polling_interval_seconds', 15),
            ]),
        ]);
    }

    public function availability(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()->find($id);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $location);

        $tz = $location->timezone ?: 'Asia/Jakarta';
        $startAt = $request->query('start_at')
            ? Carbon::parse((string) $request->query('start_at'), $tz)
            : null;
        $endAt = $request->query('end_at')
            ? Carbon::parse((string) $request->query('end_at'), $tz)
            : null;

        $data = $this->availabilityService->getDetailedLocationAvailability(
            $location,
            $startAt,
            $endAt,
            $request->query('vehicle_category')
        );

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function rates(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()->find($id);
        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Location not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $location);

        $rates = ParkingRate::withoutVendorScope()
            ->where('location_id', $location->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('vehicle_type')
            ->orderBy('id')
            ->get()
            ->map(fn (ParkingRate $rate) => [
                'id' => $rate->id,
                'location_id' => $rate->location_id,
                'parking_area_id' => $rate->parking_area_id,
                'name' => $rate->name,
                'description' => $rate->description,
                'vehicle_type' => $rate->vehicle_type,
                'pricing_model' => $rate->pricing_model,
                'base_duration_minutes' => (int) $rate->base_duration_minutes,
                'base_fee' => (int) $rate->base_fee,
                'hourly_fee' => (int) $rate->hourly_fee,
                'daily_max_fee' => $rate->daily_max_fee !== null ? (int) $rate->daily_max_fee : null,
                'grace_period_minutes' => (int) $rate->grace_period_minutes,
                'reservation_fee' => (int) ($rate->reservation_fee ?? 0),
                'applicable_days' => $rate->applicable_days,
                'effective_from' => $rate->effective_from?->toIso8601String(),
                'effective_until' => $rate->effective_until?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'status' => 'success',
            'data' => $rates,
            'meta' => [
                'location_id' => $location->id,
                'location_name' => $location->name,
                'total' => count($rates),
            ],
        ]);
    }
}
