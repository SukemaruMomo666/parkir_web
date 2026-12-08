<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\ParkingRate;
use App\Models\Vehicle;
use App\Services\Parking\LocationSearchService;
use App\Services\Parking\ParkingAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PublicParkingController extends Controller
{
    public function __construct(
        protected LocationSearchService $searchService,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function search(Request $request): View
    {
        $result = $this->searchService->search($request->query(), Auth::user(), 24);

        return view('search', [
            'locationsData' => $result['items'],
            'searchMeta' => $result['meta'],
            'cities' => $result['cities'],
            'filters' => $request->query(),
            'updatedAt' => $result['updated_at'],
        ]);
    }

    public function appSearch(Request $request): View
    {
        $user = Auth::user();
        $result = $this->searchService->search($request->query(), $user, 24);
        $defaultVehicle = $user
            ? Vehicle::where('user_id', $user->id)->orderByDesc('is_default')->orderBy('id')->first()
            : null;

        return view('app-search', [
            'locationsData' => $result['items'],
            'searchMeta' => $result['meta'],
            'cities' => $result['cities'],
            'filters' => $request->query(),
            'defaultVehicle' => $defaultVehicle,
            'updatedAt' => $result['updated_at'],
        ]);
    }

    public function locations(Request $request): View
    {
        $result = $this->searchService->search($request->query(), Auth::user(), 24);

        return view('locations', [
            'locationsData' => $result['items'],
            'searchMeta' => $result['meta'],
            'cities' => $result['cities'],
            'filters' => $request->query(),
            'updatedAt' => $result['updated_at'],
        ]);
    }

    public function locationDetail(Request $request): View
    {
        $query = Location::withoutVendorScope()
            ->where('status', 'operational')
            ->with([
                'parkingAreas' => fn ($q) => $q->whereNull('deleted_at')->orderBy('name'),
                'parkingRates' => fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'),
            ]);

        $location = null;
        if ($request->filled('id') && is_numeric($request->query('id'))) {
            $location = (clone $query)->find((int) $request->query('id'));
        } elseif ($request->filled('slug')) {
            $location = (clone $query)->where('slug', (string) $request->query('slug'))->first();
        } elseif ($request->filled('name')) {
            $name = trim((string) $request->query('name'));
            $location = (clone $query)->where('name', 'like', "%{$name}%")->first();
        }

        if (! $location) {
            $location = (clone $query)->orderBy('name')->first();
        }

        $availability = $location
            ? $this->availabilityService->getDetailedLocationAvailability($location)
            : null;

        $rates = $location
            ? ParkingRate::withoutVendorScope()
                ->where('location_id', $location->id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->orderBy('vehicle_type')
                ->get()
            : collect();

        return view('location-detail', [
            'location' => $location,
            'availability' => $availability,
            'rates' => $rates,
            'updatedAt' => $availability['updated_at'] ?? now()->toIso8601String(),
        ]);
    }

    public function apiLocations(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 24)));
        $result = $this->searchService->search($request->query(), Auth::user(), $perPage);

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

    public function apiAvailability(Request $request, int $id): JsonResponse
    {
        $location = Location::withoutVendorScope()
            ->where('status', 'operational')
            ->find($id);

        if (! $location) {
            return response()->json(['status' => 'error', 'message' => 'Operational location not found.'], 404);
        }

        $tz = $location->timezone ?: 'Asia/Jakarta';
        $startAt = $request->filled('start_at') ? Carbon::parse((string) $request->query('start_at'), $tz) : null;
        $endAt = $request->filled('end_at') ? Carbon::parse((string) $request->query('end_at'), $tz) : null;

        return response()->json([
            'status' => 'success',
            'data' => $this->availabilityService->getDetailedLocationAvailability(
                $location,
                $startAt,
                $endAt,
                $request->query('vehicle_category')
            ),
        ]);
    }
}
