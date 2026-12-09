<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CorrectSessionPlateRequest;
use App\Http\Requests\Api\ParkingSessionEntryRequest;
use App\Http\Requests\Api\ParkingSessionExitRequest;
use App\Http\Resources\GateCommandResource;
use App\Http\Resources\ParkingSessionResource;
use App\Http\Resources\ParkingTicketResource;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Services\IoT\GateCommandService;
use App\Services\Parking\ParkingSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParkingSessionApiController extends Controller
{
    public function __construct(
        protected ParkingSessionService $sessionService,
    ) {}

    public function entry(ParkingSessionEntryRequest $request): JsonResponse
    {
        try {
            $result = $this->sessionService->recordEntry($request->user(), $request->validated());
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
                ? 'Parking session retrieved idempotently.'
                : 'Vehicle entry recorded and ticket issued.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => [
                'session' => (new ParkingSessionResource($result['session']))->resolve($request),
                'ticket' => $result['ticket'] ? (new ParkingTicketResource($result['ticket']))->resolve($request) : null,
            ],
        ], $statusCode);
    }

    public function driverEntry(ParkingSessionEntryRequest $request, GateCommandService $commandService): JsonResponse
    {
        try {
            $result = $this->sessionService->recordDriverEntry($request->user(), $request->validated());
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'meta' => $e->context,
            ], 409);
        }

        $session = $result['session'];
        $openCommand = null;

        if (! $result['idempotent_replay'] && $session->entry_gate_id) {
            $gate = ParkingGate::withoutVendorScope()->find($session->entry_gate_id);
            if ($gate) {
                $openCommand = $commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::OpenGate,
                    payload: [
                        'action' => 'open',
                        'direction' => 'entry',
                        'session_code' => $session->session_code,
                        'ticket_number' => $result['ticket']?->ticket_number,
                        'plate_number' => $session->plate_number,
                        'trigger' => 'mobile_driver_tap',
                    ],
                    session: $session,
                    actor: $request->user(),
                    source: 'mobile_driver_entry',
                    reason: "Driver mobile tap-to-open for {$session->session_code}"
                )['command'];

                $commandService->issueCommand(
                    gate: $gate,
                    type: GateCommandType::DisplayMessage,
                    payload: [
                        'screen' => 'entry_granted',
                        'title' => 'NusaPark',
                        'gate_name' => $gate->name,
                        'plate_number' => $session->plate_number,
                        'ticket_number' => $result['ticket']?->ticket_number,
                        'line_1' => 'SELAMAT DATANG',
                        'line_2' => $session->plate_number,
                    ],
                    session: $session,
                    actor: $request->user(),
                    source: 'mobile_driver_lcd',
                    reason: 'Display welcome message on mobile driver entry'
                );
            }
        }

        $statusCode = $result['idempotent_replay'] ? 200 : 201;

        return response()->json([
            'status' => 'success',
            'message' => $result['idempotent_replay']
                ? 'Parking session retrieved idempotently.'
                : 'Entry recorded, ticket issued, and gate open command queued.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => [
                'session' => (new ParkingSessionResource($session))->resolve($request),
                'ticket' => $result['ticket'] ? (new ParkingTicketResource($result['ticket']))->resolve($request) : null,
                'open_command' => $openCommand ? (new GateCommandResource($openCommand))->resolve($request) : null,
            ],
        ], $statusCode);
    }

    public function driverLocationGates(int $id): JsonResponse
    {
        $gates = ParkingGate::withoutVendorScope()
            ->where('location_id', $id)
            ->whereIn('operational_status', ['operational', 'open'])
            ->whereIn('direction', ['entry', 'bidirectional'])
            ->orderBy('id')
            ->get(['id', 'location_id', 'code', 'name', 'direction', 'operational_status', 'barrier_state', 'vehicle_present']);

        return response()->json([
            'status' => 'success',
            'data' => $gates,
        ]);
    }

    public function active(Request $request): JsonResponse
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ParkingSession::class);

        $query = ParkingSession::withoutVendorScope()
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'ticket'])
            ->whereIn('status', ParkingSessionStatus::activeValues());

        if ($user->isSuperAdmin()) {
            if ($request->filled('vendor_id')) {
                $query->where('vendor_id', (int) $request->query('vendor_id'));
            }
        } elseif ($user->isVendor()) {
            $vendorId = $user->resolvedVendorId();
            if ($vendorId === null) {
                return response()->json(['status' => 'error', 'message' => 'Vendor context required.'], 403);
            }
            $query->where('vendor_id', $vendorId);
        } else {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', (int) $request->query('location_id'));
        }

        if ($request->filled('plate_number')) {
            $plateKey = ParkingSessionService::normalizePlateKey((string) $request->query('plate_number'));
            $query->whereRaw("REPLACE(UPPER(plate_number), ' ', '') LIKE ?", ["%{$plateKey}%"]);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $query->latest('entered_at')->paginate($perPage);

        $items = $paginator->getCollection()->map(
            fn (ParkingSession $session) => (new ParkingSessionResource($session))->resolve($request)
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

    public function show(Request $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()
            ->with(['location', 'parkingArea', 'parkingSlot', 'entryGate', 'exitGate', 'ticket', 'transactions.payments'])
            ->find($id);

        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $session);

        $estimate = $session->status->isOpen()
            ? $this->sessionService->estimate($session)
            : null;

        return response()->json([
            'status' => 'success',
            'data' => (new ParkingSessionResource($session))->resolve($request),
            'estimate' => $estimate,
        ]);
    }

    public function estimate(Request $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()
            ->with(['location'])
            ->find($id);

        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $session);

        $estimate = $this->sessionService->estimate($session);

        return response()->json([
            'status' => 'success',
            'data' => $estimate,
        ]);
    }

    public function calculate(Request $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()->find($id);

        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
        }

        try {
            $result = $this->sessionService->calculateFee($request->user(), $session);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'session' => (new ParkingSessionResource($result['session']))->resolve($request),
                'calculation' => $result['calculation'],
            ],
        ]);
    }

    public function exit(ParkingSessionExitRequest $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()->find($id);

        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
        }

        try {
            $result = $this->sessionService->processExit($request->user(), $request->validated(), $session);
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        if ($result['payment_required']) {
            return response()->json([
                'status' => 'payment_required',
                'message' => 'Parking payment must be completed and verified before exit is authorized.',
                'exit_authorized' => false,
                'payment_required' => true,
                'fee_due' => $result['fee_due'],
                'calculation' => $result['calculation'],
                'data' => (new ParkingSessionResource($result['session']))->resolve($request),
            ], 402);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['completed']
                ? 'Vehicle exit authorized and parking session completed.'
                : 'Vehicle exit authorized cleanly.',
            'exit_authorized' => true,
            'completed' => $result['completed'],
            'payment_required' => false,
            'idempotent_replay' => $result['idempotent_replay'],
            'calculation' => $result['calculation'],
            'data' => (new ParkingSessionResource($result['session']))->resolve($request),
        ]);
    }

    public function correctPlate(CorrectSessionPlateRequest $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()->find($id);

        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Parking session not found.'], 404);
        }

        $validated = $request->validated();

        try {
            $updated = $this->sessionService->correctPlate(
                $request->user(),
                $session,
                $validated['plate_number'],
                $validated['reason'],
            );
        } catch (DomainConflictException $e) {
            return response()->json([
                'status' => 'error',
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'License plate updated and logged to audit trail.',
            'data' => (new ParkingSessionResource($updated))->resolve($request),
        ]);
    }
}
