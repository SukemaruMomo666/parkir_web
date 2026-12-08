<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\InitiatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\TransactionResource;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Payment\ParkingPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentApiController extends Controller
{
    public function __construct(
        protected ParkingPaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Payment::class);

        $query = Payment::withoutVendorScope()
            ->with(['transaction', 'parkingSession', 'reservation', 'paymentMethod']);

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
            $query->where(function ($q) use ($actor) {
                $q->whereHas('transaction', fn ($tq) => $tq->withoutVendorScope()->where('user_id', $actor->id))
                    ->orWhereHas('parkingSession', fn ($sq) => $sq->withoutVendorScope()->where('user_id', $actor->id))
                    ->orWhereHas('reservation', fn ($rq) => $rq->withoutVendorScope()->where('user_id', $actor->id));
            });
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', strtolower((string) $request->query('status')));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $query->latest('id')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $paginator->getCollection()->map(
                fn (Payment $p) => (new PaymentResource($p))->resolve($request)
            ),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(InitiatePaymentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! empty($validated['reservation_id'])) {
            $reservation = Reservation::withoutVendorScope()
                ->with('location')
                ->find($validated['reservation_id']);

            if (! $reservation) {
                return response()->json(['status' => 'error', 'message' => 'Reservation not found.'], 404);
            }

            try {
                $result = $this->paymentService->initiateReservationPayment($request->user(), $reservation, $validated);
            } catch (DomainConflictException $e) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ], 409);
            }
        } else {
            $session = ParkingSession::withoutVendorScope()
                ->with('location')
                ->find($validated['parking_session_id']);

            if (! $session) {
                return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
            }

            try {
                $result = $this->paymentService->initiatePayment($request->user(), $session, $validated);
            } catch (DomainConflictException $e) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ], 409);
            }
        }

        $statusCode = $result['idempotent_replay'] ? 200 : 201;

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay']
                ? 'Payment intent retrieved idempotently.'
                : 'Payment attempt created and awaiting gateway verification.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => [
                'payment' => (new PaymentResource($result['payment']))->resolve($request),
                'transaction' => (new TransactionResource($result['transaction']))->resolve($request),
            ],
        ], $statusCode);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $payment = Payment::withoutVendorScope()
            ->with(['transaction', 'parkingSession', 'reservation', 'paymentMethod'])
            ->find($id);

        if (! $payment) {
            return response()->json(['status' => 'error', 'message' => 'Payment record not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $payment);

        return response()->json([
            'status' => 'success',
            'data' => (new PaymentResource($payment))->resolve($request),
        ]);
    }
}
