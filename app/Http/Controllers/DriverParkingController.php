<?php

namespace App\Http\Controllers;

use App\Enums\ParkingSessionStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\DomainConflictException;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Parking\LocationSearchService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingPricingEngine;
use App\Services\Reservation\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DriverParkingController extends Controller
{
    public function __construct(
        protected ParkingPricingEngine $pricingEngine,
        protected ParkingAvailabilityService $availabilityService,
        protected LocationSearchService $searchService,
        protected ReservationService $reservationService,
    ) {}

    public function dashboard(Request $request): View
    {
        $user = Auth::user();
        $this->availabilityService->releaseExpiredReservations();

        $activeSession = ParkingSession::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'ticket', 'vehicle'])
            ->whereIn('status', ParkingSessionStatus::activeValues())
            ->latest('entered_at')
            ->first();

        $estimate = $activeSession ? $this->pricingEngine->estimate($activeSession) : null;

        $upcomingReservation = Reservation::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle'])
            ->whereIn('status', [
                ReservationStatus::Pending->value,
                ReservationStatus::AwaitingPayment->value,
                ReservationStatus::PendingPayment->value,
                ReservationStatus::Confirmed->value,
            ])
            ->orderBy('scheduled_start_at')
            ->first();

        $vehicles = Vehicle::where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderBy('plate_number')
            ->get();

        $search = $this->searchService->search(['available_only' => false], $user, 4);
        $nearbyLocations = array_slice($search['items'], 0, 3);

        $alerts = Notification::where('user_id', $user->id)
            ->latest('id')
            ->limit(3)
            ->get();

        $stats = [
            'locations_count' => Location::withoutVendorScope()->where('status', 'operational')->count(),
            'active_sessions_count' => ParkingSession::withoutVendorScope()->whereIn('status', ParkingSessionStatus::activeValues())->count(),
            'users_count' => User::count(),
        ];

        return view('dashboard', [
            'hasActiveParking' => $activeSession !== null,
            'activeSession' => $activeSession,
            'estimate' => $estimate,
            'upcomingReservation' => $upcomingReservation,
            'vehicles' => $vehicles,
            'nearbyLocations' => $nearbyLocations,
            'alerts' => $alerts,
            'stats' => $stats,
        ]);
    }

    public function activeParking(Request $request): View
    {
        $user = Auth::user();

        $activeSession = ParkingSession::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'ticket', 'vehicle', 'transactions'])
            ->whereIn('status', ParkingSessionStatus::activeValues())
            ->latest('entered_at')
            ->first();

        $estimate = $activeSession ? $this->pricingEngine->estimate($activeSession) : null;

        return view('active-parking', [
            'hasActiveSession' => $activeSession !== null,
            'activeSession' => $activeSession,
            'estimate' => $estimate,
        ]);
    }

    public function reservations(Request $request): View
    {
        $user = Auth::user();
        $this->availabilityService->releaseExpiredReservations();

        $locations = Location::withoutVendorScope()
            ->where('status', 'operational')
            ->with([
                'parkingAreas' => fn ($q) => $q->where('status', 'active')->whereNull('deleted_at')->orderBy('name'),
                'parkingSlots' => fn ($q) => $q->where('is_active', true)->where('is_reservable', true)->whereNull('deleted_at')->orderBy('slot_code'),
                'parkingRates' => fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'),
            ])
            ->orderBy('name')
            ->get();

        $selectedLocationId = $request->filled('location_id')
            ? (int) $request->query('location_id')
            : ($locations->first()?->id);
        $selectedLocation = $locations->firstWhere('id', $selectedLocationId) ?? $locations->first();

        $availability = $selectedLocation
            ? $this->availabilityService->getDetailedLocationAvailability($selectedLocation)
            : null;

        $vehicles = Vehicle::where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderBy('plate_number')
            ->get();

        $reservations = Reservation::ownedByDriver($user)
            ->with(['location', 'parkingArea', 'parkingSlot', 'vehicle', 'parkingSession', 'transactions.payments'])
            ->latest('id')
            ->limit(20)
            ->get();

        $supported = $selectedLocation ? (bool) $selectedLocation->supports_reservation : ($request->query('supported', '1') === '1');

        return view('reservations', [
            'supported' => $supported,
            'locations' => $locations,
            'selectedLocation' => $selectedLocation,
            'availability' => $availability,
            'vehicles' => $vehicles,
            'reservations' => $reservations,
            'updatedAt' => $availability['updated_at'] ?? now()->toIso8601String(),
        ]);
    }

    public function storeReservation(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'parking_area_id' => ['nullable', 'integer', 'exists:parking_areas,id'],
            'parking_slot_id' => ['nullable', 'integer', 'exists:parking_slots,id'],
            'vehicle_id' => ['required', 'integer'],
            'scheduled_date' => ['required', 'date'],
            'arrival_time' => ['required', 'string', 'max:10'],
            'duration_hours' => ['required', 'integer', 'min:1', 'max:24'],
        ]);

        try {
            $result = $this->reservationService->createReservation($user, $validated);
            $reservation = $result['reservation'];
        } catch (DomainConflictException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['reservation' => $e->getMessage()]);
        } catch (ValidationException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors($e->errors());
        }

        return redirect('/reservations')
            ->with('success', "Reservation {$reservation->reservation_code} created for {$reservation->location?->name}.");
    }

    public function cancelReservation(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $reservation = Reservation::ownedByDriver($user)->findOrFail($id);

        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $cancelled = $this->reservationService->cancelReservation(
                $user,
                $reservation,
                (string) ($validated['cancellation_reason'] ?: 'Cancelled by driver via portal.')
            );
        } catch (DomainConflictException $e) {
            return redirect('/reservations')->withErrors(['reservation' => $e->getMessage()]);
        }

        return redirect('/reservations')
            ->with('success', "Reservation {$cancelled->reservation_code} cancelled (Refund status: {$cancelled->refund_status}).");
    }
}
