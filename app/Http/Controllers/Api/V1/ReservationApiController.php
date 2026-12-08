<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Reservation\CancelReservationRequest;
use App\Http\Requests\Api\Reservation\CheckInReservationRequest;
use App\Http\Requests\Api\Reservation\StoreReservationRequest;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingTicketResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReservationResource;
use App\Http\Resources\ReservationTicketResource;
use App\Http\Resources\TransactionResource;
use App\Models\Reservation;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Reservation\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReservationApiController extends Controller
{
    public function __construct(
        protected ReservationService $reservationService,
        protected ParkingAvailabilityService $availabilityService,
    ) {}

    public function store(StoreReservationRequest $request): JsonResponse
    {
        try {
            $result = $this->reservationService->createReservation($request->user(), $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'meta' => $e->context,
            ], 409);
        }

        $statusCode = $result['idempotent_replay'] ? 200 : 201;

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay']
                ? 'Reservation retrieved idempotently.'
                : 'Reservation created successfully.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => [
                'reservation' => (new ReservationResource($result['reservation']))->resolve($request),
                'payment' => $result['payment'] ? (new PaymentResource($result['payment']))->resolve($request) : null,
                'transaction' => $result['transaction'] ? (new TransactionResource($result['transaction']))->resolve($request) : null,
            ],
        ], $statusCode);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Reservation::class);

        $this->availabilityService->releaseExpiredReservations();

        $query = Reservation::withoutVendorScope()
            ->with([
                'location' => fn ($q) => $q->withoutVendorScope(),
                'parkingArea' => fn ($q) => $q->withoutVendorScope(),
                'parkingSlot' => fn ($q) => $q->withoutVendorScope(),
                'vehicle',
                'user',
                'parkingSession' => fn ($q) => $q->withoutVendorScope(),
                'transactions.payments',
            ]);

        if ($actor->isSuperAdmin()) {
            if ($request->filled('vendor_id')) {
                $query->where('vendor_id', (int) $request->query('vendor_id'));
            }
        } elseif ($actor->isVendor()) {
            $vendorId = $actor->resolvedVendorId();
            if ($vendorId === null) {
                return response()->json(['status' => 'error', 'message' => 'Vendor tenant context missing.'], 403);
            }
            $query->where('vendor_id', $vendorId);
        } else {
            $query->where('user_id', $actor->id);
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', (int) $request->query('location_id'));
        }

        if ($request->filled('plate_number')) {
            $plate = strtoupper(trim((string) $request->query('plate_number')));
            $query->where('plate_number', 'like', "%{$plate}%");
        }

        if ($request->filled('date')) {
            $date = (string) $request->query('date');
            $query->whereDate('scheduled_start_at', $date);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $paginator->getCollection()->map(
                fn (Reservation $r) => (new ReservationResource($r))->resolve($request)
            ),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'updated_at' => now()->toIso8601String(),
                'refresh_mode' => 'polling',
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $reservation = Reservation::withoutVendorScope()->find($id);
        if (! $reservation) {
            return response()->json(['status' => 'error', 'message' => 'Reservation not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $reservation);

        $reservation->load([
            'location' => fn ($q) => $q->withoutVendorScope(),
            'parkingArea' => fn ($q) => $q->withoutVendorScope(),
            'parkingSlot' => fn ($q) => $q->withoutVendorScope(),
            'vehicle',
            'user',
            'parkingSession' => fn ($q) => $q->withoutVendorScope(),
            'transactions.payments',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => (new ReservationResource($reservation))->resolve($request),
        ]);
    }

    public function cancel(CancelReservationRequest $request, int $id): JsonResponse
    {
        $reservation = Reservation::withoutVendorScope()->find($id);
        if (! $reservation) {
            return response()->json(['status' => 'error', 'message' => 'Reservation not found.'], 404);
        }

        try {
            $cancelled = $this->reservationService->cancelReservation(
                $request->user(),
                $reservation,
                (string) $request->validated('cancellation_reason')
            );
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'meta' => $e->context,
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Reservation cancelled successfully.',
            'data' => (new ReservationResource($cancelled))->resolve($request),
        ]);
    }

    public function checkIn(CheckInReservationRequest $request, int $id): JsonResponse
    {
        $reservation = Reservation::withoutVendorScope()->find($id);
        if (! $reservation) {
            return response()->json(['status' => 'error', 'message' => 'Reservation not found.'], 404);
        }

        try {
            $result = $this->reservationService->checkInReservation($request->user(), $reservation, $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'meta' => $e->context,
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Reservation checked in and parking session started.',
            'data' => [
                'reservation' => (new ReservationResource($result['reservation']))->resolve($request),
                'session' => (new ParkingSessionResource($result['session']))->resolve($request),
                'ticket' => (new ParkingTicketResource($result['ticket']))->resolve($request),
                'open_command' => $result['open_command'] ? [
                    'id' => $result['open_command']->id,
                    'command_uuid' => $result['open_command']->command_uuid,
                    'command_type' => $result['open_command']->command_type,
                ] : null,
            ],
        ]);
    }

    public function ticket(Request $request, int $id): JsonResponse
    {
        $reservation = Reservation::withoutVendorScope()->find($id);
        if (! $reservation) {
            return response()->json(['status' => 'error', 'message' => 'Reservation not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('viewTicket', $reservation);

        $reservation->load([
            'location' => fn ($q) => $q->withoutVendorScope(),
            'parkingArea' => fn ($q) => $q->withoutVendorScope(),
            'parkingSlot' => fn ($q) => $q->withoutVendorScope(),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => (new ReservationTicketResource($reservation))->resolve($request),
        ]);
    }
}
