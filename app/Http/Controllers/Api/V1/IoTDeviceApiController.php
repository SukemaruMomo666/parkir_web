<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IoT\RegisterIoTDeviceRequest;
use App\Http\Requests\Api\IoT\UpdateIoTDeviceRequest;
use App\Http\Resources\DeviceLogResource;
use App\Http\Resources\DeviceTelemetryResource;
use App\Http\Resources\IoTDeviceResource;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\IoTDevice;
use App\Models\User;
use App\Services\Auth\DeviceAuthService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IoTDeviceApiController extends Controller
{
    public function __construct(
        protected IoTDeviceManagementService $deviceManagementService,
        protected DeviceAuthService $deviceAuthService,
    ) {}

    public function register(RegisterIoTDeviceRequest $request): JsonResponse
    {
        $result = $this->deviceManagementService->registerDevice($request->user(), $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'IoT device registered and initial credentials issued. Save the secret now; it will not be shown again.',
            'data' => [
                'device' => (new IoTDeviceResource($result['device']))->resolve($request),
                'credentials' => $result['credential'],
            ],
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', IoTDevice::class);

        $isPlatformWide = $user->isSuperAdmin() || $user->hasPermission('manage_platform_iot');
        $scopedVendorId = null;

        if (! $isPlatformWide) {
            $scopedVendorId = TenantContext::vendorId() ?? $user->resolvedVendorId();
        } elseif ($request->filled('vendor_id')) {
            $scopedVendorId = (int) $request->integer('vendor_id');
        }

        $this->deviceManagementService->syncStaleDevices($scopedVendorId);

        $query = IoTDevice::withoutVendorScope()
            ->with(['vendor', 'location', 'gate', 'type'])
            ->latest('id');

        if (! $isPlatformWide) {
            $vendorIds = $user->vendors()->pluck('vendors.id')->all();
            if ($scopedVendorId !== null) {
                $query->where('vendor_id', $scopedVendorId);
            } elseif ($vendorIds !== []) {
                $query->whereIn('vendor_id', $vendorIds);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($scopedVendorId !== null) {
            $query->where('vendor_id', $scopedVendorId);
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', (int) $request->integer('location_id'));
        }

        if ($request->filled('gate_id')) {
            $query->where('gate_id', (int) $request->integer('gate_id'));
        }

        if ($request->filled('device_type')) {
            $query->where('device_type', strtolower((string) $request->input('device_type')));
        }

        if ($request->filled('operational_status')) {
            $query->where('operational_status', strtolower((string) $request->input('operational_status')));
        }

        if ($request->filled('connection_status')) {
            $query->where('connection_status', strtolower((string) $request->input('connection_status')));
        }

        if ($request->filled('q')) {
            $search = '%' . trim((string) $request->input('q')) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('device_code', 'like', $search)
                    ->orWhere('device_name', 'like', $search)
                    ->orWhere('serial_number', 'like', $search)
                    ->orWhere('local_ip', 'like', $search);
            });
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $devices = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => IoTDeviceResource::collection($devices)->resolve($request),
            'meta' => [
                'current_page' => $devices->currentPage(),
                'last_page' => $devices->lastPage(),
                'per_page' => $devices->perPage(),
                'total' => $devices->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()
            ->with(['vendor', 'location', 'gate', 'type'])
            ->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $device);

        $latestTelemetry = DeviceTelemetry::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->latest('recorded_at')
            ->limit(10)
            ->get();

        $recentLogs = DeviceLog::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->latest('logged_at')
            ->limit(15)
            ->get();

        $credentials = DeviceCredential::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->latest('id')
            ->get()
            ->map(fn (DeviceCredential $cred) => [
                'id' => $cred->id,
                'identifier' => $cred->identifier,
                'auth_type' => $cred->auth_type,
                'secret_prefix' => $cred->secret_prefix,
                'is_active' => (bool) $cred->is_active,
                'last_used_at' => $cred->last_used_at?->toIso8601String(),
                'expires_at' => $cred->expires_at?->toIso8601String(),
                'revoked_at' => $cred->revoked_at?->toIso8601String(),
            ])->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'device' => (new IoTDeviceResource($device))->resolve($request),
                'credentials' => $credentials,
                'latest_telemetry' => DeviceTelemetryResource::collection($latestTelemetry)->resolve($request),
                'recent_logs' => DeviceLogResource::collection($recentLogs)->resolve($request),
            ],
        ]);
    }

    public function update(UpdateIoTDeviceRequest $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('update', $device);

        $updated = $this->deviceManagementService->updateDevice($request->user(), $device, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'IoT device updated.',
            'data' => (new IoTDeviceResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('delete', $device);

        $this->deviceManagementService->deleteDevice($request->user(), $device);

        return response()->json([
            'status' => 'success',
            'message' => 'IoT device archived and credentials revoked.',
        ]);
    }

    public function rotateCredential(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('manageCredentials', $device);

        $issued = $this->deviceAuthService->rotateCredential($device, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Device credentials rotated. Previous credentials have been revoked; save the new secret now.',
            'data' => [
                'device_id' => $device->id,
                'device_code' => $device->device_code,
                'credentials' => [
                    'id' => $issued['credential']->id,
                    'identifier' => $issued['credential']->identifier,
                    'secret_plaintext' => $issued['plaintext'],
                    'secret_prefix' => $issued['credential']->secret_prefix,
                    'scopes' => $issued['credential']->scopes_json ?? [],
                ],
            ],
        ]);
    }

    public function revokeCredential(Request $request, int $id, int $credentialId): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('manageCredentials', $device);

        $credential = DeviceCredential::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->find($credentialId);

        if (! $credential) {
            return response()->json(['status' => 'error', 'message' => 'Device credential not found.'], 404);
        }

        $this->deviceAuthService->revokeCredential($credential, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Device credential revoked.',
        ]);
    }
}
