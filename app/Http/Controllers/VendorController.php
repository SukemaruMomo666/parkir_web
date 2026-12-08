<?php

namespace App\Http\Controllers;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Enums\ParkingSessionStatus;
use App\Enums\TransactionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AnprCapture;
use App\Models\AnprRecognition;
use App\Models\AuditLog;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\GateCommand;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Reservation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Anpr\AnprProcessingService;
use App\Services\IoT\GateCommandService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\IoT\IoTWebPresenter;
use Illuminate\Support\Facades\Storage;
use App\Services\Parking\LocationManagementService;
use App\Services\Parking\ParkingAreaManagementService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingDomainHelper;
use App\Services\Parking\ParkingGateManagementService;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Parking\ParkingRateManagementService;
use App\Services\Parking\ParkingSlotManagementService;
use App\Services\Parking\ParkingWebPresenter;
use App\Services\Parking\TransactionWebPresenter;
use App\Services\Reservation\ReservationService;
use App\Services\VendorService;
use App\Support\Auth\RoleRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VendorController extends Controller
{
    protected VendorService $vendorService;

    public function __construct(
        VendorService $vendorService,
        protected LocationManagementService $locationService,
        protected ParkingAreaManagementService $areaService,
        protected ParkingSlotManagementService $slotService,
        protected ParkingGateManagementService $gateService,
        protected ParkingRateManagementService $rateService,
        protected ParkingAvailabilityService $availabilityService,
        protected ParkingPricingEngine $pricingEngine,
        protected IoTDeviceManagementService $iotDeviceService,
        protected GateCommandService $gateCommandService,
        protected AnprProcessingService $anprProcessingService,
        protected ReservationService $reservationService,
    ) {
        $this->vendorService = $vendorService;
    }

    protected function resolveVendorUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user() ?? Auth::user();

        return $user;
    }

    /**
     * Load all DB facilities scoped to current vendor user for selectors.
     *
     * @return array{models: \Illuminate\Support\Collection<int, Location>, items: array<int, array<string, mixed>>}
     */
    protected function loadVendorFacilities(User $actor): array
    {
        $models = ParkingDomainHelper::scopeQueryForActor(Location::query(), $actor)
            ->with(['parkingAreas'])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices'])
            ->orderBy('name')
            ->get();

        $availByLoc = $this->availabilityService->getLocationAvailabilitySummary($models->pluck('id')->all());
        $items = $models->map(
            fn (Location $loc) => ParkingWebPresenter::vendorLocation($loc, $availByLoc[$loc->id] ?? [])
        )->values()->all();

        return ['models' => $models, 'items' => $items];
    }

    /**
     * Display the Vendor Operations Dashboard (Page 20).
     */
    public function dashboard(Request $request): View
    {
        $facilityId = $request->query('facility', 'all');
        $period = $request->query('period', 'today');

        $tenant = $this->vendorService->getVendorTenant();
        $facilities = $this->vendorService->getFacilities();
        $metrics = $this->vendorService->getDashboardMetrics($facilityId, $period);
        $hourlyTrend = $this->vendorService->getHourlyTrend();
        $gateActivity = $this->vendorService->getRecentGateActivity();
        $alerts = $this->vendorService->getOperationalAlerts();

        // Selected facility object if filtered
        $selectedFacility = null;
        if ($facilityId !== 'all') {
            foreach ($facilities as $f) {
                if ($f['id'] === $facilityId) {
                    $selectedFacility = $f;
                    break;
                }
            }
        }

        return view('vendor.dashboard', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'metrics' => $metrics,
            'hourlyTrend' => $hourlyTrend,
            'gateActivity' => $gateActivity,
            'alerts' => $alerts,
            'currentFacility' => $facilityId,
            'currentPeriod' => $period,
        ]);
    }

    /**
     * API endpoint for live telemetry refresh.
     */
    public function apiStats(Request $request): JsonResponse
    {
        $facilityId = $request->query('facility', 'all');
        $period = $request->query('period', 'today');

        $metrics = $this->vendorService->getDashboardMetrics($facilityId, $period);
        $gateActivity = $this->vendorService->getRecentGateActivity();

        return response()->json([
            'success' => true,
            'metrics' => $metrics,
            'recent_activity' => array_slice($gateActivity, 0, 4),
            'timestamp' => date('d M Y, H:i') . ' WIB',
        ]);
    }

    /**
     * Display the Vendor Locations Management page (Page 21).
     */
    public function locations(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', 'all'),
            'city' => (string) $request->query('city', 'all'),
            'type' => (string) $request->query('type', 'all'),
            'sort' => (string) $request->query('sort', 'name_asc'),
        ];

        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $allVendorLocations = ParkingDomainHelper::scopeQueryForActor(Location::query(), $actor)->get();
        $cities = $allVendorLocations->pluck('city')->filter()->unique()->sort()->values()->all();

        $paginator = $this->locationService->paginateForActor($actor, $filters, 12);
        $locModels = $paginator->getCollection();
        $locModels->load(['parkingAreas']);

        $availByLoc = $this->availabilityService->getLocationAvailabilitySummary($locModels->pluck('id')->all());
        $locations = $locModels->map(
            fn (Location $loc) => ParkingWebPresenter::vendorLocation($loc, $availByLoc[$loc->id] ?? [])
        )->values()->all();

        $allAvail = $this->availabilityService->getLocationAvailabilitySummary($allVendorLocations->pluck('id')->all());
        $totalCapacity = (int) $allVendorLocations->sum('total_capacity');
        $totalAvailable = array_sum(array_column($allAvail, 'available_slots'));
        $totalOccupied = array_sum(array_column($allAvail, 'occupied_slots'));
        $totalManaged = array_sum(array_column($allAvail, 'managed_slots'));
        $occBase = $totalManaged > 0 ? $totalManaged : max(1, $totalCapacity);

        $metrics = [
            'total_locations' => $allVendorLocations->count(),
            'operational_locations' => $allVendorLocations->where('status', 'operational')->count(),
            'attention_locations' => $allVendorLocations->where('status', 'attention')->count(),
            'maintenance_locations' => $allVendorLocations->where('status', 'maintenance')->count(),
            'total_capacity' => $totalCapacity,
            'total_available' => $totalAvailable,
            'avg_occupancy_rate' => $totalManaged > 0 ? round(($totalOccupied / $occBase) * 100, 1) : 0.0,
        ];

        return view('vendor.locations', [
            'tenant' => $tenant,
            'locations' => $locations,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'cities' => $cities,
            'activeNav' => 'locations',
        ]);
    }

    /**
     * Store a newly created parking facility for this vendor.
     */
    public function storeLocation(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        Gate::forUser($actor)->authorize('create', Location::class);

        $photoMax = (int) config('parking.photo_upload.max_kb', 2048);
        $photoMimes = implode(',', config('parking.photo_upload.mimes', ['jpg', 'jpeg', 'png', 'webp']));

        $validated = $request->validate([
            'name' => 'required|string|min:3|max:150',
            'code' => 'nullable|string|max:32',
            'description' => 'nullable|string|max:2000',
            'city' => 'required|string|max:80',
            'province' => 'nullable|string|max:80',
            'address' => 'required|string|min:5|max:500',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'timezone' => 'nullable|timezone',
            'zone' => 'nullable|string|max:100',
            'total_capacity' => 'required|integer|min:1|max:50000',
            'operating_hours' => 'nullable|string|max:50',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:32',
            'status' => 'nullable|string|max:32',
            'photo' => "nullable|file|image|mimes:{$photoMimes}|max:{$photoMax}",
        ]);

        // Vendor cannot specify vendor_id via web payload
        unset($validated['vendor_id']);

        $created = $this->locationService->create($actor, $validated, $request->file('photo'));

        return redirect()->route('vendor.locations')
            ->with('success', "Parking facility '{$created->name}' ({$created->code}) was registered successfully.");
    }

    /**
     * Update an authorized location's configuration.
     */
    public function updateLocation(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $location = Location::withoutVendorScope()->find((int) $id);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->route('vendor.locations')
                ->with('error', 'Location not found or not authorized under your vendor tenancy.');
        }

        Gate::forUser($actor)->authorize('update', $location);

        $photoMax = (int) config('parking.photo_upload.max_kb', 2048);
        $photoMimes = implode(',', config('parking.photo_upload.mimes', ['jpg', 'jpeg', 'png', 'webp']));

        $validated = $request->validate([
            'name' => 'required|string|min:3|max:150',
            'description' => 'nullable|string|max:2000',
            'city' => 'required|string|max:80',
            'province' => 'nullable|string|max:80',
            'address' => 'required|string|min:5|max:500',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'timezone' => 'nullable|timezone',
            'zone' => 'nullable|string|max:100',
            'total_capacity' => 'required|integer|min:1|max:50000',
            'operating_hours' => 'nullable|string|max:50',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:32',
            'status' => 'required|string|max:32',
            'photo' => "nullable|file|image|mimes:{$photoMimes}|max:{$photoMax}",
        ]);

        unset($validated['vendor_id']);

        $updated = $this->locationService->update($actor, $location, $validated, $request->file('photo'));

        return redirect()->route('vendor.locations')
            ->with('success', "Location '{$updated->name}' configuration updated successfully.");
    }

    /**
     * Toggle operational status (e.g. set Maintenance or Optimal).
     */
    public function toggleLocationStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $location = Location::withoutVendorScope()->find((int) $id);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->route('vendor.locations')
                ->with('error', 'Location not found or not authorized.');
        }

        Gate::forUser($actor)->authorize('update', $location);

        $validated = $request->validate([
            'status' => 'required|string|max:32',
        ]);

        $updated = $this->locationService->updateStatus($actor, $location, $validated['status']);
        $label = ParkingDomainHelper::locationVendorLabel($updated->status);

        return redirect()->route('vendor.locations')
            ->with('success', "Operational status for '{$updated->name}' changed to {$label}.");
    }

    /**
     * Soft-delete a vendor location when safe.
     */
    public function destroyLocation(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $location = Location::withoutVendorScope()->find((int) $id);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->route('vendor.locations')
                ->with('error', 'Location not found or not authorized.');
        }

        Gate::forUser($actor)->authorize('delete', $location);

        try {
            $name = $location->name;
            $this->locationService->delete($actor, $location);

            return redirect()->route('vendor.locations')
                ->with('success', "Location '{$name}' archived successfully.");
        } catch (ValidationException $e) {
            return redirect()->route('vendor.locations')
                ->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * API endpoint to get details of a single authorized location.
     */
    public function apiLocation(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $location = Location::withoutVendorScope()
            ->with(['parkingAreas'])
            ->withCount(['parkingAreas', 'parkingGates', 'iotDevices'])
            ->find((int) $id);

        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Location not found or not authorized.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $location);

        $avail = $this->availabilityService->getLocationAvailabilitySummary([$location->id]);

        return response()->json([
            'success' => true,
            'location' => ParkingWebPresenter::vendorLocation($location, $avail[$location->id] ?? []),
        ]);
    }

    /**
     * Display the Vendor Parking Area Management page (Page 22).
     */
    public function areas(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $loaded = $this->loadVendorFacilities($actor);
        $facilities = $loaded['items'];

        if (empty($facilities)) {
            return view('vendor.areas', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => '',
                'areas' => [],
                'metrics' => [
                    'total_areas' => 0,
                    'active_areas' => 0,
                    'optimal_areas' => 0,
                    'allocated_capacity' => 0,
                    'facility_capacity' => 0,
                    'allocation_rate' => 0,
                    'is_fully_allocated' => false,
                    'total_available' => 0,
                    'total_occupied' => 0,
                    'occupancy_rate' => 0,
                ],
                'floors' => [],
                'filters' => [
                    'q' => '',
                    'type' => 'all',
                    'vehicle_category' => 'all',
                    'status' => 'all',
                    'floor' => 'all',
                    'sort' => 'name_asc',
                ],
                'activeNav' => 'areas',
            ]);
        }

        $requestedFacilityId = (string) $request->query('facility', $facilities[0]['id']);
        $selectedFacility = collect($facilities)->firstWhere('id', $requestedFacilityId) ?? $facilities[0];
        $facilityId = $selectedFacility['id'];

        $filters = [
            'location_id' => (int) $facilityId,
            'q' => (string) $request->query('q', ''),
            'type' => (string) $request->query('type', 'all'),
            'vehicle_category' => (string) $request->query('vehicle_category', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'floor' => (string) $request->query('floor', 'all'),
            'sort' => (string) $request->query('sort', 'name_asc'),
        ];

        $areaModels = $this->areaService->listForActor($actor, $filters);
        $availByArea = $this->availabilityService->getAreaAvailabilitySummary($areaModels->pluck('id')->all());
        $areas = $areaModels->map(
            fn (ParkingArea $area) => ParkingWebPresenter::vendorArea($area, $availByArea[$area->id] ?? [])
        )->values()->all();

        $allFacilityAreas = ParkingArea::withoutVendorScope()
            ->where('location_id', (int) $facilityId)
            ->get();
        $floors = $allFacilityAreas->pluck('floor_label')->filter()->unique()->sort()->values()->all();

        $allocatedCapacity = (int) $allFacilityAreas->sum('capacity');
        $facilityCapacity = (int) $selectedFacility['total_capacity'];
        $totalAvailable = array_sum(array_column($areas, 'available'));
        $totalOccupied = array_sum(array_column($areas, 'occupied'));
        $managedTotal = array_sum(array_column($availByArea, 'managed_slots'));

        $activeAreasCount = $allFacilityAreas->where('status', 'active')->count();
        $metrics = [
            'total_areas' => $allFacilityAreas->count(),
            'active_areas' => $activeAreasCount,
            'optimal_areas' => $activeAreasCount,
            'allocated_capacity' => $allocatedCapacity,
            'facility_capacity' => $facilityCapacity,
            'allocation_rate' => $facilityCapacity > 0 ? round(($allocatedCapacity / $facilityCapacity) * 100, 1) : 100,
            'is_fully_allocated' => $facilityCapacity > 0 && $allocatedCapacity === $facilityCapacity,
            'total_available' => $totalAvailable,
            'total_occupied' => $totalOccupied,
            'occupancy_rate' => $managedTotal > 0 ? round(($totalOccupied / $managedTotal) * 100, 1) : 0.0,
        ];

        return view('vendor.areas', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areas' => $areas,
            'metrics' => $metrics,
            'floors' => $floors,
            'filters' => $filters,
            'activeNav' => 'areas',
        ]);
    }

    /**
     * Store a newly created parking area for a facility.
     */
    public function storeParkingArea(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        Gate::forUser($actor)->authorize('create', ParkingArea::class);

        $categories = implode(',', array_keys(config('parking.vehicle_categories', [])));
        $validated = $request->validate([
            'facility_id' => 'required|integer|exists:locations,id',
            'name' => 'required|string|min:2|max:100',
            'code' => 'nullable|string|max:32',
            'floor' => 'required|string|max:50',
            'type' => 'required|string|max:64',
            'vehicle_category' => "nullable|string|in:{$categories}",
            'capacity' => 'required|integer|min:1|max:50000',
            'status' => 'required|string|max:32',
            'description' => 'nullable|string|max:1000',
            'gates_assigned' => 'nullable|string|max:255',
        ]);

        $location = Location::withoutVendorScope()->find((int) $validated['facility_id']);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->route('vendor.areas')
                ->with('error', 'Unauthorized facility selected.');
        }

        Gate::forUser($actor)->authorize('update', $location);

        try {
            $newArea = $this->areaService->create($actor, $location, $validated);

            return redirect()->route('vendor.areas', ['facility' => $location->id])
                ->with('success', "Parking area '{$newArea->name}' ({$newArea->code}) configured successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->validator);
        }
    }

    /**
     * Update an authorized parking area.
     */
    public function updateParkingArea(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $area = ParkingArea::withoutVendorScope()->find((int) $id);
        if (! $area || ! $actor->belongsToVendor($area->vendor_id)) {
            return redirect()->route('vendor.areas')
                ->with('error', 'Parking area not found or not authorized.');
        }

        Gate::forUser($actor)->authorize('update', $area);

        $categories = implode(',', array_keys(config('parking.vehicle_categories', [])));
        $validated = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'floor' => 'required|string|max:50',
            'type' => 'required|string|max:64',
            'vehicle_category' => "nullable|string|in:{$categories}",
            'capacity' => 'required|integer|min:1|max:50000',
            'status' => 'required|string|max:32',
            'description' => 'nullable|string|max:1000',
            'gates_assigned' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->areaService->update($actor, $area, $validated);

            return redirect()->route('vendor.areas', ['facility' => $area->location_id])
                ->with('success', "Parking area '{$updated->name}' updated successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->validator);
        }
    }

    /**
     * Toggle or update a parking area operational status.
     */
    public function toggleParkingAreaStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $area = ParkingArea::withoutVendorScope()->find((int) $id);
        if (! $area || ! $actor->belongsToVendor($area->vendor_id)) {
            return redirect()->route('vendor.areas')
                ->with('error', 'Parking area not found or not authorized.');
        }

        Gate::forUser($actor)->authorize('update', $area);

        $validated = $request->validate([
            'status' => 'required|string|max:32',
        ]);

        $updated = $this->areaService->updateStatus($actor, $area, $validated['status']);
        $label = ParkingDomainHelper::areaVendorLabel($updated->status);

        return redirect()->route('vendor.areas', ['facility' => $area->location_id])
            ->with('success', "Operational status for area '{$updated->name}' changed to {$label}.");
    }

    /**
     * Soft-delete a parking area.
     */
    public function destroyParkingArea(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $area = ParkingArea::withoutVendorScope()->find((int) $id);
        if (! $area || ! $actor->belongsToVendor($area->vendor_id)) {
            return redirect()->route('vendor.areas')
                ->with('error', 'Parking area not found or not authorized.');
        }

        Gate::forUser($actor)->authorize('delete', $area);

        try {
            $locationId = $area->location_id;
            $name = $area->name;
            $this->areaService->delete($actor, $area);

            return redirect()->route('vendor.areas', ['facility' => $locationId])
                ->with('success', "Parking area '{$name}' removed successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * API endpoint to get details of a single parking area.
     */
    public function apiParkingArea(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $area = ParkingArea::withoutVendorScope()->withCount('parkingSlots')->find((int) $id);
        if (! $area || ! $actor->belongsToVendor($area->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Parking area not found or not authorized.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $area);

        $avail = $this->availabilityService->getAreaAvailabilitySummary([$area->id]);

        return response()->json([
            'success' => true,
            'area' => ParkingWebPresenter::vendorArea($area, $avail[$area->id] ?? []),
        ]);
    }

    /**
     * Display the Vendor Operational Parking Map (Page 23) with OpenStreetMap + floor schematic.
     */
    public function parkingMap(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $loaded = $this->loadVendorFacilities($actor);
        $facilities = $loaded['items'];

        $vehicleCategory = (string) $request->query('vehicle_category', 'all');
        $locationsGeo = $this->availabilityService->getMapMarkersForActor($actor, [
            'vehicle_category' => $vehicleCategory,
        ]);

        if (empty($facilities)) {
            return view('vendor.map', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => '',
                'areaId' => '',
                'areas' => [],
                'selectedArea' => null,
                'mapData' => null,
                'locationsGeo' => [],
                'vehicleCategory' => $vehicleCategory,
                'activeNav' => 'map',
            ]);
        }

        $requestedFacilityId = (string) $request->query('facility', $facilities[0]['id']);
        $selectedFacility = collect($facilities)->firstWhere('id', $requestedFacilityId) ?? $facilities[0];
        $facilityId = $selectedFacility['id'];

        $areaModels = $this->areaService->listForActor($actor, ['location_id' => (int) $facilityId]);
        $availByArea = $this->availabilityService->getAreaAvailabilitySummary($areaModels->pluck('id')->all(), $vehicleCategory);
        $areas = $areaModels->map(
            fn (ParkingArea $area) => ParkingWebPresenter::vendorArea($area, $availByArea[$area->id] ?? [])
        )->values()->all();

        $requestedAreaId = $request->query('area');
        $selectedArea = $requestedAreaId
            ? (collect($areas)->firstWhere('id', (string) $requestedAreaId) ?? ($areas[0] ?? null))
            : ($areas[0] ?? null);

        $slots = [];
        if ($selectedArea) {
            $slotModels = ParkingSlot::withoutVendorScope()
                ->where('parking_area_id', (int) $selectedArea['id'])
                ->when($vehicleCategory !== 'all', fn ($q) => $q->where('vehicle_type', ParkingDomainHelper::normalizeVehicleCategory($vehicleCategory)))
                ->with(['parkingArea', 'sensor', 'activeSessions'])
                ->orderBy('slot_code')
                ->get();

            $slots = $slotModels->map(fn (ParkingSlot $slot) => ParkingWebPresenter::vendorSlot($slot))->values()->all();
        }

        $availCount = collect($slots)->where('status', 'available')->where('is_active', true)->count();
        $occCount = collect($slots)->where('status', 'occupied')->count();
        $resCount = collect($slots)->where('status', 'reserved')->count();
        $maintCount = collect($slots)->filter(fn ($s) => in_array($s['status'], ['maintenance', 'disabled'], true) || ! $s['is_active'])->count();

        $mapData = [
            'facility_id' => $facilityId,
            'areas' => $areas,
            'selected_area' => $selectedArea,
            'slots' => $slots,
            'summary' => [
                'total_slots' => count($slots),
                'available_count' => $availCount,
                'occupied_count' => $occCount,
                'reserved_count' => $resCount,
                'maintenance_count' => $maintCount,
            ],
            'last_updated' => now()->format('d M Y, H:i') . ' WIB',
        ];

        return view('vendor.map', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areaId' => $selectedArea['id'] ?? '',
            'areas' => $areas,
            'selectedArea' => $selectedArea,
            'mapData' => $mapData,
            'locationsGeo' => $locationsGeo,
            'vehicleCategory' => $vehicleCategory,
            'activeNav' => 'map',
        ]);
    }

    /**
     * API endpoint to get JSON map layout & slots telemetry for an authorized facility and area.
     */
    public function apiMapData(Request $request, string $facilityId): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $location = Location::withoutVendorScope()->find((int) $facilityId);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Facility not found or not authorized under your vendor tenancy.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $location);

        $areaId = $request->query('area');
        $slotModels = ParkingSlot::withoutVendorScope()
            ->where('location_id', $location->id)
            ->when($areaId && $areaId !== 'all', fn ($q) => $q->where('parking_area_id', (int) $areaId))
            ->with(['parkingArea', 'sensor', 'activeSessions'])
            ->orderBy('slot_code')
            ->get();

        $slots = $slotModels->map(fn (ParkingSlot $s) => ParkingWebPresenter::vendorSlot($s))->values()->all();

        return response()->json([
            'success' => true,
            'data' => [
                'facility_id' => (string) $location->id,
                'slots' => $slots,
                'availability' => $this->availabilityService->getLocationAvailabilitySummary([$location->id])[$location->id] ?? null,
            ],
            'timestamp' => now()->format('d M Y, H:i') . ' WIB',
        ]);
    }

    /**
     * Display the Vendor Parking Slots Management page (Page 24).
     */
    public function slots(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $loaded = $this->loadVendorFacilities($actor);
        $facilities = $loaded['items'];
        $iotDevices = IoTDevice::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->orderBy('device_code')
            ->get();

        if (empty($facilities)) {
            return view('vendor.slots', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => '',
                'areas' => [],
                'selectedArea' => null,
                'areaId' => 'all',
                'slots' => [],
                'iotDevices' => $iotDevices,
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 0,
                    'per_page' => 15,
                    'from' => 0,
                    'to' => 0,
                ],
                'metrics' => [
                    'total_slots' => 0,
                    'available_count' => 0,
                    'occupied_count' => 0,
                    'reserved_count' => 0,
                    'maintenance_count' => 0,
                    'operational_count' => 0,
                    'decommissioned_count' => 0,
                    'occupancy_rate' => 0,
                    'ev_count' => 0,
                    'vip_count' => 0,
                    'motorcycle_count' => 0,
                    'standard_count' => 0,
                ],
                'filters' => [
                    'q' => '',
                    'category' => 'all',
                    'operational_status' => 'all',
                    'occupancy_status' => 'all',
                    'sort' => 'code_asc',
                ],
                'hasActiveFilters' => false,
                'activeNav' => 'slots',
            ]);
        }

        $requestedFacilityId = (string) $request->query('facility', $facilities[0]['id']);
        $selectedFacility = collect($facilities)->firstWhere('id', $requestedFacilityId) ?? $facilities[0];
        $facilityId = $selectedFacility['id'];

        $areaModels = $this->areaService->listForActor($actor, ['location_id' => (int) $facilityId]);
        $availByArea = $this->availabilityService->getAreaAvailabilitySummary($areaModels->pluck('id')->all());
        $areas = $areaModels->map(fn (ParkingArea $a) => ParkingWebPresenter::vendorArea($a, $availByArea[$a->id] ?? []))->values()->all();

        $areaId = (string) $request->query('area', 'all');
        $selectedArea = $areaId !== 'all' ? collect($areas)->firstWhere('id', $areaId) : null;

        $filters = [
            'location_id' => (int) $facilityId,
            'parking_area_id' => $areaId,
            'q' => trim((string) $request->query('q', '')),
            'category' => (string) $request->query('category', 'all'),
            'operational_status' => (string) $request->query('operational_status', 'all'),
            'occupancy_status' => (string) $request->query('occupancy_status', 'all'),
            'sort' => (string) $request->query('sort', 'code_asc'),
        ];

        $serviceFilters = $filters;
        if ($filters['category'] !== 'all') {
            $serviceFilters['vehicle_category'] = $filters['category'];
        }
        if ($filters['occupancy_status'] !== 'all') {
            $serviceFilters['slot_status'] = $filters['occupancy_status'];
        } elseif ($filters['operational_status'] !== 'all' && $filters['operational_status'] !== 'Operational') {
            $serviceFilters['slot_status'] = $filters['operational_status'];
        }

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['category'] !== 'all')
            || ($filters['operational_status'] !== 'all')
            || ($filters['occupancy_status'] !== 'all')
            || ($areaId !== 'all')
            || ($filters['sort'] !== 'code_asc');

        $paginator = $this->slotService->paginateForActor($actor, $serviceFilters, 15);
        $slots = $paginator->getCollection()->map(
            fn (ParkingSlot $slot) => ParkingWebPresenter::vendorSlot($slot)
        )->values()->all();

        $allSlotsInScope = ParkingSlot::withoutVendorScope()
            ->where('location_id', (int) $facilityId)
            ->when($areaId !== 'all', fn ($q) => $q->where('parking_area_id', (int) $areaId))
            ->get();

        $totalSlots = $allSlotsInScope->count();
        $occupiedCount = $allSlotsInScope->where('occupancy_status', 'occupied')->count();
        $metrics = [
            'total_slots' => $totalSlots,
            'available_count' => $allSlotsInScope->where('occupancy_status', 'available')->where('is_active', true)->count(),
            'occupied_count' => $occupiedCount,
            'reserved_count' => $allSlotsInScope->where('occupancy_status', 'reserved')->count(),
            'maintenance_count' => $allSlotsInScope->filter(fn ($s) => in_array($s->occupancy_status, ['maintenance', 'disabled'], true) || ! $s->is_active)->count(),
            'operational_count' => $allSlotsInScope->where('is_active', true)->whereNotIn('occupancy_status', ['maintenance', 'disabled'])->count(),
            'decommissioned_count' => $allSlotsInScope->where('is_active', false)->count(),
            'occupancy_rate' => $totalSlots > 0 ? round(($occupiedCount / $totalSlots) * 100, 1) : 0.0,
            'ev_count' => $allSlotsInScope->where('vehicle_type', 'ev')->count(),
            'vip_count' => $allSlotsInScope->where('vehicle_type', 'suv')->count(),
            'motorcycle_count' => $allSlotsInScope->where('vehicle_type', 'motorcycle')->count(),
            'standard_count' => $allSlotsInScope->where('vehicle_type', 'car')->count(),
        ];

        return view('vendor.slots', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areas' => $areas,
            'selectedArea' => $selectedArea,
            'areaId' => $areaId,
            'slots' => $slots,
            'iotDevices' => $iotDevices,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'slots',
        ]);
    }

    /**
     * Store a newly created parking slot.
     */
    public function storeSlot(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        Gate::forUser($actor)->authorize('create', ParkingSlot::class);

        $validated = $request->validate([
            'facility_id' => 'required|integer|exists:locations,id',
            'area_id' => 'required|integer|exists:parking_areas,id',
            'code' => 'required|string|max:32',
            'slot_number' => 'nullable|string|max:32',
            'category' => 'required|string|max:32',
            'operational_status' => 'required|string|max:32',
            'iot_device_id' => 'nullable|integer|exists:iot_devices,id',
            'maintenance_note' => 'nullable|string|max:1000',
        ]);

        $area = ParkingArea::withoutVendorScope()->find((int) $validated['area_id']);
        if (! $area || ! $actor->belongsToVendor($area->vendor_id)) {
            return redirect()->back()->withInput()->with('error', 'Unauthorized parking area selected.');
        }

        Gate::forUser($actor)->authorize('update', $area);

        try {
            $slot = $this->slotService->create($actor, $area, [
                'slot_code' => $validated['code'],
                'slot_number' => $validated['slot_number'] ?? $validated['code'],
                'vehicle_category' => $validated['category'],
                'slot_status' => $validated['operational_status'],
                'iot_device_id' => $validated['iot_device_id'] ?? null,
                'maintenance_note' => $validated['maintenance_note'] ?? null,
            ]);

            return redirect()->route('vendor.slots', [
                'facility' => $area->location_id,
                'area' => $area->id,
            ])->with('success', "Parking space '{$slot->slot_code}' was successfully created.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Update an existing parking slot.
     */
    public function updateSlot(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $slot = ParkingSlot::withoutVendorScope()->find((int) $id);
        if (! $slot || ! $actor->belongsToVendor($slot->vendor_id)) {
            return redirect()->back()->with('error', 'Parking space record not found.');
        }

        Gate::forUser($actor)->authorize('update', $slot);

        $validated = $request->validate([
            'code' => 'required|string|max:32',
            'slot_number' => 'nullable|string|max:32',
            'area_id' => 'required|integer|exists:parking_areas,id',
            'category' => 'required|string|max:32',
            'operational_status' => 'required|string|max:32',
            'iot_device_id' => 'nullable|integer|exists:iot_devices,id',
            'maintenance_note' => 'nullable|string|max:1000',
        ]);

        try {
            $updated = $this->slotService->update($actor, $slot, [
                'slot_code' => $validated['code'],
                'slot_number' => $validated['slot_number'] ?? $validated['code'],
                'vehicle_category' => $validated['category'],
                'slot_status' => $validated['operational_status'],
                'iot_device_id' => $validated['iot_device_id'] ?? null,
                'maintenance_note' => $validated['maintenance_note'] ?? null,
            ]);

            return redirect()->route('vendor.slots', [
                'facility' => $updated->location_id,
                'area' => $updated->parking_area_id,
            ])->with('success', "Parking space '{$updated->slot_code}' configuration updated successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Quick toggle parking slot operational status.
     */
    public function toggleSlotStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $slot = ParkingSlot::withoutVendorScope()->find((int) $id);
        if (! $slot || ! $actor->belongsToVendor($slot->vendor_id)) {
            return redirect()->back()->with('error', 'Parking space record not found.');
        }

        Gate::forUser($actor)->authorize('update', $slot);

        $validated = $request->validate([
            'status' => 'required|string|max:32',
        ]);

        try {
            $updated = $this->slotService->transitionStatus($actor, $slot, $validated['status']);

            return redirect()->back()->with('success', "Operational status for space '{$updated->slot_code}' changed to {$updated->occupancy_status}.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Delete or archive an authorized parking slot.
     */
    public function destroySlot(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $slot = ParkingSlot::withoutVendorScope()->find((int) $id);
        if (! $slot || ! $actor->belongsToVendor($slot->vendor_id)) {
            return redirect()->back()->with('error', 'Parking space record not found.');
        }

        Gate::forUser($actor)->authorize('delete', $slot);

        try {
            $code = $slot->slot_code;
            $this->slotService->delete($actor, $slot);

            return redirect()->back()->with('success', "Parking space '{$code}' removed successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * API endpoint to get details of a single parking space.
     */
    public function apiSlot(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $slot = ParkingSlot::withoutVendorScope()
            ->with(['location', 'parkingArea', 'sensor', 'activeSessions'])
            ->find((int) $id);

        if (! $slot || ! $actor->belongsToVendor($slot->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Parking space record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $slot);

        return response()->json([
            'success' => true,
            'slot' => ParkingWebPresenter::vendorSlot($slot),
        ]);
    }

    /**
     * Display the Vendor Gates Management & Monitoring page (Page 25).
     */
    public function gates(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $loaded = $this->loadVendorFacilities($actor);
        $facilities = $loaded['items'];
        $iotDevices = IoTDevice::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->orderBy('device_code')
            ->get();

        if (empty($facilities)) {
            return view('vendor.gates', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => 'all',
                'areas' => [],
                'gates' => [],
                'iotDevices' => $iotDevices,
                'recentLogs' => [],
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 0,
                    'per_page' => 10,
                    'from' => 0,
                    'to' => 0,
                ],
                'metrics' => [
                    'total_gates' => 0,
                    'online_count' => 0,
                    'offline_count' => 0,
                    'degraded_count' => 0,
                    'operational_count' => 0,
                    'maintenance_count' => 0,
                    'fault_count' => 0,
                    'today_cycles_total' => 0,
                    'health_rate' => 100,
                    'last_sync' => now()->format('d M Y, H:i') . ' WIB',
                ],
                'filters' => [
                    'q' => '',
                    'direction' => 'all',
                    'connectivity' => 'all',
                    'operational_status' => 'all',
                    'barrier_type' => 'all',
                    'sort' => 'code_asc',
                ],
                'hasActiveFilters' => false,
                'activeNav' => 'gates',
            ]);
        }

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = $facilityId !== 'all' ? collect($facilities)->firstWhere('id', $facilityId) : null;
        if ($facilityId !== 'all' && ! $selectedFacility) {
            $facilityId = 'all';
        }

        $areaModels = $this->areaService->listForActor($actor, $facilityId !== 'all' ? ['location_id' => (int) $facilityId] : []);
        $areas = $areaModels->map(fn (ParkingArea $a) => ParkingWebPresenter::vendorArea($a))->values()->all();

        $filters = [
            'location_id' => $facilityId,
            'q' => trim((string) $request->query('q', '')),
            'direction' => (string) $request->query('direction', 'all'),
            'connectivity' => (string) $request->query('connectivity', 'all'),
            'operational_status' => (string) $request->query('operational_status', 'all'),
            'barrier_type' => (string) $request->query('barrier_type', 'all'),
            'sort' => (string) $request->query('sort', 'code_asc'),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['direction'] !== 'all')
            || ($filters['connectivity'] !== 'all')
            || ($filters['operational_status'] !== 'all')
            || ($filters['barrier_type'] !== 'all')
            || ($filters['sort'] !== 'code_asc');

        $paginator = $this->gateService->paginateForActor($actor, $filters, 10);
        $gateModels = $paginator->getCollection();
        $gateModels->load(['latestCommand', 'iotDevices']);

        $todayCyclesByGate = GateCommand::withoutVendorScope()
            ->whereIn('gate_id', $gateModels->pluck('id')->all())
            ->where('command_type', 'OPEN_GATE')
            ->where('status', 'executed')
            ->whereDate('executed_at', now()->toDateString())
            ->selectRaw('gate_id, COUNT(*) as cnt')
            ->groupBy('gate_id')
            ->pluck('cnt', 'gate_id');

        $pagedGates = $gateModels->map(
            fn (ParkingGate $g) => ParkingWebPresenter::vendorGate($g, (int) ($todayCyclesByGate[$g->id] ?? 0))
        )->values()->all();

        $allVendorGates = ParkingDomainHelper::scopeQueryForActor(ParkingGate::query(), $actor)
            ->with(['associatedDevice', 'iotDevices'])
            ->when($facilityId !== 'all', fn ($q) => $q->where('location_id', (int) $facilityId))
            ->get();

        $totalGates = $allVendorGates->count();
        $onlineCount = $allVendorGates->filter(function (ParkingGate $g) {
            $dev = $g->associatedDevice ?? $g->iotDevices->first();

            return $dev
                ? $dev->computedConnectionStatus() === DeviceConnectionStatus::Online
                : $g->connection_status === 'online';
        })->count();
        $metrics = [
            'total_gates' => $totalGates,
            'online_count' => $onlineCount,
            'offline_count' => $totalGates - $onlineCount,
            'degraded_count' => $allVendorGates->filter(function (ParkingGate $g) {
                $dev = $g->associatedDevice ?? $g->iotDevices->first();

                return $dev
                    ? $dev->computedConnectionStatus() === DeviceConnectionStatus::Degraded
                    : $g->connection_status === 'degraded';
            })->count(),
            'operational_count' => $allVendorGates->where('operational_status', 'operational')->count(),
            'maintenance_count' => $allVendorGates->where('operational_status', 'maintenance')->count(),
            'fault_count' => $allVendorGates->where('operational_status', 'fault')->count(),
            'today_cycles_total' => (int) $todayCyclesByGate->sum(),
            'health_rate' => $totalGates > 0 ? round(($onlineCount / $totalGates) * 100, 1) : 100,
            'last_sync' => now()->setTimezone('Asia/Jakarta')->format('d M Y, H:i:s') . ' WIB',
        ];

        $gateEventLogs = GateEvent::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->when($facilityId !== 'all', fn ($q) => $q->where('location_id', (int) $facilityId))
            ->with(['gate'])
            ->orderByDesc('occurred_at')
            ->limit(10)
            ->get()
            ->map(fn (GateEvent $ev) => [
                'timestamp' => $ev->occurred_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-',
                'sort_ts' => $ev->occurred_at?->timestamp ?? 0,
                'gate_code' => $ev->gate?->code ?? 'GATE',
                'event_type' => $ev->event_type,
                'description' => $ev->payload_json['description'] ?? ($ev->plate_number ? "Plate {$ev->plate_number}" : 'Gate event recorded'),
                'source' => 'ESP32 / Sensor',
                'actor' => $ev->plate_number ?: 'System',
                'result' => 'Logged',
            ]);

        $commandLogs = GateCommand::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->when($facilityId !== 'all', fn ($q) => $q->where('location_id', (int) $facilityId))
            ->with(['gate', 'issuedByUser'])
            ->orderByDesc('issued_at')
            ->limit(10)
            ->get()
            ->map(fn (GateCommand $cmd) => [
                'timestamp' => $cmd->issued_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-',
                'sort_ts' => $cmd->issued_at?->timestamp ?? 0,
                'gate_code' => $cmd->gate?->code ?? 'GATE',
                'event_type' => $cmd->command_type,
                'description' => $cmd->reason ?: "Command {$cmd->command_uuid}",
                'source' => $cmd->source,
                'actor' => $cmd->issuedByUser?->name ?? 'Backend Engine',
                'result' => ucfirst($cmd->status?->value ?? (string) $cmd->status),
            ]);

        $recentLogs = $gateEventLogs
            ->concat($commandLogs)
            ->sortByDesc('sort_ts')
            ->take(15)
            ->values()
            ->all();

        return view('vendor.gates', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areas' => $areas,
            'gates' => $pagedGates,
            'allMatchingGates' => $pagedGates,
            'iotDevices' => $iotDevices,
            'recentLogs' => $recentLogs,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'gates',
        ]);
    }

    /**
     * Store a newly created barrier gate configuration (NO physical actuation).
     */
    public function storeGate(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        Gate::forUser($actor)->authorize('create', ParkingGate::class);

        $validated = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:100',
            'facility_id' => 'required|integer|exists:locations,id',
            'area_id' => 'nullable|integer|exists:parking_areas,id',
            'associated_device_id' => 'nullable|integer|exists:iot_devices,id',
            'lane_name' => 'nullable|string|max:100',
            'direction' => 'required|string|in:entry,exit,bidirectional',
            'barrier_type' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:1000',
            'operational_status' => 'required|string|max:32',
            'connection_status' => 'nullable|string|in:online,offline,degraded',
        ]);

        $location = Location::withoutVendorScope()->find((int) $validated['facility_id']);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->back()->with('error', 'Unauthorized facility selection. Device must belong to your assigned properties.');
        }

        Gate::forUser($actor)->authorize('update', $location);

        try {
            $created = $this->gateService->create($actor, $location, [
                'gate_code' => $validated['code'],
                'gate_name' => $validated['name'],
                'parking_area_id' => $validated['area_id'] ?? null,
                'associated_device_id' => $validated['associated_device_id'] ?? null,
                'lane_name' => $validated['lane_name'] ?? null,
                'gate_type' => $validated['direction'],
                'barrier_type' => $validated['barrier_type'] ?? null,
                'description' => $validated['description'] ?? null,
                'operational_status' => $validated['operational_status'],
                'connection_status' => $validated['connection_status'] ?? 'offline',
            ]);

            return redirect()->route('vendor.gates', ['facility' => $created->location_id])
                ->with('success', "Barrier Gate '{$created->code}' ({$created->name}) registered successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Update an existing barrier gate configuration (NO physical actuation).
     */
    public function updateGate(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()->find((int) $id);
        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return redirect()->back()->with('error', 'Gate device record not found.');
        }

        Gate::forUser($actor)->authorize('update', $gate);

        $validated = $request->validate([
            'code' => 'required|string|max:32',
            'name' => 'required|string|max:100',
            'area_id' => 'nullable|integer|exists:parking_areas,id',
            'associated_device_id' => 'nullable|integer|exists:iot_devices,id',
            'lane_name' => 'nullable|string|max:100',
            'direction' => 'required|string|in:entry,exit,bidirectional',
            'barrier_type' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:1000',
            'operational_status' => 'required|string|max:32',
            'connection_status' => 'nullable|string|in:online,offline,degraded',
            'fault_description' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->gateService->update($actor, $gate, [
                'gate_code' => $validated['code'],
                'gate_name' => $validated['name'],
                'parking_area_id' => $validated['area_id'] ?? null,
                'associated_device_id' => $validated['associated_device_id'] ?? null,
                'lane_name' => $validated['lane_name'] ?? null,
                'gate_type' => $validated['direction'],
                'barrier_type' => $validated['barrier_type'] ?? null,
                'description' => $validated['description'] ?? ($validated['fault_description'] ?? $gate->description),
                'operational_status' => $validated['operational_status'],
                'connection_status' => $validated['connection_status'] ?? $gate->connection_status,
            ]);

            return redirect()->back()->with('success', "Barrier Gate '{$updated->code}' configuration updated successfully.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->with('error', $e->validator->errors()->first());
        }
    }

    /**
     * Queue a manual barrier gate command via Gate Command Engine with authorization, reason, & safety interlock.
     */
    public function executeGateCommand(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'command' => 'required|string|in:raise,lower,open,close,test_cycle,OPEN_GATE,CLOSE_GATE,RESET_DEVICE,GET_DEVICE_STATUS',
            'reason' => 'required|string|min:4|max:255',
            'safety_acknowledged' => 'required|in:1,true,on',
        ]);

        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()->find((int) $id);
        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return redirect()->back()->with('error', 'Gate device record not found.');
        }

        try {
            $result = $this->gateCommandService->issueManualCommand(
                $actor,
                $gate,
                $validated['command'],
                $validated['reason'],
                true
            );
            $cmd = $result['command'];

            return redirect()->back()->with(
                'success',
                "Command [{$cmd->command_type}] ({$cmd->command_uuid}) queued for gate '{$gate->code}'. Awaiting ESP32 execution confirmation."
            );
        } catch (DomainConflictException | ValidationException $e) {
            $msg = $e instanceof ValidationException ? $e->validator->errors()->first() : $e->getMessage();

            return redirect()->back()->with('error', $msg);
        }
    }

    /**
     * Quick toggle gate operational status.
     */
    public function toggleGateStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()->find((int) $id);
        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return redirect()->back()->with('error', 'Gate device record not found.');
        }

        Gate::forUser($actor)->authorize('update', $gate);

        $validated = $request->validate([
            'status' => 'required|string|max:32',
        ]);

        $updated = $this->gateService->updateOperationalStatus($actor, $gate, $validated['status']);
        $label = ParkingDomainHelper::gateOperationalLabel($updated->operational_status);

        return redirect()->back()->with('success', "Operational status for gate '{$updated->code}' set to {$label}.");
    }

    /**
     * Delete or decommission an authorized gate device.
     */
    public function destroyGate(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()->find((int) $id);
        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return redirect()->back()->with('error', 'Gate device record not found.');
        }

        Gate::forUser($actor)->authorize('delete', $gate);

        $code = $gate->code;
        $this->gateService->delete($actor, $gate);

        return redirect()->back()->with('success', "Barrier Gate '{$code}' archived successfully.");
    }

    /**
     * API endpoint to get details of a single gate device.
     */
    public function apiGate(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()
            ->with(['location', 'parkingArea', 'associatedDevice', 'iotDevices', 'latestCommand'])
            ->find((int) $id);

        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Barrier gate record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $gate);

        return response()->json([
            'success' => true,
            'gate' => ParkingWebPresenter::vendorGate($gate),
        ]);
    }

    /**
     * API endpoint to get telemetry activity logs for a gate device.
     */
    public function apiGateLogs(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $gate = ParkingGate::withoutVendorScope()->find((int) $id);
        if (! $gate || ! $actor->belongsToVendor($gate->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Barrier gate record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $gate);

        $eventLogs = GateEvent::withoutVendorScope()
            ->where('gate_id', $gate->id)
            ->orderByDesc('occurred_at')
            ->limit(10)
            ->get()
            ->map(fn (GateEvent $ev) => [
                'timestamp' => $ev->occurred_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-',
                'sort_ts' => $ev->occurred_at?->timestamp ?? 0,
                'event_type' => $ev->event_type,
                'description' => $ev->payload_json['description'] ?? ($ev->plate_number ? "Plate {$ev->plate_number}" : 'Telemetry event'),
                'result' => 'Logged',
            ]);

        $cmdLogs = GateCommand::withoutVendorScope()
            ->where('gate_id', $gate->id)
            ->orderByDesc('issued_at')
            ->limit(10)
            ->get()
            ->map(fn (GateCommand $cmd) => [
                'timestamp' => $cmd->issued_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-',
                'sort_ts' => $cmd->issued_at?->timestamp ?? 0,
                'event_type' => $cmd->command_type,
                'description' => $cmd->reason ?: $cmd->command_uuid,
                'result' => ucfirst($cmd->status?->value ?? (string) $cmd->status),
            ]);

        $logs = $eventLogs->concat($cmdLogs)->sortByDesc('sort_ts')->take(20)->values()->all();

        $gate->loadMissing('latestCommand', 'iotDevices');

        return response()->json([
            'success' => true,
            'gate' => ParkingWebPresenter::vendorGate($gate),
            'logs' => $logs,
        ]);
    }

    /**
     * Display & manage Vendor Parking Rates (Tariff Engine Configuration).
     */
    public function rates(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $loaded = $this->loadVendorFacilities($actor);
        $facilities = $loaded['items'];

        $filters = [
            'location_id' => (string) $request->query('location_id', 'all'),
            'vehicle_category' => (string) $request->query('vehicle_category', 'all'),
            'pricing_model' => (string) $request->query('pricing_model', 'all'),
            'is_active' => (string) $request->query('is_active', 'all'),
            'q' => trim((string) $request->query('q', '')),
        ];

        $paginator = $this->rateService->paginateForActor($actor, $filters, 15);
        $rates = $paginator->getCollection()->map(
            fn (ParkingRate $rate) => ParkingWebPresenter::vendorRate($rate)
        )->values()->all();

        $areaModels = $this->areaService->listForActor($actor);
        $areas = $areaModels->map(fn (ParkingArea $a) => ParkingWebPresenter::vendorArea($a))->values()->all();

        return view('vendor.rates', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'areas' => $areas,
            'rates' => $rates,
            'filters' => $filters,
            'vehicleCategories' => config('parking.vehicle_categories', []),
            'pricingModels' => config('parking.pricing_models', []),
            'daysOfWeek' => config('parking.days_of_week', []),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
            'activeNav' => 'rates',
        ]);
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        Gate::forUser($actor)->authorize('create', ParkingRate::class);

        $categories = implode(',', array_keys(config('parking.vehicle_categories', [])));
        $models = implode(',', array_keys(config('parking.pricing_models', [])));

        $validated = $request->validate([
            'location_id' => 'required|integer|exists:locations,id',
            'parking_area_id' => 'nullable|integer|exists:parking_areas,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:1000',
            'vehicle_category' => "required|string|in:{$categories}",
            'pricing_model' => "required|string|in:{$models}",
            'base_duration_minutes' => 'nullable|integer|min:0|max:1440',
            'base_fee' => 'required|integer|min:0|max:100000000',
            'hourly_fee' => 'nullable|integer|min:0|max:100000000',
            'daily_max_fee' => 'nullable|integer|min:0|max:100000000',
            'grace_period_minutes' => 'nullable|integer|min:0|max:180',
            'reservation_fee' => 'nullable|integer|min:0|max:100000000',
            'applicable_days' => 'nullable|array',
            'effective_from' => 'nullable|date',
            'effective_until' => 'nullable|date',
            'is_active' => 'nullable|boolean',
            'change_reason' => 'nullable|string|max:255',
        ]);

        $location = Location::withoutVendorScope()->find((int) $validated['location_id']);
        if (! $location || ! $actor->belongsToVendor($location->vendor_id)) {
            return redirect()->back()->with('error', 'Unauthorized location selected.');
        }

        Gate::forUser($actor)->authorize('update', $location);

        try {
            $rate = $this->rateService->create($actor, $location, $validated);

            return redirect()->route('vendor.rates')
                ->with('success', "Tariff '{$rate->name}' created and snapshot recorded in rate history.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->validator);
        }
    }

    public function updateRate(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $rate = ParkingRate::withoutVendorScope()->find((int) $id);
        if (! $rate || ! $actor->belongsToVendor($rate->vendor_id)) {
            return redirect()->back()->with('error', 'Parking rate not found.');
        }

        Gate::forUser($actor)->authorize('update', $rate);

        $categories = implode(',', array_keys(config('parking.vehicle_categories', [])));
        $models = implode(',', array_keys(config('parking.pricing_models', [])));

        $validated = $request->validate([
            'parking_area_id' => 'nullable|integer|exists:parking_areas,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:1000',
            'vehicle_category' => "required|string|in:{$categories}",
            'pricing_model' => "required|string|in:{$models}",
            'base_duration_minutes' => 'nullable|integer|min:0|max:1440',
            'base_fee' => 'required|integer|min:0|max:100000000',
            'hourly_fee' => 'nullable|integer|min:0|max:100000000',
            'daily_max_fee' => 'nullable|integer|min:0|max:100000000',
            'grace_period_minutes' => 'nullable|integer|min:0|max:180',
            'reservation_fee' => 'nullable|integer|min:0|max:100000000',
            'applicable_days' => 'nullable|array',
            'effective_from' => 'nullable|date',
            'effective_until' => 'nullable|date',
            'is_active' => 'nullable|boolean',
            'change_reason' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->rateService->update($actor, $rate, $validated);

            return redirect()->route('vendor.rates')
                ->with('success', "Tariff '{$updated->name}' updated with new version snapshot.");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->withErrors($e->validator);
        }
    }

    public function toggleRateStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $rate = ParkingRate::withoutVendorScope()->find((int) $id);
        if (! $rate || ! $actor->belongsToVendor($rate->vendor_id)) {
            return redirect()->back()->with('error', 'Parking rate not found.');
        }

        Gate::forUser($actor)->authorize('update', $rate);

        $isActive = filter_var($request->input('is_active', ! $rate->is_active), FILTER_VALIDATE_BOOLEAN);
        $updated = $this->rateService->toggleStatus($actor, $rate, $isActive);

        return redirect()->route('vendor.rates')
            ->with('success', "Tariff '{$updated->name}' is now " . ($updated->is_active ? 'Active' : 'Inactive') . '.');
    }

    public function destroyRate(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $rate = ParkingRate::withoutVendorScope()->find((int) $id);
        if (! $rate || ! $actor->belongsToVendor($rate->vendor_id)) {
            return redirect()->back()->with('error', 'Parking rate not found.');
        }

        Gate::forUser($actor)->authorize('delete', $rate);

        $name = $rate->name;
        $this->rateService->delete($actor, $rate);

        return redirect()->route('vendor.rates')
            ->with('success', "Tariff '{$name}' archived cleanly.");
    }

    /**
     * Display the Vendor ANPR Monitoring & Review page (Page 26).
     */
    public function anpr(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = $this->vendorService->getVendorTenant();
        $facilitiesData = $this->loadVendorFacilities($actor);
        $facilities = $facilitiesData['items'];
        $facilityModels = $facilitiesData['models'];

        if (empty($facilities)) {
            return view('vendor.anpr', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => 'all',
                'cameras' => [],
                'gates' => [],
                'events' => [],
                'allMatchingEvents' => [],
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 0,
                    'per_page' => 10,
                    'from' => 0,
                    'to' => 0,
                ],
                'metrics' => [
                    'total_cameras' => 0,
                    'online_cameras' => 0,
                    'offline_cameras' => 0,
                    'degraded_cameras' => 0,
                    'camera_online_rate' => 100,
                    'total_events' => 0,
                    'successful_count' => 0,
                    'unreadable_count' => 0,
                    'no_plate_count' => 0,
                    'failed_count' => 0,
                    'review_required_count' => 0,
                    'success_rate' => 100,
                    'last_sync' => now()->format('d M Y, H:i') . ' WIB',
                ],
                'filters' => [
                    'q' => '',
                    'camera' => 'all',
                    'gate' => 'all',
                    'direction' => 'all',
                    'outcome' => 'all',
                    'review_status' => 'all',
                    'processing_status' => 'all',
                    'date_from' => '',
                    'date_to' => '',
                    'sort' => 'timestamp_desc',
                ],
                'hasActiveFilters' => false,
                'activeNav' => 'anpr',
            ]);
        }

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = $facilityId !== 'all' ? collect($facilities)->firstWhere('id', $facilityId) : null;
        if ($facilityId !== 'all' && ! $selectedFacility) {
            $facilityId = 'all';
        }

        $this->iotDeviceService->syncStaleDevices($actor->resolvedVendorId());

        $locationIds = $facilityId !== 'all'
            ? [(int) $facilityId]
            : $facilityModels->pluck('id')->all();

        $cameraModels = ParkingDomainHelper::scopeQueryForActor(IoTDevice::query(), $actor)
            ->with(['location', 'gate'])
            ->withCount(['gateEvents as today_reads_count' => fn ($q) => $q->whereDate('occurred_at', now()->toDateString())])
            ->whereIn('location_id', $locationIds)
            ->whereIn('device_type', ['anpr_camera', 'esp32_camera', 'camera'])
            ->orderBy('device_code')
            ->get();

        $cameras = $cameraModels->map(
            fn (IoTDevice $cam) => IoTWebPresenter::vendorAnprCamera($cam, (int) $cam->today_reads_count)
        )->values()->all();

        $gateModels = ParkingDomainHelper::scopeQueryForActor(ParkingGate::query(), $actor)
            ->with(['location', 'parkingArea', 'associatedDevice'])
            ->whereIn('location_id', $locationIds)
            ->orderBy('code')
            ->get();

        $gates = $gateModels->map(
            fn (ParkingGate $g) => ParkingWebPresenter::vendorGate($g)
        )->values()->all();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'camera' => (string) $request->query('camera', 'all'),
            'gate' => (string) $request->query('gate', 'all'),
            'direction' => (string) $request->query('direction', 'all'),
            'outcome' => (string) $request->query('outcome', 'all'),
            'review_status' => (string) $request->query('review_status', 'all'),
            'processing_status' => (string) $request->query('processing_status', 'all'),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
            'sort' => (string) $request->query('sort', 'timestamp_desc'),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['camera'] !== 'all')
            || ($filters['gate'] !== 'all')
            || ($filters['direction'] !== 'all')
            || ($filters['outcome'] !== 'all')
            || ($filters['review_status'] !== 'all')
            || ($filters['processing_status'] !== 'all')
            || ! empty($filters['date_from'])
            || ! empty($filters['date_to'])
            || ($filters['sort'] !== 'timestamp_desc');

        $recognitions = AnprRecognition::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->whereIn('location_id', $locationIds)
            ->with(['capture', 'location', 'gate', 'iotDevice', 'vehicle', 'reviewedByUser'])
            ->latest('id')
            ->get();

        $linkedGateEventIds = $recognitions->pluck('gate_event_id')->filter()->values()->all();

        $legacyEvents = GateEvent::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->whereIn('location_id', $locationIds)
            ->when($linkedGateEventIds !== [], fn ($q) => $q->whereNotIn('id', $linkedGateEventIds))
            ->whereIn('event_type', ['anpr_capture', 'no_plate', 'unreadable_plate', 'processing_failed'])
            ->with(['location', 'gate', 'iotDevice'])
            ->orderByDesc('occurred_at')
            ->get();

        $allEvents = $recognitions
            ->map(fn (AnprRecognition $rec) => IoTWebPresenter::vendorAnprRecognition($rec))
            ->concat($legacyEvents->map(fn (GateEvent $ev) => IoTWebPresenter::vendorAnprEvent($ev)))
            ->values();

        $filteredEvents = $allEvents->filter(function (array $ev) use ($filters) {
            if ($filters['q'] !== '') {
                $haystack = strtolower(implode(' ', [
                    $ev['event_uuid'] ?? '',
                    $ev['recognized_plate'] ?? '',
                    $ev['original_recognized_plate'] ?? '',
                    $ev['camera_code'] ?? '',
                    $ev['gate_code'] ?? '',
                    $ev['facility_name'] ?? '',
                ]));
                if (! str_contains($haystack, strtolower($filters['q']))) {
                    return false;
                }
            }
            if ($filters['camera'] !== 'all' && ($ev['camera_id'] ?? '') !== $filters['camera'] && ($ev['camera_code'] ?? '') !== $filters['camera']) {
                return false;
            }
            if ($filters['gate'] !== 'all' && ($ev['gate_id'] ?? '') !== $filters['gate'] && ($ev['gate_code'] ?? '') !== $filters['gate']) {
                return false;
            }
            if ($filters['direction'] !== 'all' && strtolower((string) ($ev['direction'] ?? '')) !== strtolower($filters['direction'])) {
                return false;
            }
            if ($filters['outcome'] !== 'all' && ($ev['outcome'] ?? '') !== $filters['outcome']) {
                return false;
            }
            if ($filters['review_status'] !== 'all' && ($ev['review_status'] ?? '') !== $filters['review_status']) {
                return false;
            }
            if ($filters['processing_status'] !== 'all' && ($ev['processing_status'] ?? '') !== $filters['processing_status']) {
                return false;
            }
            if ($filters['date_from'] !== '' && ($ev['occurred_date'] ?? '') < $filters['date_from']) {
                return false;
            }
            if ($filters['date_to'] !== '' && ($ev['occurred_date'] ?? '') > $filters['date_to']) {
                return false;
            }

            return true;
        });

        $sortedEvents = match ($filters['sort']) {
            'timestamp_asc' => $filteredEvents->sortBy('occurred_ts'),
            'confidence_desc' => $filteredEvents->sortByDesc(fn ($e) => $e['confidence_score'] ?? -1),
            'confidence_asc' => $filteredEvents->sortBy(fn ($e) => $e['confidence_score'] ?? 999),
            default => $filteredEvents->sortByDesc('occurred_ts'),
        };

        $allMatchingEvents = $sortedEvents->values()->all();
        $total = count($allMatchingEvents);

        $perPage = 10;
        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedEvents = array_slice($allMatchingEvents, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        $totalCameras = count($cameras);
        $onlineCameras = collect($cameras)->where('connectivity', 'Online')->count();
        $offlineCameras = collect($cameras)->where('connectivity', 'Offline')->count();
        $degradedCameras = collect($cameras)->where('connectivity', 'Degraded')->count();

        $totalAllEvents = $allEvents->count();
        $successfulCount = $allEvents->where('outcome', 'Recognized')->count();
        $unreadableCount = $allEvents->where('outcome', 'Unreadable')->count();
        $noPlateCount = $allEvents->where('outcome', 'No Plate Detected')->count();
        $failedCount = $allEvents->where('outcome', 'Processing Failed')->count();
        $reviewRequiredCount = $allEvents->where('review_status', 'Pending Review')->count();

        $metrics = [
            'total_cameras' => $totalCameras,
            'online_cameras' => $onlineCameras,
            'offline_cameras' => $offlineCameras,
            'degraded_cameras' => $degradedCameras,
            'camera_online_rate' => $totalCameras > 0 ? round(($onlineCameras / $totalCameras) * 100, 1) : 100.0,
            'total_events' => $totalAllEvents,
            'successful_count' => $successfulCount,
            'unreadable_count' => $unreadableCount,
            'no_plate_count' => $noPlateCount,
            'failed_count' => $failedCount,
            'review_required_count' => $reviewRequiredCount,
            'success_rate' => $totalAllEvents > 0 ? round(($successfulCount / $totalAllEvents) * 100, 1) : 100.0,
            'last_sync' => now()->format('d M Y, H:i') . ' WIB',
        ];

        return view('vendor.anpr', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'cameras' => $cameras,
            'gates' => $gates,
            'events' => $pagedEvents,
            'allMatchingEvents' => $allMatchingEvents,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'anpr',
        ]);
    }

    /**
     * Submit an authoritative manual review or plate correction for an ANPR recognition or legacy GateEvent.
     */
    public function reviewEvent(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $validated = $request->validate([
            'review_status' => 'required|string|in:Verified,Manually Corrected,Flagged',
            'corrected_plate' => 'nullable|string|max:24',
            'review_reason' => 'required|string|min:4|max:255',
        ]);

        if (str_starts_with($id, 'rec-')) {
            $recId = (int) substr($id, 4);
            $recognition = AnprRecognition::withoutVendorScope()->find($recId);
            if (! $recognition || ! $actor->belongsToVendor($recognition->vendor_id)) {
                return redirect()->back()->with('error', 'ANPR recognition record not found.');
            }

            $action = match ($validated['review_status']) {
                'Manually Corrected' => 'correct',
                'Flagged' => 'reject',
                default => 'approve',
            };

            $result = $this->anprProcessingService->reviewRecognition($actor, $recognition, [
                'action' => $action,
                'corrected_plate' => $validated['corrected_plate'] ?? null,
                'review_notes' => $validated['review_reason'],
            ]);

            $presented = IoTWebPresenter::vendorAnprRecognition($result['recognition']);
            $plateLabel = $presented['recognized_plate'] ?: 'Unidentified';

            return redirect()->back()->with('success', "Recognition {$presented['event_uuid']} updated cleanly. Plate: {$plateLabel} marked as {$presented['review_status']}.");
        }

        $event = GateEvent::withoutVendorScope()->find((int) $id);
        if (! $event || ! $actor->belongsToVendor($event->vendor_id)) {
            return redirect()->back()->with('error', 'Recognition event record not found.');
        }

        if ($event->iotDevice) {
            Gate::forUser($actor)->authorize('update', $event->iotDevice);
        } elseif ($event->gate) {
            Gate::forUser($actor)->authorize('update', $event->gate);
        }

        $payload = is_array($event->payload_json) ? $event->payload_json : [];
        if (! isset($payload['original_plate'])) {
            $payload['original_plate'] = $event->plate_number;
        }
        $payload['review_status'] = $validated['review_status'];
        $payload['review_reason'] = $validated['review_reason'];
        $payload['reviewed_by'] = $actor->name;
        $payload['reviewed_at'] = now()->toIso8601String();

        $newPlate = ! empty($validated['corrected_plate'])
            ? strtoupper(preg_replace('/\s+/', ' ', trim($validated['corrected_plate'])))
            : $event->plate_number;

        $event->update([
            'plate_number' => $newPlate,
            'payload_json' => $payload,
        ]);

        $presented = IoTWebPresenter::vendorAnprEvent($event->fresh(['location', 'gate', 'iotDevice']));
        $plateLabel = $presented['recognized_plate'] ?: 'Unidentified';

        return redirect()->back()->with('success', "Recognition event {$presented['event_uuid']} successfully updated. Plate: {$plateLabel} marked as {$presented['review_status']}.");
    }

    /**
     * Stream an authorized private ANPR captured image to the vendor portal.
     */
    public function anprRecognitionImage(Request $request, int $id)
    {
        $actor = $this->resolveVendorUser($request);
        $rec = AnprRecognition::withoutVendorScope()
            ->with(['vehicle', 'parkingSession' => fn ($q) => $q->withoutVendorScope()])
            ->find($id);

        if (! $rec) {
            abort(404, 'ANPR capture image not found.');
        }

        Gate::forUser($actor)->authorize('view', $rec);

        $capture = AnprCapture::withoutVendorScope()->find($rec->anpr_capture_id);
        if (! $capture) {
            abort(404, 'ANPR capture image not found.');
        }
        $disk = $capture->image_disk ?: 'local';
        if ($capture->deleted_file_at !== null || ! Storage::disk($disk)->exists($capture->image_path)) {
            abort(404, 'Captured image has expired or been purged.');
        }

        return Storage::disk($disk)->response($capture->image_path, basename($capture->image_path), [
            'Content-Type' => $capture->image_mime ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * API endpoint to get details of a single ANPR event or recognition.
     */
    public function apiAnprEvent(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);

        if (str_starts_with($id, 'rec-')) {
            $recId = (int) substr($id, 4);
            $rec = AnprRecognition::withoutVendorScope()
                ->with(['capture', 'location', 'gate', 'iotDevice', 'vehicle', 'reviewedByUser'])
                ->find($recId);

            if (! $rec || ! $actor->belongsToVendor($rec->vendor_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Recognition event record not found.',
                ], 404);
            }

            Gate::forUser($actor)->authorize('view', $rec);

            return response()->json([
                'success' => true,
                'event' => IoTWebPresenter::vendorAnprRecognition($rec),
            ]);
        }

        $event = GateEvent::withoutVendorScope()
            ->with(['location', 'gate', 'iotDevice'])
            ->find((int) $id);

        if (! $event || ! $actor->belongsToVendor($event->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Recognition event record not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'event' => IoTWebPresenter::vendorAnprEvent($event),
        ]);
    }

    /**
     * API endpoint to get details of a single ANPR camera.
     */
    public function apiAnprCamera(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $camera = IoTDevice::withoutVendorScope()
            ->with(['location', 'gate'])
            ->find((int) $id);

        if (! $camera || ! $actor->belongsToVendor($camera->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'ANPR camera device not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $camera);

        return response()->json([
            'success' => true,
            'camera' => IoTWebPresenter::vendorAnprCamera($camera),
        ]);
    }

    /**
     * Display the Vendor IoT Devices Monitoring & Inventory page (Page 27).
     */
    public function iotDevices(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = $this->vendorService->getVendorTenant();
        $facilitiesData = $this->loadVendorFacilities($actor);
        $facilities = $facilitiesData['items'];
        $facilityModels = $facilitiesData['models'];

        if (empty($facilities)) {
            return view('vendor.iot-devices', [
                'tenant' => $tenant,
                'facilities' => [],
                'selectedFacility' => null,
                'facilityId' => 'all',
                'areas' => [],
                'devices' => [],
                'allMatchingDevices' => [],
                'recentLogs' => [],
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'total' => 0,
                    'per_page' => 12,
                    'from' => 0,
                    'to' => 0,
                ],
                'metrics' => [
                    'total_devices' => 0,
                    'online_count' => 0,
                    'offline_count' => 0,
                    'degraded_count' => 0,
                    'healthy_count' => 0,
                    'warning_count' => 0,
                    'fault_count' => 0,
                    'maintenance_count' => 0,
                    'health_rate' => 100.0,
                    'last_sync' => now()->format('d M Y, H:i') . ' WIB',
                ],
                'filters' => [
                    'q' => '',
                    'area' => 'all',
                    'device_type' => 'all',
                    'connectivity' => 'all',
                    'health_status' => 'all',
                    'sort' => 'code_asc',
                ],
                'hasActiveFilters' => false,
                'activeNav' => 'iot',
            ]);
        }

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = $facilityId !== 'all' ? collect($facilities)->firstWhere('id', $facilityId) : null;
        if ($facilityId !== 'all' && ! $selectedFacility) {
            $facilityId = 'all';
        }

        $this->iotDeviceService->syncStaleDevices($actor->resolvedVendorId());

        $locationIds = $facilityId !== 'all'
            ? [(int) $facilityId]
            : $facilityModels->pluck('id')->all();

        $areaModels = $this->areaService->listForActor($actor, $facilityId !== 'all' ? ['location_id' => (int) $facilityId] : []);
        $areas = $areaModels->map(fn (ParkingArea $a) => ParkingWebPresenter::vendorArea($a))->values()->all();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'area' => (string) $request->query('area', 'all'),
            'device_type' => (string) $request->query('device_type', 'all'),
            'connectivity' => (string) $request->query('connectivity', 'all'),
            'health_status' => (string) $request->query('health_status', 'all'),
            'sort' => (string) $request->query('sort', 'code_asc'),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['area'] !== 'all')
            || ($filters['device_type'] !== 'all')
            || ($filters['connectivity'] !== 'all')
            || ($filters['health_status'] !== 'all')
            || ($filters['sort'] !== 'code_asc');

        $allDevices = ParkingDomainHelper::scopeQueryForActor(IoTDevice::query(), $actor)
            ->whereIn('location_id', $locationIds)
            ->with([
                'location',
                'gate.parkingArea',
                'type',
                'telemetry' => fn ($q) => $q->latest('id')->limit(1),
            ])
            ->orderBy('device_code')
            ->get()
            ->map(fn (IoTDevice $dev) => IoTWebPresenter::vendorDevice($dev))
            ->values();

        $filteredDevices = $allDevices->filter(function (array $dev) use ($filters) {
            if ($filters['q'] !== '') {
                $haystack = strtolower(implode(' ', [
                    $dev['device_code'] ?? '',
                    $dev['name'] ?? '',
                    $dev['serial_number'] ?? '',
                    $dev['ip_address'] ?? '',
                    $dev['mac_address'] ?? '',
                    $dev['associated_entity'] ?? '',
                ]));
                if (! str_contains($haystack, strtolower($filters['q']))) {
                    return false;
                }
            }
            if ($filters['area'] !== 'all' && ($dev['area_id'] ?? '') !== $filters['area']) {
                return false;
            }
            if ($filters['device_type'] !== 'all' && ($dev['device_type'] ?? '') !== $filters['device_type']) {
                return false;
            }
            if ($filters['connectivity'] !== 'all' && strtolower((string) ($dev['connection_status'] ?? '')) !== strtolower($filters['connectivity'])) {
                return false;
            }
            if ($filters['health_status'] !== 'all' && ($dev['health_status'] ?? '') !== $filters['health_status']) {
                return false;
            }

            return true;
        });

        $sortedDevices = match ($filters['sort']) {
            'code_desc' => $filteredDevices->sortByDesc('device_code'),
            'name_asc' => $filteredDevices->sortBy('name'),
            'type_asc' => $filteredDevices->sortBy('device_type'),
            'connectivity_asc' => $filteredDevices->sortBy('connectivity'),
            default => $filteredDevices->sortBy('device_code'),
        };

        $allMatchingDevices = $sortedDevices->values()->all();
        $total = count($allMatchingDevices);

        $perPage = 12;
        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedDevices = array_slice($allMatchingDevices, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        $totalDevices = $allDevices->count();
        $onlineCount = $allDevices->where('connection_status', 'online')->count();
        $offlineCount = $allDevices->whereIn('connection_status', ['offline', 'unknown'])->count();
        $degradedCount = $allDevices->where('connection_status', 'degraded')->count();
        $healthyCount = $allDevices->where('health_status', 'Healthy')->count();
        $warningCount = $allDevices->where('health_status', 'Warning')->count();
        $faultCount = $allDevices->where('health_status', 'Fault')->count();
        $maintenanceCount = $allDevices->where('health_status', 'Maintenance')->count();

        $metrics = [
            'total_devices' => $totalDevices,
            'online_count' => $onlineCount,
            'offline_count' => $offlineCount,
            'degraded_count' => $degradedCount,
            'healthy_count' => $healthyCount,
            'warning_count' => $warningCount,
            'fault_count' => $faultCount,
            'maintenance_count' => $maintenanceCount,
            'health_rate' => $totalDevices > 0 ? round(($onlineCount / $totalDevices) * 100, 1) : 100.0,
            'last_sync' => now()->format('d M Y, H:i') . ' WIB',
        ];

        $recentLogs = DeviceLog::withoutVendorScope()
            ->when($actor->resolvedVendorId(), fn ($q, $vid) => $q->where('vendor_id', $vid))
            ->whereIn('location_id', $locationIds)
            ->with('iotDevice')
            ->latest('logged_at')
            ->limit(10)
            ->get()
            ->map(fn (DeviceLog $log) => IoTWebPresenter::deviceLog($log))
            ->values()
            ->all();

        return view('vendor.iot-devices', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areas' => $areas,
            'devices' => $pagedDevices,
            'allMatchingDevices' => $allMatchingDevices,
            'recentLogs' => $recentLogs,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'iot',
        ]);
    }

    /**
     * Store a newly registered IoT device into the database with hashed initial credential.
     */
    public function storeIotDevice(Request $request): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $validTypes = array_keys(config('iot.device_types', []));

        $validated = $request->validate([
            'facility_id' => 'required|integer|exists:locations,id',
            'area_id' => 'nullable|string|max:50',
            'gate_id' => 'nullable|integer|exists:parking_gates,id',
            'device_code' => 'required|string|max:64',
            'name' => 'required|string|max:120',
            'device_type' => ['required', 'string', Rule::in($validTypes)],
            'manufacturer' => 'nullable|string|max:50',
            'model' => 'nullable|string|max:80',
            'serial_number' => 'nullable|string|max:100',
            'ip_address' => 'nullable|ip',
            'mac_address' => 'nullable|string|max:20',
            'protocol' => 'nullable|string|max:50',
            'associated_entity' => 'nullable|string|max:100',
        ]);

        $locationId = (int) $validated['facility_id'];
        $gateId = $validated['gate_id'] ?? null;
        if (! $gateId && ! empty($validated['associated_entity'])) {
            $entityText = trim((string) $validated['associated_entity']);
            $matchedGate = ParkingGate::withoutVendorScope()
                ->where('location_id', $locationId)
                ->get()
                ->first(fn (ParkingGate $g) => str_contains(strtoupper($entityText), strtoupper($g->code)));
            $gateId = $matchedGate?->id;
        }

        $areaName = null;
        if (! empty($validated['area_id']) && is_numeric($validated['area_id'])) {
            $areaName = ParkingArea::withoutVendorScope()->where('id', (int) $validated['area_id'])->value('name');
        }

        try {
            $result = $this->iotDeviceService->registerDevice($actor, [
                'location_id' => $locationId,
                'gate_id' => $gateId,
                'device_code' => $validated['device_code'],
                'device_name' => $validated['name'],
                'device_type' => $validated['device_type'],
                'serial_number' => $validated['serial_number'] ?? null,
                'local_ip' => $validated['ip_address'] ?? null,
                'mac_address' => $validated['mac_address'] ?? null,
                'metadata_json' => array_filter([
                    'area_id' => $validated['area_id'] ?? null,
                    'area_name' => $areaName,
                    'manufacturer' => $validated['manufacturer'] ?? null,
                    'model' => $validated['model'] ?? null,
                    'protocol' => $validated['protocol'] ?? null,
                    'associated_entity' => $validated['associated_entity'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
            ]);

            $device = $result['device'];
            $credId = $result['credential']['identifier'];

            return redirect()->back()->with('success', "IoT Device '{$device->device_code}' registered and provisioned (Credential ID: {$credId}).");
        } catch (ValidationException $e) {
            return redirect()->back()->withInput()->with('error', $e->validator->errors()->first());
        } catch (AuthorizationException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Update an existing IoT device configuration.
     */
    public function updateIotDevice(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $device = IoTDevice::withoutVendorScope()->find((int) $id);
        if (! $device || ! $actor->belongsToVendor($device->vendor_id)) {
            return redirect()->back()->with('error', 'IoT Device record not found.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'manufacturer' => 'nullable|string|max:50',
            'model' => 'nullable|string|max:80',
            'ip_address' => 'nullable|ip',
            'mac_address' => 'nullable|string|max:20',
            'firmware_version' => 'nullable|string|max:32',
            'protocol' => 'nullable|string|max:50',
            'associated_entity' => 'nullable|string|max:100',
            'health_status' => 'required|string|in:Healthy,Warning,Fault,Maintenance',
            'health_note' => 'nullable|string|max:255',
        ]);

        $opStatus = match ($validated['health_status']) {
            'Maintenance' => 'maintenance',
            'Fault' => 'fault',
            default => 'active',
        };

        $existingMeta = is_array($device->metadata_json) ? $device->metadata_json : [];
        $mergedMeta = array_merge($existingMeta, array_filter([
            'manufacturer' => $validated['manufacturer'] ?? ($existingMeta['manufacturer'] ?? null),
            'model' => $validated['model'] ?? ($existingMeta['model'] ?? null),
            'protocol' => $validated['protocol'] ?? ($existingMeta['protocol'] ?? null),
            'associated_entity' => $validated['associated_entity'] ?? ($existingMeta['associated_entity'] ?? null),
        ], fn ($v) => $v !== null));

        $updated = $this->iotDeviceService->updateDevice($actor, $device, [
            'device_name' => $validated['name'],
            'local_ip' => $validated['ip_address'] ?? $device->local_ip,
            'mac_address' => $validated['mac_address'] ?? $device->mac_address,
            'firmware_version' => $validated['firmware_version'] ?? $device->firmware_version,
            'operational_status' => $opStatus,
            'metadata_json' => $mergedMeta,
        ]);

        if (! empty($validated['health_note'])) {
            $updated->update(['last_error_message' => $validated['health_status'] === 'Healthy' ? null : $validated['health_note']]);
        }

        return redirect()->back()->with('success', "Configuration for device '{$updated->device_code}' updated successfully.");
    }

    /**
     * Toggle maintenance or operational state for an IoT device.
     */
    public function toggleIotDeviceStatus(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $device = IoTDevice::withoutVendorScope()->find((int) $id);
        if (! $device || ! $actor->belongsToVendor($device->vendor_id)) {
            return redirect()->back()->with('error', 'IoT Device record not found.');
        }

        $validated = $request->validate([
            'status' => 'required|string|in:Healthy,Warning,Fault,Maintenance',
        ]);

        $statusEnum = match ($validated['status']) {
            'Maintenance' => DeviceOperationalStatus::Maintenance,
            'Fault' => DeviceOperationalStatus::Fault,
            default => DeviceOperationalStatus::Active,
        };

        $updated = $this->iotDeviceService->updateOperationalStatus($actor, $device, $statusEnum);
        $presented = IoTWebPresenter::vendorDevice($updated);

        return redirect()->back()->with('success', "Status for '{$updated->device_code}' updated to {$presented['health_status']}.");
    }

    /**
     * Decommission / remove an IoT device from fleet and revoke credentials.
     */
    public function destroyIotDevice(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $device = IoTDevice::withoutVendorScope()->find((int) $id);
        if (! $device || ! $actor->belongsToVendor($device->vendor_id)) {
            return redirect()->back()->with('error', 'IoT Device record not found.');
        }

        $code = $device->device_code;
        $this->iotDeviceService->deleteDevice($actor, $device);

        return redirect()->back()->with('success', "IoT Device '{$code}' decommissioned and active credentials revoked.");
    }

    /**
     * API endpoint to get details of a single IoT device.
     */
    public function apiIotDevice(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $device = IoTDevice::withoutVendorScope()
            ->with(['location', 'gate.parkingArea', 'type', 'telemetry' => fn ($q) => $q->latest('id')->limit(1)])
            ->find((int) $id);

        if (! $device || ! $actor->belongsToVendor($device->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'IoT Device record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $device);

        return response()->json([
            'success' => true,
            'device' => IoTWebPresenter::vendorDevice($device),
        ]);
    }

    /**
     * API endpoint to check live connectivity status based on latest server heartbeat.
     */
    public function apiPingIotDevice(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $device = IoTDevice::withoutVendorScope()->find((int) $id);
        if (! $device || ! $actor->belongsToVendor($device->vendor_id)) {
            return response()->json([
                'success' => false,
                'message' => 'IoT Device record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $device);

        $computed = $device->computedConnectionStatus();
        $lastRef = $device->last_heartbeat_at ?? $device->last_seen_at;

        return response()->json([
            'success' => $computed === DeviceConnectionStatus::Online,
            'connectivity' => ucfirst($computed->value),
            'ping_ms' => $computed === DeviceConnectionStatus::Online ? 18 : ($computed === DeviceConnectionStatus::Degraded ? 220 : null),
            'last_seen_at' => $lastRef?->toIso8601String(),
            'message' => $computed === DeviceConnectionStatus::Online
                ? "Device [{$device->device_code}] is Online (last heartbeat " . ($lastRef?->diffForHumans() ?? 'just now') . ').'
                : "Device [{$device->device_code}] is currently " . ucfirst($computed->value) . ' (' . ($lastRef ? 'last heartbeat ' . $lastRef->diffForHumans() : 'no heartbeat received yet') . ').',
        ]);
    }

    /* =========================================================================
     * PHASE 2, PAGE 28: VENDOR PARKING SESSIONS
     * ========================================================================= */

    /**
     * Display the Vendor Parking Sessions operational monitoring page (Page 28).
     */
    public function sessions(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $facData = $this->loadVendorFacilities($actor);
        $facilities = $facData['items'];

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = null;
        if ($facilityId !== 'all') {
            foreach ($facilities as $fac) {
                if ($fac['id'] === $facilityId) {
                    $selectedFacility = $fac;
                    break;
                }
            }
            if (! $selectedFacility) {
                $facilityId = 'all';
            }
        }

        $areaQuery = ParkingDomainHelper::scopeQueryForActor(ParkingArea::query(), $actor)->with('location');
        if ($selectedFacility) {
            $areaQuery->where('location_id', (int) $facilityId);
        }
        $areas = $areaQuery->orderBy('name')->get()->map(fn (ParkingArea $a) => ParkingWebPresenter::vendorArea($a))->all();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'period' => (string) $request->query('period', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'payment_status' => (string) $request->query('payment_status', 'all'),
            'area' => (string) $request->query('area', 'all'),
            'sort' => (string) $request->query('sort', 'entry_desc'),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['period'] !== 'all')
            || ($filters['status'] !== 'all')
            || ($filters['payment_status'] !== 'all')
            || ($filters['area'] !== 'all')
            || ($filters['sort'] !== 'entry_desc');

        $allMatchingSessions = $this->queryVendorSessions($actor, $facilityId, $filters);
        $total = count($allMatchingSessions);

        $perPage = 10;
        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedSessions = array_slice($allMatchingSessions, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        $allFacilitySessions = $this->queryVendorSessions($actor, $facilityId, ['period' => $filters['period']]);
        $activeCount = count(array_filter($allFacilitySessions, fn ($s) => $s['session_status'] === 'active'));
        $completedCount = count(array_filter($allFacilitySessions, fn ($s) => $s['session_status'] === 'completed'));
        $attentionCount = count(array_filter($allFacilitySessions, fn ($s) => $s['session_status'] === 'attention_required'));
        $totalPeriodFee = array_sum(array_map(fn ($s) => (int) $s['total_fee'], $allFacilitySessions));
        $avgDur = count($allFacilitySessions) > 0
            ? (int) round(array_sum(array_map(fn ($s) => (int) $s['duration_minutes'], $allFacilitySessions)) / count($allFacilitySessions))
            : 0;

        $metrics = [
            'active_sessions_count' => $activeCount,
            'completed_sessions_count' => $completedCount,
            'attention_required_count' => $attentionCount,
            'total_period_fee' => $totalPeriodFee,
            'formatted_total_fee' => TransactionWebPresenter::formatIdr($totalPeriodFee),
            'average_duration_formatted' => TransactionWebPresenter::formatDuration($avgDur),
            'total_records_count' => count($allFacilitySessions),
            'last_sync_time' => now('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
        ];

        return view('vendor.parking-sessions', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'areas' => $areas,
            'sessions' => $pagedSessions,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'sessions',
        ]);
    }

    /**
     * API endpoint to get details of a single parking session.
     */
    public function apiSession(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $session = ParkingDomainHelper::scopeQueryForActor(ParkingSession::query(), $actor)
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'vehicle', 'user', 'ticket', 'transactions.payments', 'transactions.paymentMethod'])
            ->find($id);

        if (! $session) {
            return response()->json([
                'success' => false,
                'message' => 'Parking session record not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'session' => TransactionWebPresenter::vendorSession($session, $this->pricingEngine),
        ]);
    }

    /**
     * Flag a parking session for operator manual investigation.
     */
    public function flagSession(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $session = ParkingDomainHelper::scopeQueryForActor(ParkingSession::query(), $actor)->find($id);

        if (! $session) {
            return redirect()->back()->with('error', 'Parking session record not found.');
        }

        Gate::forUser($actor)->authorize('update', $session);

        $session->update([
            'status' => ParkingSessionStatus::Exception,
            'flag_reason' => $validated['reason'],
            'resolved_notes' => $validated['notes'] ?? $session->resolved_notes,
        ]);

        AuditLog::withoutVendorScope()->create([
            'vendor_id' => $session->vendor_id,
            'actor_user_id' => $actor->id,
            'actor_role' => RoleRegistry::normalizeRoleSlug($actor->role, $actor->account_type) ?? $actor->role,
            'action' => 'parking_session.flagged',
            'auditable_type' => ParkingSession::class,
            'auditable_id' => $session->id,
            'new_values' => ['flag_reason' => $validated['reason']],
        ]);

        return redirect()->back()->with('success', "Session '{$session->session_code}' has been flagged for operator review.");
    }

    /**
     * Resolve an operational flag on a parking session.
     */
    public function resolveSession(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $notes = (string) $request->input('notes', '');

        $session = ParkingDomainHelper::scopeQueryForActor(ParkingSession::query(), $actor)->find($id);

        if (! $session) {
            return redirect()->back()->with('error', 'Parking session record not found.');
        }

        Gate::forUser($actor)->authorize('update', $session);

        $restoredStatus = $session->exited_at
            ? ParkingSessionStatus::Completed
            : ($session->isPaid() ? ParkingSessionStatus::ExitAuthorized : ParkingSessionStatus::Active);

        $session->update([
            'status' => $restoredStatus,
            'flag_reason' => null,
            'resolved_notes' => $notes !== '' ? $notes : ($session->resolved_notes ?: 'Flag resolved by vendor operator.'),
        ]);

        AuditLog::withoutVendorScope()->create([
            'vendor_id' => $session->vendor_id,
            'actor_user_id' => $actor->id,
            'actor_role' => RoleRegistry::normalizeRoleSlug($actor->role, $actor->account_type) ?? $actor->role,
            'action' => 'parking_session.resolved',
            'auditable_type' => ParkingSession::class,
            'auditable_id' => $session->id,
            'new_values' => ['status' => $restoredStatus->value, 'notes' => $notes],
        ]);

        return redirect()->back()->with('success', "Operational flag cleared for session '{$session->session_code}'.");
    }

    /**
     * Export parking sessions to CSV format.
     */
    public function exportSessions(Request $request)
    {
        $actor = $this->resolveVendorUser($request);
        $facilityId = (string) $request->query('facility', 'all');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'period' => (string) $request->query('period', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'payment_status' => (string) $request->query('payment_status', 'all'),
            'area' => (string) $request->query('area', 'all'),
            'sort' => (string) $request->query('sort', 'entry_desc'),
        ];

        $sessions = $this->queryVendorSessions($actor, $facilityId, $filters);
        $filename = 'parking-sessions-' . date('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($sessions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Session Reference',
                'Vehicle Plate',
                'Vehicle Model',
                'Vehicle Type',
                'Facility',
                'Parking Area',
                'Slot Bay',
                'Entry Time',
                'Exit Time',
                'Duration',
                'Base Fee (IDR)',
                'Total Fee (IDR)',
                'Session Status',
                'Payment Status',
                'Payment Method',
                'Payment Ref',
            ]);

            foreach ($sessions as $s) {
                fputcsv($handle, [
                    $s['session_code'] ?? '',
                    $s['vehicle_plate'] ?? '',
                    $s['vehicle_model'] ?? '',
                    $s['vehicle_type'] ?? '',
                    $s['facility_name'] ?? '',
                    $s['area_name'] ?? '',
                    $s['slot_code'] ?? 'Unassigned',
                    $s['entry_time'] ?? '',
                    $s['exit_time'] ?? 'Currently Parked',
                    $s['duration_formatted'] ?? '',
                    $s['base_fee'] ?? 0,
                    $s['total_fee'] ?? 0,
                    $s['session_status_label'] ?? '',
                    $s['payment_status_label'] ?? '',
                    $s['payment_method'] ?? '',
                    $s['payment_reference'] ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /* =========================================================================
     * PHASE 2, PAGE 29: VENDOR TRANSACTIONS
     * ========================================================================= */

    /**
     * Display the Vendor Transactions monitoring and reconciliation page (Page 29).
     */
    public function transactions(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $facData = $this->loadVendorFacilities($actor);
        $facilities = $facData['items'];

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = null;
        if ($facilityId !== 'all') {
            foreach ($facilities as $fac) {
                if ($fac['id'] === $facilityId) {
                    $selectedFacility = $fac;
                    break;
                }
            }
            if (! $selectedFacility) {
                $facilityId = 'all';
            }
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'period' => (string) $request->query('period', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'payment_method' => (string) $request->query('payment_method', 'all'),
            'settlement_status' => (string) $request->query('settlement_status', 'all'),
            'sort' => (string) $request->query('sort', 'date_desc'),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['period'] !== 'all')
            || ($filters['status'] !== 'all')
            || ($filters['payment_method'] !== 'all')
            || ($filters['settlement_status'] !== 'all')
            || ($filters['sort'] !== 'date_desc');

        $allMatchingTransactions = $this->queryVendorTransactions($actor, $facilityId, $filters);
        $total = count($allMatchingTransactions);

        $perPage = 10;
        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedTransactions = array_slice($allMatchingTransactions, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        $allFacilityTx = $this->queryVendorTransactions($actor, $facilityId, ['period' => $filters['period']]);
        $successful = array_filter($allFacilityTx, fn ($t) => $t['transaction_status'] === 'successful');
        $pending = array_filter($allFacilityTx, fn ($t) => $t['transaction_status'] === 'pending');
        $failed = array_filter($allFacilityTx, fn ($t) => $t['transaction_status'] === 'failed');
        $refunded = array_filter($allFacilityTx, fn ($t) => $t['transaction_status'] === 'refunded');
        $disputed = array_filter($allFacilityTx, fn ($t) => $t['transaction_status'] === 'disputed');
        $grossVol = array_sum(array_map(fn ($t) => (int) $t['amount'], $successful));
        $refundedVol = array_sum(array_map(fn ($t) => (int) ($t['refunded_amount'] ?: $t['amount']), $refunded));

        $metrics = [
            'total_transactions_count' => count($allFacilityTx),
            'successful_count' => count($successful),
            'success_rate' => count($allFacilityTx) > 0 ? round((count($successful) / count($allFacilityTx)) * 100, 1) : 100.0,
            'pending_count' => count($pending),
            'failed_count' => count($failed),
            'refunded_count' => count($refunded),
            'disputed_count' => count($disputed),
            'attention_count' => count($failed) + count($disputed),
            'gross_volume' => $grossVol,
            'formatted_gross_volume' => TransactionWebPresenter::formatIdr($grossVol),
            'refunded_volume' => $refundedVol,
            'formatted_refunded_volume' => TransactionWebPresenter::formatIdr($refundedVol),
            'last_reconciled_time' => now('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
        ];

        return view('vendor.transactions', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'transactions' => $pagedTransactions,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'transactions',
        ]);
    }

    /**
     * API endpoint to get details of a single transaction.
     */
    public function apiTransaction(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $tx = ParkingDomainHelper::scopeQueryForActor(Transaction::query(), $actor)
            ->with(['location.vendor', 'parkingSession.entryGate', 'parkingSession.exitGate', 'parkingSession.vehicle', 'reservation', 'paymentMethod', 'user', 'payments'])
            ->find($id);

        if (! $tx) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction record not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'transaction' => TransactionWebPresenter::vendorTransaction($tx),
        ]);
    }

    /**
     * Reconcile or resolve an operational investigation on a transaction.
     */
    public function reconcileTransaction(Request $request, string $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $notes = (string) $request->input('notes', '');

        $tx = ParkingDomainHelper::scopeQueryForActor(Transaction::query(), $actor)->find($id);

        if (! $tx) {
            return redirect()->back()->with('error', 'Transaction record not found.');
        }

        Gate::forUser($actor)->authorize('reconcile', $tx);

        $tx->update([
            'reconciled_at' => now(),
            'reconciled_by' => $actor->id,
            'reconciliation_notes' => $notes !== '' ? $notes : 'Reconciled by vendor finance operator.',
        ]);

        return redirect()->back()->with('success', "Transaction '{$tx->transaction_reference}' has been reconciled successfully.");
    }

    /**
     * Export payment transactions to CSV format.
     */
    public function exportTransactions(Request $request)
    {
        $actor = $this->resolveVendorUser($request);
        $facilityId = (string) $request->query('facility', 'all');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'period' => (string) $request->query('period', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'payment_method' => (string) $request->query('payment_method', 'all'),
            'settlement_status' => (string) $request->query('settlement_status', 'all'),
            'sort' => (string) $request->query('sort', 'date_desc'),
        ];

        $transactions = $this->queryVendorTransactions($actor, $facilityId, $filters);
        $filename = 'transactions-' . date('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($transactions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Transaction Reference',
                'Provider Reference',
                'Date & Time',
                'Facility',
                'Terminal / Lane',
                'Payable Type',
                'Payable Reference',
                'Vehicle Plate',
                'Vehicle Model',
                'Payment Method',
                'Payment Channel',
                'Gateway Provider',
                'Amount (IDR)',
                'Refunded (IDR)',
                'Transaction Status',
                'Settlement Status',
                'Approval Code',
            ]);

            foreach ($transactions as $t) {
                fputcsv($handle, [
                    $t['transaction_reference'] ?? '',
                    $t['provider_reference'] ?? '',
                    $t['created_at'] ?? '',
                    $t['facility_name'] ?? '',
                    $t['terminal_lane'] ?? '',
                    $t['payable_type_label'] ?? '',
                    $t['payable_reference'] ?? '',
                    $t['vehicle_plate'] ?? '',
                    $t['vehicle_model'] ?? '',
                    $t['payment_method_label'] ?? '',
                    $t['payment_channel'] ?? '',
                    $t['gateway_provider'] ?? '',
                    $t['amount'] ?? 0,
                    $t['refunded_amount'] ?? 0,
                    $t['transaction_status_label'] ?? '',
                    $t['settlement_status_label'] ?? '',
                    $t['auth_approval_code'] ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /**
     * Display the Vendor Revenue Analytics page (Page 30).
     */
    public function revenue(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $facData = $this->loadVendorFacilities($actor);
        $facilities = $facData['items'];

        $facilityId = (string) $request->query('facility', 'all');
        $selectedFacility = null;
        if ($facilityId !== 'all') {
            foreach ($facilities as $fac) {
                if ($fac['id'] === $facilityId) {
                    $selectedFacility = $fac;
                    break;
                }
            }
            if (! $selectedFacility) {
                $facilityId = 'all';
            }
        }

        $period = (string) $request->query('period', 'today');
        if (! in_array($period, ['today', 'yesterday', '7days', 'month'], true)) {
            $period = 'today';
        }

        $compare = $request->query('compare', '1') !== '0';

        $analytics = $this->computeVendorRevenueAnalytics($actor, $facData['models'], $facilityId, $period, $compare);

        return view('vendor.revenue', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'period' => $period,
            'compare' => $compare,
            'analytics' => $analytics,
            'activeNav' => 'revenue',
        ]);
    }

    /**
     * API endpoint to get live revenue telemetry & analytics.
     */
    public function apiRevenue(Request $request): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $facData = $this->loadVendorFacilities($actor);
        $facilityId = (string) $request->query('facility', 'all');
        $period = (string) $request->query('period', 'today');
        $compare = $request->query('compare', '1') !== '0';

        $analytics = $this->computeVendorRevenueAnalytics($actor, $facData['models'], $facilityId, $period, $compare);

        return response()->json([
            'success' => true,
            'analytics' => $analytics,
        ]);
    }

    /**
     * Export revenue analytics report to CSV format.
     */
    public function exportRevenue(Request $request)
    {
        $actor = $this->resolveVendorUser($request);
        $facData = $this->loadVendorFacilities($actor);
        $facilityId = (string) $request->query('facility', 'all');
        $period = (string) $request->query('period', 'today');
        $compare = $request->query('compare', '1') !== '0';

        $analytics = $this->computeVendorRevenueAnalytics($actor, $facData['models'], $facilityId, $period, $compare);
        $filename = 'revenue-report-' . $period . '-' . date('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($analytics, $period) {
            $handle = fopen('php://output', 'w');

            // 1. Executive Summary
            fputcsv($handle, ['NusaPark Enterprise - Financial Revenue Analytics Report']);
            fputcsv($handle, ['Reporting Period', $analytics['period_label']]);
            fputcsv($handle, ['Facility Scope', $analytics['facility_id'] === 'all' ? 'All Authorized Facilities' : $analytics['facility_id']]);
            fputcsv($handle, ['Generated At', date('d M Y, H:i:s') . ' WIB']);
            fputcsv($handle, []);

            // 2. High-Level Financial Totals
            fputcsv($handle, ['KPI Metric', 'Amount (IDR)', 'Formatted']);
            fputcsv($handle, ['Gross Recorded Revenue', $analytics['summary']['gross_revenue'], $analytics['summary']['formatted_gross_revenue']]);
            fputcsv($handle, ['Confirmed Refunds', $analytics['summary']['refunds_amount'], $analytics['summary']['formatted_refunds_amount']]);
            fputcsv($handle, ['Net Recorded Receipts', $analytics['summary']['net_revenue'], $analytics['summary']['formatted_net_revenue']]);
            fputcsv($handle, ['Previous Period Net', $analytics['summary']['prev_net_revenue'], $analytics['summary']['formatted_prev_net_revenue']]);
            fputcsv($handle, ['Period Growth (%)', $analytics['summary']['growth_pct'] . '%', $analytics['summary']['formatted_growth_delta']]);
            fputcsv($handle, ['Successful Transactions', $analytics['summary']['successful_transactions'], number_format($analytics['summary']['successful_transactions'])]);
            fputcsv($handle, ['Average Ticket Size (ARPU)', $analytics['summary']['avg_ticket'], $analytics['summary']['formatted_avg_ticket']]);
            fputcsv($handle, ['Pending In-Flight Volume', $analytics['summary']['pending_volume'], $analytics['summary']['formatted_pending_volume']]);
            fputcsv($handle, ['Disputed Volume on Hold', $analytics['summary']['disputed_volume'], $analytics['summary']['formatted_disputed_volume']]);
            fputcsv($handle, []);

            // 3. Facility Breakdown Table
            fputcsv($handle, [
                'Facility Code',
                'Facility Name',
                'City',
                'Gross Revenue (IDR)',
                'Refunds (IDR)',
                'Net Revenue (IDR)',
                'Portfolio Share (%)',
                'Transactions Count',
                'Average Ticket (IDR)',
                'Collection Rate (%)',
            ]);

            foreach ($analytics['facility_breakdown'] as $fb) {
                fputcsv($handle, [
                    $fb['code'],
                    $fb['name'],
                    $fb['city'],
                    $fb['gross_revenue'],
                    $fb['refunds'],
                    $fb['net_revenue'],
                    $fb['portfolio_share'] . '%',
                    $fb['transactions_count'],
                    $fb['avg_ticket'],
                    $fb['collection_rate'] . '%',
                ]);
            }
            fputcsv($handle, []);

            // 4. Payment Method Distribution
            fputcsv($handle, [
                'Payment Method',
                'Description / Channel',
                'Gross Volume (IDR)',
                'Transactions Count',
                'Portfolio Share (%)',
                'Average Ticket (IDR)',
            ]);

            foreach ($analytics['payment_methods'] as $pm) {
                fputcsv($handle, [
                    $pm['label'],
                    $pm['subtext'],
                    $pm['gross_volume'],
                    $pm['count'],
                    $pm['share_pct'] . '%',
                    $pm['avg_ticket'],
                ]);
            }
            fputcsv($handle, []);

            // 5. Time-Series Trend Aggregations
            fputcsv($handle, ['Interval / Time Period', 'Current Revenue (IDR)', 'Previous Period Benchmark (IDR)']);
            foreach ($analytics['chart_data'] as $cd) {
                fputcsv($handle, [
                    $cd['label'],
                    $cd['current'],
                    $cd['previous'] ?? 0,
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /**
     * Display the Vendor Reports generation and review workspace (Page 31).
     */
    public function reports(Request $request): View
    {
        $tenant = $this->vendorService->getVendorTenant();
        $facilities = $this->vendorService->getFacilities();

        $reportType = $request->query('type', 'sessions');
        $validTypes = ['sessions', 'transactions', 'revenue', 'facility_performance', 'gates_operational'];
        if (!in_array($reportType, $validTypes)) {
            $reportType = 'sessions';
        }

        $facilityId = $request->query('facility', 'all');
        $selectedFacility = null;
        if ($facilityId !== 'all') {
            foreach ($facilities as $fac) {
                if ($fac['id'] === $facilityId) {
                    $selectedFacility = $fac;
                    break;
                }
            }
            if (!$selectedFacility) {
                $facilityId = 'all';
            }
        }

        $period = $request->query('period', 'today');
        if (!in_array($period, ['today', 'yesterday', '7days', 'month', 'custom'])) {
            $period = 'today';
        }

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        if ($period === 'custom' && $startDate && $endDate && $endDate < $startDate) {
            $endDate = $startDate;
        }

        $filters = [
            'q' => trim($request->query('q', '')),
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $request->query('status', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
            'direction' => $request->query('direction', 'all'),
            'sort' => $request->query('sort', 'default'),
        ];

        $report = $this->vendorService->getReport($reportType, $facilityId, $filters);

        // Paginate preview records (10 per page)
        $allRecords = $report['records'] ?? [];
        $total = count($allRecords);
        $perPage = 10;
        $currentPage = max(1, (int)$request->query('page', 1));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedRecords = array_slice($allRecords, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        return view('vendor.reports', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'selectedFacility' => $selectedFacility,
            'facilityId' => $facilityId,
            'reportType' => $reportType,
            'period' => $period,
            'filters' => $filters,
            'report' => $report,
            'records' => $pagedRecords,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'activeNav' => 'reports',
        ]);
    }

    /**
     * Export selected report dataset to CSV format.
     */
    public function exportReports(Request $request)
    {
        $reportType = $request->query('type', 'sessions');
        $facilityId = $request->query('facility', 'all');
        $period = $request->query('period', 'today');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $filters = [
            'q' => trim($request->query('q', '')),
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $request->query('status', 'all'),
            'payment_method' => $request->query('payment_method', 'all'),
            'direction' => $request->query('direction', 'all'),
        ];

        $report = $this->vendorService->getReport($reportType, $facilityId, $filters);
        $filename = 'report-' . $reportType . '-' . date('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($report) {
            $handle = fopen('php://output', 'w');

            // 1. Report Metadata
            fputcsv($handle, ['NusaPark Enterprise - Operational & Financial Report']);
            fputcsv($handle, ['Report Title', $report['report_title']]);
            fputcsv($handle, ['Report Type Code', $report['report_type']]);
            fputcsv($handle, ['Facility Scope', $report['facility_name']]);
            fputcsv($handle, ['Date Range / Period', $report['period_label']]);
            fputcsv($handle, ['Generated At', $report['generated_at']]);
            fputcsv($handle, ['Total Records Count', $report['total_count']]);
            fputcsv($handle, []);

            // 2. Summary Metrics
            fputcsv($handle, ['Metric Name', 'Metric Value', 'Notes']);
            foreach ($report['summary_metrics'] as $sm) {
                fputcsv($handle, [$sm['label'], $sm['value'], $sm['subtext']]);
            }
            fputcsv($handle, []);

            // 3. Tabular Records Header
            $headers = array_column($report['columns'], 'label');
            fputcsv($handle, $headers);

            // 4. Tabular Records Rows
            $colKeys = array_column($report['columns'], 'key');
            foreach ($report['records'] as $rec) {
                $row = [];
                foreach ($colKeys as $key) {
                    $row[] = $rec[$key] ?? '';
                }
                fputcsv($handle, $row);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /**
     * Display the Vendor Staff Management workspace (Page 32).
     */
    public function staff(Request $request): View
    {
        $tenant = $this->vendorService->getVendorTenant();
        $facilities = $this->vendorService->getFacilities();
        $roles = $this->vendorService->getStaffRoles();

        $filters = [
            'q' => trim($request->query('q', '')),
            'role' => $request->query('role', 'all'),
            'status' => $request->query('status', 'all'),
            'facility' => $request->query('facility', 'all'),
            'sort' => $request->query('sort', 'date_desc'),
        ];

        $hasActiveFilters = !empty($filters['q'])
            || ($filters['role'] !== 'all')
            || ($filters['status'] !== 'all')
            || ($filters['facility'] !== 'all')
            || ($filters['sort'] !== 'date_desc');

        $allStaff = $this->vendorService->getStaff($filters);
        $total = count($allStaff);

        // Paginate results (10 items per page)
        $perPage = 10;
        $currentPage = max(1, (int)$request->query('page', 1));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedStaff = array_slice($allStaff, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        // Summary metrics
        $metrics = $this->vendorService->getStaffSummaryMetrics();

        return view('vendor.staff', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'roles' => $roles,
            'staff' => $pagedStaff,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'metrics' => $metrics,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'staff',
        ]);
    }

    /**
     * Store a newly invited or created staff member.
     */
    public function storeStaff(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150',
            'phone' => 'nullable|string|max:30',
            'role' => 'required|string|in:administrator,supervisor,operator',
            'facility_scope' => 'required|string|in:all,custom',
            'facilities' => 'nullable|array',
            'facilities.*' => 'string',
            'send_invite' => 'nullable',
            'notes' => 'nullable|string|max:255',
        ]);

        $validated['send_invite'] = $request->has('send_invite');

        try {
            $newMember = $this->vendorService->createStaffMember($validated);
            $actionMsg = $newMember['status'] === 'pending'
                ? "Invitation email dispatched to '{$newMember['email']}'."
                : "Staff member '{$newMember['name']}' has been added successfully.";

            return redirect()->route('vendor.staff')->with('success', $actionMsg);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Update an existing staff member.
     */
    public function updateStaff(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'nullable|string|max:30',
            'role' => 'required|string|in:owner,administrator,supervisor,operator',
            'facility_scope' => 'required|string|in:all,custom',
            'facilities' => 'nullable|array',
            'facilities.*' => 'string',
            'status' => 'required|string|in:active,pending,suspended',
            'notes' => 'nullable|string|max:255',
        ]);

        $updated = $this->vendorService->updateStaffMember($id, $validated);

        if (!$updated) {
            return redirect()->back()->with('error', 'Staff member not found or cannot be modified.');
        }

        return redirect()->back()->with('success', "Staff record for '{$updated['name']}' has been updated.");
    }

    /**
     * Toggle or update a staff member's operational status.
     */
    public function toggleStaffStatus(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:active,suspended',
        ]);

        $updated = $this->vendorService->toggleStaffStatus($id, $validated['status']);

        if (!$updated) {
            return redirect()->back()->with('error', 'Status modification rejected: Account owner access cannot be suspended.');
        }

        $label = $validated['status'] === 'active' ? 'reactivated' : 'suspended';
        return redirect()->back()->with('success', "Access for '{$updated['name']}' has been {$label}.");
    }

    /**
     * Resend an activation invitation to a pending staff member.
     */
    public function resendInvitation(string $id): RedirectResponse
    {
        $updated = $this->vendorService->resendStaffInvitation($id);

        if (!$updated) {
            return redirect()->back()->with('error', 'Staff member not found.');
        }

        return redirect()->back()->with('success', "Activation invitation resent to '{$updated['email']}'.");
    }

    /**
     * Revoke access and remove a staff member from the vendor tenant.
     */
    public function destroyStaff(string $id): RedirectResponse
    {
        $deleted = $this->vendorService->deleteStaffMember($id);

        if (!$deleted) {
            return redirect()->back()->with('error', 'Action prohibited: Cannot remove account owner or invalid staff identifier.');
        }

        return redirect()->back()->with('success', 'Staff access has been revoked and membership removed.');
    }

    /**
     * API endpoint to retrieve full details for a single staff member.
     */
    public function apiStaffDetail(string $id): JsonResponse
    {
        $staff = $this->vendorService->getStaffMember($id);

        if (!$staff) {
            return response()->json([
                'success' => false,
                'message' => 'Staff record not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'staff' => $staff,
        ]);
    }

    /**
     * Display the Vendor Billing & Subscription Invoices workspace (Page 34).
     */
    public function billing(Request $request): View
    {
        $tenant = $this->vendorService->getVendorTenant();
        $summary = $this->vendorService->getBillingSummary();

        $filters = [
            'q' => trim($request->query('q', '')),
            'status' => $request->query('status', 'all'),
            'year' => $request->query('year', 'all'),
            'sort' => $request->query('sort', 'date_desc'),
        ];

        $hasActiveFilters = !empty($filters['q'])
            || ($filters['status'] !== 'all')
            || ($filters['year'] !== 'all')
            || ($filters['sort'] !== 'date_desc');

        $allInvoices = $this->vendorService->getInvoices($filters);
        $total = count($allInvoices);

        // Paginate results (10 items per page)
        $perPage = 10;
        $currentPage = max(1, (int)$request->query('page', 1));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;

        $pagedInvoices = array_slice($allInvoices, $offset, $perPage);
        $from = $total > 0 ? $offset + 1 : 0;
        $to = min($offset + $perPage, $total);

        // Billing payments audit history
        $payments = $this->vendorService->getBillingPayments();

        return view('vendor.billing', [
            'tenant' => $tenant,
            'summary' => $summary,
            'subscription' => $summary['subscription'],
            'invoices' => $pagedInvoices,
            'payments' => $payments,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
            ],
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'billing',
        ]);
    }

    /**
     * API endpoint to retrieve full details for a single invoice.
     */
    public function apiInvoice(string $id): JsonResponse
    {
        $invoice = $this->vendorService->getInvoice($id);

        if (!$invoice) {
            return response()->json([
                'success' => false,
                'message' => 'Subscription invoice record not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'invoice' => $invoice,
        ]);
    }

    /**
     * Pay an outstanding subscription invoice.
     */
    public function payInvoice(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => 'nullable|string|max:100',
        ]);

        $method = $validated['payment_method'] ?? 'Bank BCA Corporate Virtual Account';

        $paid = $this->vendorService->payInvoice($id, ['method' => $method]);

        if (!$paid) {
            return redirect()->back()->with('error', 'Invoice record not found or could not be settled.');
        }

        return redirect()->route('vendor.billing')->with('success', "Invoice {$paid['invoice_number']} has been settled successfully via {$paid['payment_method']}. Payment reference: {$paid['payment_reference']}");
    }

    /**
     * Export a single subscription invoice to an RFC-compliant CSV document.
     */
    public function exportInvoice(string $id)
    {
        $invoice = $this->vendorService->getInvoice($id);

        if (!$invoice) {
            return redirect()->back()->with('error', 'Invoice record not found.');
        }

        $filename = 'invoice-' . strtolower($invoice['invoice_number']) . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($invoice) {
            $handle = fopen('php://output', 'w');

            // 1. Invoice Document Header
            fputcsv($handle, ['NusaPark Enterprise Cloud Platform - Official Tax Invoice']);
            fputcsv($handle, ['Invoice Number', $invoice['invoice_number']]);
            fputcsv($handle, ['Billing Period', $invoice['billing_period']]);
            fputcsv($handle, ['Issue Date', $invoice['issue_date']]);
            fputcsv($handle, ['Payment Due Date', $invoice['due_date']]);
            fputcsv($handle, ['Payment Status', strtoupper($invoice['status'])]);
            if (!empty($invoice['payment_reference'])) {
                fputcsv($handle, ['Settlement Reference', $invoice['payment_reference']]);
                fputcsv($handle, ['Payment Settled Date', $invoice['paid_at']]);
            }
            fputcsv($handle, []);

            // 2. Issuer & Recipient
            fputcsv($handle, ['--- ISSUER INFORMATION ---', '--- BILLING RECIPIENT ---']);
            fputcsv($handle, [$invoice['issuer']['company'], $invoice['recipient']['company']]);
            fputcsv($handle, [$invoice['issuer']['tax_id'], $invoice['recipient']['tax_id']]);
            fputcsv($handle, [$invoice['issuer']['address'], $invoice['recipient']['address']]);
            fputcsv($handle, [$invoice['issuer']['contact_email'], $invoice['recipient']['email']]);
            fputcsv($handle, []);

            // 3. Line Items Table Header
            fputcsv($handle, ['Item / Service Name', 'Entitlement Description', 'Unit Price (IDR)', 'Qty', 'Line Total (IDR)']);
            foreach ($invoice['line_items'] as $item) {
                fputcsv($handle, [
                    $item['name'],
                    $item['description'],
                    $item['unit_price'],
                    $item['quantity'],
                    $item['total'],
                ]);
            }
            fputcsv($handle, []);

            // 4. Financial Summary
            fputcsv($handle, ['', '', '', 'Subtotal', $invoice['subtotal']]);
            fputcsv($handle, ['', '', '', 'PPN (11% VAT)', $invoice['tax_amount']]);
            if ($invoice['discount_amount'] > 0) {
                fputcsv($handle, ['', '', '', 'Promotional Credit / Discount', -$invoice['discount_amount']]);
            }
            fputcsv($handle, ['', '', '', 'Total Amount Due (IDR)', $invoice['total_amount']]);

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /**
     * Export all billing statements and invoice records to CSV.
     */
    public function exportBillingLedger(Request $request)
    {
        $invoices = $this->vendorService->getInvoices();
        $filename = 'billing-ledger-' . date('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($invoices) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['NusaPark Enterprise - Subscription Billing Ledger']);
            fputcsv($handle, ['Generated At', date('d M Y, H:i') . ' WIB']);
            fputcsv($handle, ['Total Invoices Recorded', count($invoices)]);
            fputcsv($handle, []);

            fputcsv($handle, [
                'Invoice Reference',
                'Billing Period',
                'Issue Date',
                'Due Date',
                'Subtotal (IDR)',
                'PPN 11% Tax (IDR)',
                'Total Amount (IDR)',
                'Status',
                'Settlement Reference',
                'Settlement Date',
                'Payment Channel',
            ]);

            foreach ($invoices as $inv) {
                fputcsv($handle, [
                    $inv['invoice_number'],
                    $inv['billing_period'],
                    $inv['issue_date'],
                    $inv['due_date'],
                    $inv['subtotal'],
                    $inv['tax_amount'],
                    $inv['total_amount'],
                    strtoupper($inv['status']),
                    $inv['payment_reference'] ?? '-',
                    $inv['paid_at'] ?? '-',
                    $inv['payment_method'] ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    // =========================================================================
    // PHASE 2, PAGE 35: VENDOR NOTIFICATIONS & OPERATIONAL ALERTS
    // =========================================================================

    /**
     * Display the Vendor Notifications & Operational Alerts inbox (Page 35).
     */
    /**
     * Build scoped DB query for the authenticated vendor operator's notifications.
     */
    protected function vendorNotificationsBaseQuery(User $actor)
    {
        $vendorId = $actor->resolvedVendorId();

        $query = Notification::withoutVendorScope()
            ->with(['location', 'systemEvent'])
            ->where('portal_scope', 'vendor')
            ->whereNull('archived_at');

        if ($actor->isSuperAdmin() && $vendorId === null) {
            return $query;
        }

        if ($vendorId !== null) {
            $query->where('vendor_id', $vendorId);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($actor) {
            $q->where('user_id', $actor->id)->orWhereNull('user_id');
        });
    }

    /**
     * Format a DB Notification row into the exact array shape expected by vendor/notifications.blade.php.
     */
    protected function presentVendorNotification(Notification $n): array
    {
        $meta = is_array($n->metadata_json) ? $n->metadata_json : [];
        $rawCat = $n->category?->value ?? (string) $n->category;

        $uiCategory = match ($rawCat) {
            'parking', 'reservation' => 'session',
            'payment' => 'billing',
            'vehicle' => 'anpr',
            'security' => 'system',
            default => array_key_exists($rawCat, VendorService::NOTIFICATION_CATEGORIES) ? $rawCat : 'system',
        };

        $rawPriority = $n->priority?->value ?? 'info';
        $severity = match ($rawPriority) {
            'critical' => 'critical',
            'warning' => 'warning',
            default => 'info',
        };
        if (($meta['resolved'] ?? false) === true) {
            $severity = 'resolved';
        }

        return [
            'id' => (string) $n->id,
            'title' => $n->title,
            'message' => $n->message,
            'category' => $uiCategory,
            'raw_category' => $rawCat,
            'category_label' => VendorService::NOTIFICATION_CATEGORIES[$uiCategory] ?? ucfirst($uiCategory),
            'severity' => $severity,
            'severity_label' => VendorService::NOTIFICATION_SEVERITIES[$severity] ?? ucfirst($severity),
            'facility_id' => $n->location_id ? (string) $n->location_id : null,
            'facility_name' => $n->location?->name ?? ($meta['location_name'] ?? 'Platform Enterprise'),
            'device_id' => isset($meta['iot_device_id']) ? (string) $meta['iot_device_id'] : null,
            'device_name' => $meta['device_name'] ?? $meta['device_code'] ?? null,
            'event_reference' => $meta['reference_code'] ?? $meta['event_reference'] ?? $n->reference_id ?? $n->systemEvent?->event_uuid,
            'action_url' => $n->action_url,
            'action_label' => $meta['action_label'] ?? 'Inspect Related Workflow',
            'is_read' => (bool) $n->is_read,
            'read_at' => $n->read_at?->format('Y-m-d H:i:s'),
            'timestamp' => $n->created_at?->timestamp ?? time(),
            'created_at' => $n->created_at?->format('Y-m-d H:i:s') ?? '',
            'formatted_time' => $n->created_at?->diffForHumans() ?? 'just now',
        ];
    }

    /**
     * Display the real-time operational Notification Center (Page 34).
     */
    public function notifications(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $tenant = $this->vendorService->getVendorTenant();

        $vendorId = $actor->resolvedVendorId();
        $vendor = $vendorId ? \App\Models\Vendor::find($vendorId) : null;
        if ($vendor) {
            $tenant['id'] = (string) $vendor->id;
            $tenant['company_name'] = $vendor->company_name ?? $vendor->name ?? $tenant['company_name'];
            $tenant['brand_name'] = $vendor->name ?? $tenant['brand_name'];
        }

        $facilitiesData = $this->loadVendorFacilities($actor);
        $facilities = array_map(fn (array $f) => [
            'id' => (string) $f['id'],
            'name' => $f['name'],
        ], $facilitiesData['items'] ?? []);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'category' => (string) $request->query('category', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'severity' => (string) $request->query('severity', 'all'),
            'facility' => (string) $request->query('facility', 'all'),
            'date' => trim((string) $request->query('date', '')),
        ];

        $hasActiveFilters = ! empty($filters['q'])
            || ($filters['category'] !== 'all')
            || ($filters['status'] !== 'all')
            || ($filters['severity'] !== 'all')
            || ($filters['facility'] !== 'all')
            || ($filters['date'] !== '');

        $allModels = $this->vendorNotificationsBaseQuery($actor)->latest('id')->get();
        $allPresented = $allModels->map(fn (Notification $n) => $this->presentVendorNotification($n))->all();

        $filtered = array_values(array_filter($allPresented, function (array $item) use ($filters): bool {
            if ($filters['q'] !== '') {
                $q = strtolower($filters['q']);
                $match = str_contains(strtolower($item['title']), $q)
                    || str_contains(strtolower($item['message']), $q)
                    || str_contains(strtolower($item['facility_name'] ?? ''), $q)
                    || str_contains(strtolower($item['device_name'] ?? ''), $q)
                    || str_contains(strtolower((string) ($item['event_reference'] ?? '')), $q)
                    || str_contains(strtolower($item['id']), $q);
                if (! $match) {
                    return false;
                }
            }
            if ($filters['category'] !== 'all' && $item['category'] !== $filters['category']) {
                return false;
            }
            if ($filters['status'] === 'unread' && $item['is_read']) {
                return false;
            }
            if ($filters['status'] === 'read' && ! $item['is_read']) {
                return false;
            }
            if ($filters['severity'] !== 'all' && $item['severity'] !== $filters['severity']) {
                return false;
            }
            if ($filters['facility'] !== 'all' && (string) ($item['facility_id'] ?? '') !== $filters['facility']) {
                return false;
            }
            if ($filters['date'] !== '' && ! str_starts_with((string) $item['created_at'], $filters['date'])) {
                return false;
            }

            return true;
        }));

        $total = count($filtered);
        $perPage = 10;
        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $pagedNotifications = array_slice($filtered, $offset, $perPage);

        $unread = 0;
        $critical = 0;
        $warning = 0;
        $info = 0;
        $resolved = 0;
        $byCategory = ['gate' => 0, 'anpr' => 0, 'iot' => 0, 'capacity' => 0, 'session' => 0, 'billing' => 0, 'system' => 0];
        foreach ($allPresented as $item) {
            if (! $item['is_read']) {
                $unread++;
            }
            match ($item['severity']) {
                'critical' => $critical++,
                'warning' => $warning++,
                'resolved' => $resolved++,
                default => $info++,
            };
            if (isset($byCategory[$item['category']])) {
                $byCategory[$item['category']]++;
            }
        }

        $metrics = [
            'total' => count($allPresented),
            'unread' => $unread,
            'read' => max(0, count($allPresented) - $unread),
            'critical' => $critical,
            'warning' => $warning,
            'info' => $info,
            'resolved' => $resolved,
            'by_category' => $byCategory,
        ];

        return view('vendor.notifications', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'notifications' => $pagedNotifications,
            'metrics' => $metrics,
            'categories' => VendorService::NOTIFICATION_CATEGORIES,
            'severities' => VendorService::NOTIFICATION_SEVERITIES,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $totalPages,
                'total' => $total,
                'per_page' => $perPage,
                'from' => $total > 0 ? $offset + 1 : 0,
                'to' => min($offset + $perPage, $total),
            ],
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'activeNav' => 'notifications',
        ]);
    }

    /**
     * Mark a single vendor notification as read.
     */
    public function markNotificationRead(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $notification = is_numeric($id) ? Notification::withoutVendorScope()->find((int) $id) : null;

        if (! $notification) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Notification record not found.'], 404);
            }

            return redirect()->back()->with('error', 'Notification not found.');
        }

        Gate::forUser($actor)->authorize('update', $notification);

        if (! $notification->is_read) {
            $notification->forceFill(['is_read' => true, 'read_at' => now()])->save();
        }

        $unread = (clone $this->vendorNotificationsBaseQuery($actor))->where('is_read', false)->count();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'unread' => $unread,
            ]);
        }

        return redirect()->back()->with('success', 'Notification marked as read.');
    }

    /**
     * Mark all vendor notifications as read.
     */
    public function markAllNotificationsRead(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $count = $this->vendorNotificationsBaseQuery($actor)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'updated_count' => $count,
                'unread' => 0,
            ]);
        }

        return redirect()->back()->with('success', "All {$count} operational updates marked as read.");
    }

    /**
     * Mark multiple selected notifications as read in bulk.
     */
    public function bulkMarkNotificationsRead(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $ids = $request->input('ids');
        if (! is_array($ids) && $request->filled('ids_json')) {
            $decoded = json_decode((string) $request->input('ids_json'), true);
            $ids = is_array($decoded) ? $decoded : [];
        }

        $numericIds = array_values(array_filter(array_map(fn ($v) => is_numeric($v) ? (int) $v : null, is_array($ids) ? $ids : [])));

        $count = 0;
        if (! empty($numericIds)) {
            $count = $this->vendorNotificationsBaseQuery($actor)
                ->whereIn('id', $numericIds)
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                ]);
        }

        $unread = (clone $this->vendorNotificationsBaseQuery($actor))->where('is_read', false)->count();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'updated_count' => $count,
                'unread' => $unread,
            ]);
        }

        return redirect()->back()->with('success', "{$count} notifications marked as read.");
    }

    /**
     * Remove or dismiss a notification from the vendor inbox.
     */
    public function destroyNotification(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $notification = is_numeric($id) ? Notification::withoutVendorScope()->find((int) $id) : null;

        if (! $notification) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Notification record not found.'], 404);
            }

            return redirect()->back()->with('error', 'Notification not found.');
        }

        Gate::forUser($actor)->authorize('update', $notification);

        $notification->update(['archived_at' => now()]);
        $unread = (clone $this->vendorNotificationsBaseQuery($actor))->where('is_read', false)->count();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'unread' => $unread,
            ]);
        }

        return redirect()->back()->with('success', 'Notification dismissed from inbox.');
    }

    /**
     * API endpoint to retrieve full details for a single notification.
     */
    public function apiNotificationDetail(Request $request, string $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $notification = is_numeric($id)
            ? Notification::withoutVendorScope()->with(['location', 'systemEvent'])->find((int) $id)
            : null;

        if (! $notification) {
            return response()->json([
                'success' => false,
                'message' => 'Notification record not found.',
            ], 404);
        }

        Gate::forUser($actor)->authorize('view', $notification);

        return response()->json([
            'success' => true,
            'notification' => $this->presentVendorNotification($notification),
        ]);
    }

    /**
     * API endpoint returning current authoritative unread count.
     */
    public function apiNotificationUnreadCount(Request $request): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);

        return response()->json([
            'success' => true,
            'unread' => (clone $this->vendorNotificationsBaseQuery($actor))->where('is_read', false)->count(),
            'refresh_mode' => 'polling',
            'poll_interval_seconds' => 15,
        ]);
    }

    // =========================================================================
    // PHASE 2, PAGE 36: VENDOR SETTINGS & PREFERENCES
    // =========================================================================

    /**
     * Display the Vendor Settings & Organization Profile page (Page 36).
     */
    public function settings(Request $request): View
    {
        $tenant = $this->vendorService->getVendorTenant();
        $facilities = $this->vendorService->getFacilities();
        $settings = $this->vendorService->getVendorSettings();

        $validTabs = ['profile', 'contact', 'operational', 'notifications', 'security'];
        $activeTab = $request->query('tab', 'profile');
        if (!in_array($activeTab, $validTabs)) {
            $activeTab = 'profile';
        }

        return view('vendor.settings', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'settings' => $settings,
            'activeTab' => $activeTab,
            'activeNav' => 'settings',
        ]);
    }

    /**
     * Update vendor organization settings or operational preferences.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $section = $request->input('section', 'profile');

        if ($section === 'profile') {
            $validated = $request->validate([
                'company_name' => 'required|string|min:3|max:150',
                'brand_name' => 'required|string|min:2|max:100',
                'description' => 'nullable|string|max:500',
                'logo' => 'nullable|file|mimes:jpeg,png,jpg,svg|max:2048',
            ]);

            if ($request->hasFile('logo') && $request->file('logo')->isValid()) {
                $file = $request->file('logo');
                $filename = 'vdr-logo-' . time() . '.' . $file->getClientOriginalExtension();
                $destPath = public_path('uploads/vendor');
                if (!file_exists($destPath)) {
                    mkdir($destPath, 0755, true);
                }
                $file->move($destPath, $filename);
                $validated['logo_url'] = '/uploads/vendor/' . $filename;
            }

            $this->vendorService->updateSettingsSection('profile', $validated);
            $msg = 'Organization profile details and brand logo updated successfully.';
        } elseif ($section === 'contact') {
            $validated = $request->validate([
                'address' => 'required|string|max:255',
                'city' => 'required|string|max:100',
                'postal_code' => 'required|string|max:10',
                'email' => 'required|email|max:100',
                'billing_email' => 'required|email|max:100',
                'phone' => 'required|string|max:30',
                'emergency_hotline' => 'required|string|max:30',
                'website' => 'nullable|string|max:150',
            ]);
            $this->vendorService->updateSettingsSection('contact', $validated);
            $msg = 'Corporate contact information saved successfully.';
        } elseif ($section === 'operational') {
            $validated = $request->validate([
                'default_facility_id' => 'required|string',
                'anpr_confidence_threshold' => 'required|integer|min:50|max:99',
                'barrier_auto_close_delay' => 'required|integer|min:3|max:30',
                'overstay_alert_hours' => 'required|integer|min:6|max:168',
                'capacity_warning_threshold' => 'required|integer|min:50|max:98',
                'allow_manual_gate_override' => 'nullable|boolean',
                'require_anpr_two_stage' => 'nullable|boolean',
                'timezone' => 'required|string|in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura',
                'locale' => 'required|string|in:id_ID,en_US',
                'date_format' => 'required|string',
            ]);
            $this->vendorService->updateSettingsSection('operational', $validated);
            $this->vendorService->updateSettingsSection('localization', $validated);
            $msg = 'Operational preferences and localization parameters saved successfully.';
        } elseif ($section === 'notifications') {
            $data = [
                'email_critical_alerts' => $request->has('email_critical_alerts'),
                'email_daily_digest' => $request->has('email_daily_digest'),
                'email_billing_invoices' => $request->has('email_billing_invoices'),
                'inapp_alerts' => $request->has('inapp_alerts'),
                'sms_emergency_dispatch' => $request->has('sms_emergency_dispatch'),
                'push_mobile_alerts' => $request->has('push_mobile_alerts'),
            ];
            $this->vendorService->updateSettingsSection('notifications', $data);
            $msg = 'Notification delivery preferences updated successfully.';
        } elseif ($section === 'security') {
            $validated = $request->validate([
                'session_timeout_hours' => 'required|integer|min:1|max:72',
                'two_factor_enabled' => 'nullable|boolean',
            ]);
            $this->vendorService->updateSettingsSection('security', $validated);
            $msg = 'Account security policy and session limits saved successfully.';
        } else {
            return redirect()->route('vendor.settings')->with('error', 'Invalid settings section specified.');
        }

        return redirect()->route('vendor.settings', ['tab' => $section])->with('success', $msg);
    }

    /**
     * Restore settings and operational preferences to factory defaults.
     */
    public function resetSettingsDefaults(Request $request): RedirectResponse
    {
        $this->vendorService->resetSettingsDefaults();
        return redirect()->route('vendor.settings')->with('success', 'All organization settings and preferences have been restored to factory defaults.');
    }

    /**
     * API endpoint returning current settings structure.
     */
    public function apiSettings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'settings' => $this->vendorService->getVendorSettings(),
        ]);
    }

    /**
     * Query real database ParkingSession rows scoped to current vendor tenant.
     *
     * @return list<array<string, mixed>>
     */
    protected function queryVendorSessions(User $actor, string $facilityId, array $filters): array
    {
        $query = ParkingDomainHelper::scopeQueryForActor(ParkingSession::query(), $actor)
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'vehicle', 'user', 'ticket', 'transactions.payments', 'transactions.paymentMethod']);

        if ($facilityId !== 'all' && is_numeric($facilityId)) {
            $query->where('location_id', (int) $facilityId);
        }

        if (! empty($filters['area']) && $filters['area'] !== 'all' && is_numeric($filters['area'])) {
            $query->where('parking_area_id', (int) $filters['area']);
        }

        $period = $filters['period'] ?? 'all';
        $now = now('Asia/Jakarta');
        if ($period === 'today') {
            $query->where('entered_at', '>=', $now->copy()->startOfDay()->utc());
        } elseif ($period === 'yesterday') {
            $query->whereBetween('entered_at', [
                $now->copy()->subDay()->startOfDay()->utc(),
                $now->copy()->subDay()->endOfDay()->utc(),
            ]);
        } elseif ($period === '7days') {
            $query->where('entered_at', '>=', $now->copy()->subDays(6)->startOfDay()->utc());
        }

        $items = $query->get()->map(
            fn (ParkingSession $s) => TransactionWebPresenter::vendorSession($s, $this->pricingEngine)
        );

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $items = $items->filter(fn (array $s) => match ($status) {
                'active' => $s['session_status'] === 'active',
                'completed' => $s['session_status'] === 'completed',
                'attention' => $s['session_status'] === 'attention_required',
                default => true,
            });
        }

        $payStatus = $filters['payment_status'] ?? 'all';
        if ($payStatus !== 'all') {
            $items = $items->filter(fn (array $s) => $s['payment_status'] === $payStatus);
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $items = $items->filter(function (array $s) use ($needle) {
                $hay = mb_strtolower(
                    $s['session_code'] . ' ' . $s['vehicle_plate'] . ' ' . $s['vehicle_model']
                    . ' ' . $s['slot_code'] . ' ' . $s['driver_name']
                );

                return str_contains($hay, $needle);
            });
        }

        $sort = $filters['sort'] ?? 'entry_desc';
        $sorted = match ($sort) {
            'entry_asc' => $items->sortBy('entry_timestamp'),
            'duration_desc' => $items->sortByDesc('duration_minutes'),
            'duration_asc' => $items->sortBy('duration_minutes'),
            'fee_desc' => $items->sortByDesc('total_fee'),
            'plate_asc' => $items->sortBy('vehicle_plate'),
            default => $items->sortByDesc('entry_timestamp'),
        };

        return $sorted->values()->all();
    }

    /**
     * Query real database Transaction rows scoped to current vendor tenant.
     *
     * @return list<array<string, mixed>>
     */
    protected function queryVendorTransactions(User $actor, string $facilityId, array $filters): array
    {
        $query = ParkingDomainHelper::scopeQueryForActor(Transaction::query(), $actor)
            ->with(['location.vendor', 'parkingSession.entryGate', 'parkingSession.exitGate', 'parkingSession.vehicle', 'reservation', 'paymentMethod', 'user', 'payments']);

        if ($facilityId !== 'all' && is_numeric($facilityId)) {
            $query->where('location_id', (int) $facilityId);
        }

        $period = $filters['period'] ?? 'all';
        $now = now('Asia/Jakarta');
        if ($period === 'today') {
            $query->where('created_at', '>=', $now->copy()->startOfDay()->utc());
        } elseif ($period === 'yesterday') {
            $query->whereBetween('created_at', [
                $now->copy()->subDay()->startOfDay()->utc(),
                $now->copy()->subDay()->endOfDay()->utc(),
            ]);
        } elseif ($period === '7days') {
            $query->where('created_at', '>=', $now->copy()->subDays(6)->startOfDay()->utc());
        }

        $items = $query->get()->map(fn (Transaction $t) => TransactionWebPresenter::vendorTransaction($t));

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $items = $items->filter(fn (array $t) => $t['transaction_status'] === $status);
        }

        $method = $filters['payment_method'] ?? 'all';
        if ($method !== 'all') {
            $items = $items->filter(fn (array $t) => $t['payment_method'] === $method);
        }

        $settlement = $filters['settlement_status'] ?? 'all';
        if ($settlement !== 'all') {
            $items = $items->filter(fn (array $t) => $t['settlement_status'] === $settlement);
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $items = $items->filter(function (array $t) use ($needle) {
                $hay = mb_strtolower(
                    $t['transaction_reference'] . ' ' . ($t['provider_reference'] ?? '')
                    . ' ' . $t['payable_reference'] . ' ' . $t['vehicle_plate'] . ' ' . $t['gateway_provider']
                );

                return str_contains($hay, $needle);
            });
        }

        $sort = $filters['sort'] ?? 'date_desc';
        $sorted = match ($sort) {
            'date_asc' => $items->sortBy('created_timestamp'),
            'amount_desc' => $items->sortByDesc('amount'),
            'amount_asc' => $items->sortBy('amount'),
            'status_asc' => $items->sortBy('transaction_status'),
            default => $items->sortByDesc('created_timestamp'),
        };

        return $sorted->values()->all();
    }

    /**
     * Compute real database revenue analytics scoped to vendor tenant.
     */
    protected function computeVendorRevenueAnalytics(
        User $actor,
        \Illuminate\Support\Collection $facilityModels,
        string $facilityId,
        string $period,
        bool $compare,
    ): array {
        $txQuery = ParkingDomainHelper::scopeQueryForActor(Transaction::query(), $actor)
            ->with(['location', 'paymentMethod', 'payments']);

        $scopedFacilities = $facilityModels;
        if ($facilityId !== 'all' && is_numeric($facilityId)) {
            $txQuery->where('location_id', (int) $facilityId);
            $scopedFacilities = $facilityModels->where('id', (int) $facilityId)->values();
        }

        return TransactionWebPresenter::buildRevenueAnalytics(
            $txQuery->get(),
            $scopedFacilities,
            $facilityId,
            $period,
            $compare
        );
    }

    /**
     * Phase 9: Vendor Reservations Portal & Check-In Management.
     */
    public function reservations(Request $request): View
    {
        $actor = $this->resolveVendorUser($request);
        $this->availabilityService->releaseExpiredReservations();

        $tenant = ParkingWebPresenter::vendorTenant($actor);
        $facData = $this->loadVendorFacilities($actor);
        $facilityModels = $facData['models'];

        $filters = [
            'facility' => (string) $request->query('facility', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'payment_status' => (string) $request->query('payment_status', 'all'),
            'q' => trim((string) $request->query('q', '')),
            'date' => (string) $request->query('date', ''),
        ];

        $query = ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)
            ->with(['location', 'parkingArea', 'parkingSlot', 'user', 'vehicle', 'parkingSession', 'transactions.payments']);

        if ($filters['facility'] !== 'all' && is_numeric($filters['facility'])) {
            $query->where('location_id', (int) $filters['facility']);
        }
        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if ($filters['payment_status'] !== 'all') {
            $query->where('payment_status', $filters['payment_status']);
        }
        if ($filters['date'] !== '') {
            $query->whereDate('scheduled_start_at', $filters['date']);
        }
        if ($filters['q'] !== '') {
            $needle = $filters['q'];
            $query->where(function ($sub) use ($needle) {
                $sub->where('reservation_code', 'like', "%{$needle}%")
                    ->orWhere('plate_number', 'like', "%{$needle}%");
            });
        }

        $reservations = $query->latest('id')->paginate(15)->withQueryString();

        $allScoped = ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)->get();
        $kpis = [
            'total' => $allScoped->count(),
            'confirmed' => $allScoped->where('status', \App\Enums\ReservationStatus::Confirmed)->count(),
            'awaiting_payment' => $allScoped->filter(fn (Reservation $r) => $r->status->isAwaitingPayment())->count(),
            'checked_in' => $allScoped->where('status', \App\Enums\ReservationStatus::CheckedIn)->count(),
        ];

        return view('vendor.reservations', [
            'tenant' => $tenant,
            'facilities' => $facData['items'],
            'facilityModels' => $facilityModels,
            'reservations' => $reservations,
            'kpis' => $kpis,
            'filters' => $filters,
            'canManageSessions' => $actor->hasPermission('manage_parking_sessions', $actor->resolvedVendorId()),
            'updatedAt' => now()->toIso8601String(),
        ]);
    }

    public function checkInReservation(Request $request, int $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $reservation = Reservation::withoutVendorScope()->findOrFail($id);
        Gate::forUser($actor)->authorize('checkIn', $reservation);

        try {
            $result = $this->reservationService->checkInReservation($actor, $reservation, [
                'entry_method' => 'operator_manual',
                'force_override' => (bool) $request->boolean('force_override', false),
            ]);
        } catch (DomainConflictException $e) {
            return redirect('/vendor/reservations')->withErrors(['reservation' => $e->getMessage()]);
        }

        return redirect('/vendor/reservations')
            ->with('success', "Reservation {$result['reservation']->reservation_code} checked in (Session {$result['session']->session_code}).");
    }

    public function cancelReservation(Request $request, int $id): RedirectResponse
    {
        $actor = $this->resolveVendorUser($request);
        $reservation = Reservation::withoutVendorScope()->findOrFail($id);
        Gate::forUser($actor)->authorize('cancel', $reservation);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        try {
            $cancelled = $this->reservationService->cancelReservation(
                $actor,
                $reservation,
                (string) $validated['cancellation_reason']
            );
        } catch (DomainConflictException $e) {
            return redirect('/vendor/reservations')->withErrors(['reservation' => $e->getMessage()]);
        }

        return redirect('/vendor/reservations')
            ->with('success', "Reservation {$cancelled->reservation_code} cancelled by operator.");
    }

    public function apiReservation(Request $request, int $id): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $reservation = Reservation::withoutVendorScope()->find($id);
        if (! $reservation) {
            return response()->json(['success' => false, 'message' => 'Reservation not found.'], 404);
        }

        Gate::forUser($actor)->authorize('view', $reservation);
        $reservation->load([
            'location' => fn ($q) => $q->withoutVendorScope(),
            'parkingArea' => fn ($q) => $q->withoutVendorScope(),
            'parkingSlot' => fn ($q) => $q->withoutVendorScope(),
            'user',
            'vehicle',
            'parkingSession' => fn ($q) => $q->withoutVendorScope(),
            'transactions.payments',
        ]);

        return response()->json([
            'success' => true,
            'data' => (new \App\Http\Resources\ReservationResource($reservation))->resolve($request),
        ]);
    }

    public function apiReservationsPoll(Request $request): JsonResponse
    {
        $actor = $this->resolveVendorUser($request);
        $this->availabilityService->releaseExpiredReservations();

        $allScoped = ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)
            ->latest('id')
            ->limit(25)
            ->with(['location', 'parkingArea', 'parkingSlot', 'user'])
            ->get();

        return response()->json([
            'success' => true,
            'kpis' => [
                'total' => ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)->count(),
                'confirmed' => ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)->where('status', 'confirmed')->count(),
                'checked_in' => ParkingDomainHelper::scopeQueryForActor(Reservation::query(), $actor)->where('status', 'checked_in')->count(),
            ],
            'updated_at' => now()->toIso8601String(),
        ]);
    }
}




