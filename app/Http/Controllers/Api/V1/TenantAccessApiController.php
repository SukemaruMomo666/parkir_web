<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GateCommandStatus;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\DeviceCredential;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\Transaction;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\DeviceAuthService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TenantAccessApiController extends Controller
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected AuditLogger $auditLogger,
        protected DeviceAuthService $deviceAuthService
    ) {}

    public function vendorLocations(Request $request): JsonResponse
    {
        $locations = Location::query()->orderBy('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $locations,
        ]);
    }

    public function storeVendorLocation(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('create', Location::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:locations,code'],
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:160', 'unique:locations,slug'],
            'address' => ['required', 'string'],
            'city' => ['required', 'string', 'max:80'],
        ]);

        // Never trust vendor_id from frontend request; always bind from TenantContext
        $location = Location::create([
            'vendor_id' => $this->tenantContext->getVendorId(),
            'code' => $validated['code'],
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'address' => $validated['address'],
            'city' => $validated['city'],
            'status' => 'operational',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $location,
        ], 201);
    }

    public function vendorTransactions(Request $request): JsonResponse
    {
        $transactions = Transaction::query()->orderByDesc('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $transactions,
        ]);
    }

    public function reconcileTransaction(Request $request, int $id): JsonResponse
    {
        $transaction = Transaction::query()->find($id);
        if (! $transaction) {
            return response()->json(['status' => 'error', 'message' => 'Transaction not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('reconcile', $transaction);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:paid,refunded,disputed'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $transaction->status instanceof TransactionStatus
            ? $transaction->status->value
            : (string) $transaction->status;

        $transaction->update([
            'status' => $validated['status'],
            'reconciled_at' => now(),
            'reconciled_by' => $request->user()->id,
            'reconciliation_notes' => $validated['notes'] ?? null,
        ]);

        $this->auditLogger->record(
            action: 'transaction.status_changed',
            auditable: $transaction,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $validated['status'], 'notes' => $validated['notes'] ?? null],
            actor: $request->user(),
            vendorId: $transaction->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'data' => $transaction->fresh(),
        ]);
    }

    public function openGate(Request $request, int $id): JsonResponse
    {
        $gate = ParkingGate::query()->find($id);
        if (! $gate) {
            return response()->json(['status' => 'error', 'message' => 'Gate not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('control', $gate);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $command = GateCommand::create([
            'command_uuid' => (string) Str::uuid(),
            'vendor_id' => $gate->vendor_id,
            'location_id' => $gate->location_id,
            'gate_id' => $gate->id,
            'issued_by_user_id' => $request->user()->id,
            'command_type' => 'open',
            'source' => $request->header('X-Client-Platform', 'api'),
            'reason' => $validated['reason'],
            'status' => GateCommandStatus::Queued,
            'issued_at' => now(),
            'expires_at' => now()->addSeconds(30),
        ]);

        $this->auditLogger->record(
            action: 'gate.command.open',
            auditable: $gate,
            newValues: [
                'command_uuid' => $command->command_uuid,
                'gate_code' => $gate->code,
                'reason' => $validated['reason'],
            ],
            actor: $request->user(),
            vendorId: $gate->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Gate open command queued.',
            'data' => $command,
        ]);
    }

    public function vendorIotDevices(Request $request): JsonResponse
    {
        $devices = IoTDevice::query()->orderBy('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $devices,
        ]);
    }

    public function showVendorIotDevice(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::query()->find($id);
        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'Device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $device);

        return response()->json([
            'status' => 'success',
            'data' => $device,
        ]);
    }

    public function rotateDeviceCredential(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::query()->find($id);
        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'Device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('manageCredentials', $device);

        $issued = $this->deviceAuthService->rotateCredential($device, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Device credential rotated.',
            'data' => [
                'credential_id' => $issued['credential']->id,
                'identifier' => $issued['credential']->identifier,
                'secret_plaintext' => $issued['plaintext'],
            ],
        ]);
    }

    public function revokeDeviceCredential(Request $request, int $id, int $credentialId): JsonResponse
    {
        $device = IoTDevice::query()->find($id);
        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'Device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('manageCredentials', $device);

        $credential = DeviceCredential::query()
            ->where('iot_device_id', $device->id)
            ->find($credentialId);

        if (! $credential) {
            return response()->json(['status' => 'error', 'message' => 'Credential not found.'], 404);
        }

        $this->deviceAuthService->revokeCredential($credential, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Device credential revoked.',
        ]);
    }

    public function adminVendors(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAny', Vendor::class);

        return response()->json([
            'status' => 'success',
            'data' => Vendor::orderBy('id')->get(),
        ]);
    }

    public function driverSessions(Request $request): JsonResponse
    {
        $sessions = ParkingSession::ownedByDriver($request->user())
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $sessions,
        ]);
    }

    public function showDriverSession(Request $request, int $id): JsonResponse
    {
        $session = ParkingSession::withoutVendorScope()->find($id);
        if (! $session) {
            return response()->json(['status' => 'error', 'message' => 'Session not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $session);

        return response()->json([
            'status' => 'success',
            'data' => $session,
        ]);
    }
}
