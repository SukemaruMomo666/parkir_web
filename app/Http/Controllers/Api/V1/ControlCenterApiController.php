<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Enums\NotificationPriority;
use App\Enums\ParkingSessionStatus;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\GateCommandResource;
use App\Models\AuditLog;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\ExternalIntegration;
use App\Models\GateCommand;
use App\Models\IntegrationLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\ParkingSession;
use App\Models\SystemEvent;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Notification\NotificationEngineService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ControlCenterApiController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger,
        protected NotificationEngineService $notificationEngine,
    ) {}

    /**
     * Resolve authorized vendor scope for current actor (null = platform-wide for Super Admin / Platform roles).
     */
    protected function resolveAuthorizedVendorScope(User $actor, Request $request): ?int
    {
        $isPlatformWide = $actor->isSuperAdmin()
            || $actor->hasPermission('view_platform_dashboard')
            || $actor->hasPermission('manage_platform_iot');

        if ($isPlatformWide) {
            return $request->filled('vendor_id') ? (int) $request->integer('vendor_id') : null;
        }

        $actorVendorId = TenantContext::vendorId() ?? $actor->resolvedVendorId();
        if ($actorVendorId === null) {
            abort(403, 'Akun Anda tidak terikat dengan tenant vendor atau otorisasi platform.');
        }

        if ($request->filled('vendor_id') && (int) $request->integer('vendor_id') !== $actorVendorId) {
            abort(403, 'Akses lintas tenant tidak diizinkan.');
        }

        return $actorVendorId;
    }

    /**
     * GET /api/v1/control-center/overview
     */
    public function overview(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $vendorId = $this->resolveAuthorizedVendorScope($actor, $request);
        $now = now();
        $todayStart = $now->copy()->startOfDay();

        $locationsQuery = Location::withoutVendorScope()->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId));
        $gatesQuery = ParkingGate::withoutVendorScope()->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId));
        $devices = IoTDevice::withoutVendorScope()->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))->get();

        $devicesOnline = 0;
        $devicesOffline = 0;
        $devicesMaintenance = 0;
        foreach ($devices as $dev) {
            if ($dev->operational_status === DeviceOperationalStatus::Maintenance) {
                $devicesMaintenance++;
            }
            if ($dev->computedConnectionStatus($now) === DeviceConnectionStatus::Online) {
                $devicesOnline++;
            } else {
                $devicesOffline++;
            }
        }

        $totalGates = (clone $gatesQuery)->count();
        $gatesActive = (clone $gatesQuery)->where('operational_status', 'operational')->count();
        $gatesFaulty = (clone $gatesQuery)
            ->where(function ($q) {
                $q->whereIn('operational_status', ['fault', 'error', 'maintenance', 'offline'])
                    ->orWhere('connection_status', 'offline');
            })
            ->count();

        $activeParked = ParkingSession::withoutVendorScope()
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->whereIn('status', ParkingSessionStatus::activeValues())
            ->count();

        $txTodayQuery = Transaction::withoutVendorScope()
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->where('created_at', '>=', $todayStart);

        $transactionsToday = (clone $txTodayQuery)->count();
        $revenueToday = (int) (clone $txTodayQuery)
            ->where('status', TransactionStatus::Paid->value)
            ->sum('gross_amount');

        $systemErrors24h = SystemEvent::withoutVendorScope()
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->whereIn('priority', [NotificationPriority::Warning->value, NotificationPriority::Critical->value])
            ->where('occurred_at', '>=', $now->copy()->subHours(24))
            ->count();

        $recentEvents = SystemEvent::withoutVendorScope()
            ->with('location')
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->latest('occurred_at')
            ->limit(10)
            ->get()
            ->map(fn (SystemEvent $e) => [
                'id' => 'evt-' . $e->id,
                'type' => $e->event_type,
                'category' => $e->category?->value ?? (string) $e->category,
                'severity' => $e->priority?->value ?? 'info',
                'source' => $e->source,
                'location_name' => $e->location?->name,
                'summary' => $e->payload_json['message'] ?? $e->last_error ?? $e->event_type,
                'occurred_at' => ($e->occurred_at ?? $e->created_at)?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'kpis' => [
                    'total_locations' => $locationsQuery->count(),
                    'total_gates' => $totalGates,
                    'total_devices' => $devices->count(),
                    'devices_online' => $devicesOnline,
                    'devices_offline' => $devicesOffline,
                    'devices_maintenance' => $devicesMaintenance,
                    'gates_active' => $gatesActive,
                    'gates_faulty' => $gatesFaulty,
                    'active_vehicles_parked' => $activeParked,
                    'transactions_today' => $transactionsToday,
                    'revenue_today' => $revenueToday,
                    'system_errors_24h' => $systemErrors24h,
                ],
                'recent_activities' => $recentEvents,
            ],
            'meta' => [
                'vendor_scope_id' => $vendorId,
                'refresh_mode' => 'polling',
                'polling_interval_seconds' => 15,
                'updated_at' => $now->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/gates
     */
    public function gates(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $vendorId = $this->resolveAuthorizedVendorScope($actor, $request);
        $now = now();

        $gates = ParkingGate::withoutVendorScope()
            ->with(['vendor', 'location', 'parkingArea', 'associatedDevice'])
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($request->filled('location_id'), fn ($q) => $q->where('location_id', (int) $request->integer('location_id')))
            ->orderBy('location_id')
            ->orderBy('id')
            ->get();

        $data = $gates->map(function (ParkingGate $gate) use ($now, $request) {
            $device = $gate->associatedDevice;
            $latestTelemetry = $device
                ? DeviceTelemetry::withoutVendorScope()->where('iot_device_id', $device->id)->latest('recorded_at')->first()
                : null;

            $latestCommand = GateCommand::withoutVendorScope()
                ->where('gate_id', $gate->id)
                ->latest('id')
                ->first();

            $recentSessions = ParkingSession::withoutVendorScope()
                ->where(function ($q) use ($gate) {
                    $q->where('entry_gate_id', $gate->id)->orWhere('exit_gate_id', $gate->id);
                })
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (ParkingSession $s) => [
                    'id' => $s->id,
                    'session_code' => $s->session_code,
                    'plate_number' => $s->plate_number,
                    'vehicle_type' => $s->vehicle_type,
                    'status' => $s->status?->value ?? (string) $s->status,
                    'entered_at' => $s->entered_at?->toIso8601String(),
                    'exited_at' => $s->exited_at?->toIso8601String(),
                ])
                ->values();

            $espStatus = $device ? $device->computedConnectionStatus($now)->value : 'unassigned';
            $servoStatus = $gate->barrier_state
                ?: ($latestTelemetry?->payload_json['servo_status']
                    ?? $latestTelemetry?->payload_json['servo_state']
                    ?? 'unknown');
            $cameraStatus = $latestTelemetry?->payload_json['camera_status']
                ?? ($device && str_contains(strtolower((string) $device->device_type), 'cam') ? $espStatus : 'unknown');
            $sensorStatus = $latestTelemetry?->sensor_state
                ?? $latestTelemetry?->payload_json['sensor_status']
                ?? ($latestTelemetry ? 'reported' : 'unknown');

            return [
                'id' => $gate->id,
                'vendor_id' => $gate->vendor_id,
                'vendor_name' => $gate->vendor?->name,
                'location_id' => $gate->location_id,
                'location_name' => $gate->location?->name,
                'gate_code' => $gate->code,
                'gate_name' => $gate->name,
                'direction' => $gate->direction,
                'operational_status' => $gate->operational_status,
                'connection_status' => $gate->connection_status ?? $espStatus,
                'barrier_state' => $gate->barrier_state ?? 'unknown',
                'components' => [
                    'esp32_status' => $espStatus,
                    'servo_status' => $servoStatus,
                    'camera_status' => $cameraStatus,
                    'sensor_status' => $sensorStatus,
                ],
                'device' => $device ? [
                    'id' => $device->id,
                    'device_code' => $device->device_code,
                    'device_name' => $device->device_name,
                    'firmware_version' => $device->firmware_version,
                    'last_heartbeat_at' => $device->last_heartbeat_at?->toIso8601String(),
                ] : null,
                'latest_command' => $latestCommand ? (new GateCommandResource($latestCommand))->resolve($request) : null,
                'recent_sessions' => $recentSessions,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'meta' => [
                'total' => $data->count(),
                'refresh_mode' => 'polling',
                'updated_at' => $now->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/devices/{id}/commands
     */
    public function deviceCommands(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()->find($id);
        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $device);

        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));
        $commands = GateCommand::withoutVendorScope()
            ->where(function ($q) use ($device) {
                $q->where('iot_device_id', $device->id);
                if ($device->gate_id) {
                    $q->orWhere('gate_id', $device->gate_id);
                }
            })
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => GateCommandResource::collection($commands->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $commands->currentPage(),
                'last_page' => $commands->lastPage(),
                'total' => $commands->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/network
     */
    public function network(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $vendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $started = microtime(true);
        DB::select('SELECT 1');
        $dbLatencyMs = round((microtime(true) - $started) * 1000, 2);

        $now = now();
        $devices = IoTDevice::withoutVendorScope()
            ->with(['location', 'gate'])
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->orderBy('location_id')
            ->get();

        $deviceNodes = $devices->map(function (IoTDevice $d) use ($now) {
            $conn = $d->computedConnectionStatus($now)->value;

            return [
                'id' => $d->id,
                'device_code' => $d->device_code,
                'device_name' => $d->device_name,
                'device_type' => $d->device_type,
                'location_name' => $d->location?->name,
                'gate_name' => $d->gate?->name,
                'local_ip' => $d->local_ip,
                'mac_address' => $d->mac_address,
                'connection_status' => $conn,
                'last_heartbeat_at' => $d->last_heartbeat_at?->toIso8601String(),
                'last_error_message' => $d->last_error_message,
            ];
        })->values();

        $disturbances = SystemEvent::withoutVendorScope()
            ->with('location')
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->whereIn('event_type', ['DEVICE_OFFLINE', 'DEVICE_ONLINE', 'INTEGRATION_FAILED', 'GATE_ERROR'])
            ->latest('occurred_at')
            ->limit(20)
            ->get()
            ->map(fn (SystemEvent $e) => [
                'id' => $e->id,
                'event_type' => $e->event_type,
                'severity' => $e->priority?->value ?? 'info',
                'location_name' => $e->location?->name,
                'device_code' => $e->payload_json['device_code'] ?? null,
                'message' => $e->payload_json['message'] ?? $e->last_error ?? $e->event_type,
                'occurred_at' => ($e->occurred_at ?? $e->created_at)?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'server_status' => 'online',
                'api_status' => 'healthy',
                'db_latency_ms' => $dbLatencyMs,
                'online_devices' => $deviceNodes->where('connection_status', 'online')->count(),
                'offline_devices' => $deviceNodes->where('connection_status', 'offline')->count(),
                'device_nodes' => $deviceNodes,
                'disturbance_history' => $disturbances,
                'router_adapters' => [
                    [
                        'adapter' => 'mikrotik_routeros',
                        'display_name' => 'MikroTik RouterOS / VPN Monitor',
                        'configured' => false,
                        'status' => 'not_configured',
                        'notes' => 'Memerlukan kredensial & endpoint sah dari pemilik infrastruktur jaringan sebelum diaktifkan.',
                    ],
                ],
            ],
            'meta' => [
                'refresh_mode' => 'polling',
                'updated_at' => $now->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/integrations
     */
    public function integrations(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $vendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $rows = ExternalIntegration::withoutVendorScope()
            ->with(['location'])
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->latest('id')
            ->get()
            ->map(function (ExternalIntegration $item) {
                $vendorName = Vendor::whereKey($item->vendor_id)->value('name');
                $latestLog = IntegrationLog::withoutVendorScope()
                    ->where('external_integration_id', $item->id)
                    ->latest('id')
                    ->first();

                return [
                    'id' => $item->id,
                    'vendor_id' => $item->vendor_id,
                    'vendor_name' => $vendorName,
                    'location_id' => $item->location_id,
                    'location_name' => $item->location?->name,
                    'integration_code' => $item->integration_code,
                    'name' => $item->name,
                    'provider_type' => $item->provider_type,
                    'adapter_type' => $item->adapter_type,
                    'endpoint_url' => $item->endpoint_url,
                    'has_credential' => ! empty($item->credential_hash),
                    'config' => $this->notificationEngine->sanitizeMetadata($item->config_json ?? []),
                    'status' => $item->status,
                    'last_synced_at' => $item->last_synced_at?->toIso8601String(),
                    'last_error' => $latestLog?->error_message,
                    'created_at' => $item->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $rows,
            'meta' => [
                'supported_adapters' => ['rest_api', 'webhook', 'readonly_db', 'csv_sync', 'local_gateway_agent'],
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * POST /api/v1/control-center/integrations
     */
    public function storeIntegration(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $scopedVendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $validated = $request->validate([
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'provider_type' => ['required', 'string', 'max:50'],
            'adapter_type' => ['required', 'string', Rule::in(['rest_api', 'webhook', 'readonly_db', 'csv_sync', 'local_gateway_agent'])],
            'endpoint_url' => ['nullable', 'string', 'max:255'],
            'credential' => ['nullable', 'string', 'min:6', 'max:255'],
            'owner_authorized' => ['required', 'accepted'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'testing', 'error'])],
            'config_json' => ['nullable', 'array'],
        ]);

        $targetVendorId = $scopedVendorId ?? ($validated['vendor_id'] ?? Vendor::query()->value('id'));
        if (! $targetVendorId) {
            return response()->json(['status' => 'error', 'message' => 'vendor_id wajib ditentukan.'], 422);
        }

        if ($scopedVendorId !== null && (int) $targetVendorId !== $scopedVendorId) {
            abort(403, 'Tidak dapat membuat integrasi untuk vendor lain.');
        }

        $safeConfig = $this->notificationEngine->sanitizeMetadata($validated['config_json'] ?? []);
        $safeConfig['owner_authorized'] = true;

        $integration = ExternalIntegration::withoutVendorScope()->create([
            'vendor_id' => (int) $targetVendorId,
            'location_id' => $validated['location_id'] ?? null,
            'integration_code' => 'LEG-' . strtoupper(Str::random(8)),
            'name' => trim($validated['name']),
            'provider_type' => trim($validated['provider_type']),
            'adapter_type' => $validated['adapter_type'],
            'endpoint_url' => $validated['endpoint_url'] ?? null,
            'credential_hash' => ! empty($validated['credential']) ? Hash::make($validated['credential']) : null,
            'config_json' => $safeConfig,
            'status' => $validated['status'] ?? 'testing',
        ]);

        IntegrationLog::withoutVendorScope()->create([
            'vendor_id' => $integration->vendor_id,
            'external_integration_id' => $integration->id,
            'direction' => 'outbound',
            'event_type' => 'integration_configured',
            'status' => 'success',
            'request_payload' => ['adapter_type' => $integration->adapter_type, 'owner_authorized' => true],
            'logged_at' => now(),
        ]);

        $this->auditLogger->record(
            action: 'integration.configured',
            auditable: $integration,
            newValues: ['name' => $integration->name, 'adapter_type' => $integration->adapter_type, 'status' => $integration->status],
            actor: $actor,
            vendorId: $integration->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi integrasi sistem lama berhasil disimpan.',
            'data' => [
                'id' => $integration->id,
                'integration_code' => $integration->integration_code,
                'name' => $integration->name,
                'adapter_type' => $integration->adapter_type,
                'status' => $integration->status,
                'has_credential' => ! empty($integration->credential_hash),
            ],
        ], 201);
    }

    /**
     * PATCH /api/v1/control-center/integrations/{id}
     */
    public function updateIntegration(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $scopedVendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $integration = ExternalIntegration::withoutVendorScope()->find($id);
        if (! $integration) {
            return response()->json(['status' => 'error', 'message' => 'Integration not found.'], 404);
        }

        if ($scopedVendorId !== null && (int) $integration->vendor_id !== $scopedVendorId) {
            abort(403, 'Akses lintas vendor ke integrasi ditolak.');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:120'],
            'endpoint_url' => ['sometimes', 'nullable', 'string', 'max:255'],
            'credential' => ['sometimes', 'nullable', 'string', 'min:6', 'max:255'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive', 'testing', 'error'])],
            'config_json' => ['sometimes', 'nullable', 'array'],
        ]);

        $updates = [];
        if (array_key_exists('name', $validated)) {
            $updates['name'] = trim($validated['name']);
        }
        if (array_key_exists('endpoint_url', $validated)) {
            $updates['endpoint_url'] = $validated['endpoint_url'];
        }
        if (array_key_exists('status', $validated)) {
            $updates['status'] = $validated['status'];
        }
        if (! empty($validated['credential'])) {
            $updates['credential_hash'] = Hash::make($validated['credential']);
        }
        if (array_key_exists('config_json', $validated)) {
            $updates['config_json'] = $this->notificationEngine->sanitizeMetadata($validated['config_json'] ?? []);
        }

        $old = ['status' => $integration->status, 'endpoint_url' => $integration->endpoint_url];
        $integration->update($updates);

        $this->auditLogger->record(
            action: 'integration.updated',
            auditable: $integration,
            oldValues: $old,
            newValues: ['status' => $integration->status, 'endpoint_url' => $integration->endpoint_url],
            actor: $actor,
            vendorId: $integration->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Konfigurasi integrasi diperbarui.',
            'data' => [
                'id' => $integration->id,
                'name' => $integration->name,
                'status' => $integration->status,
                'has_credential' => ! empty($integration->credential_hash),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/integrations/{id}/logs
     */
    public function integrationLogs(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $scopedVendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $integration = ExternalIntegration::withoutVendorScope()->find($id);
        if (! $integration) {
            return response()->json(['status' => 'error', 'message' => 'Integration not found.'], 404);
        }

        if ($scopedVendorId !== null && (int) $integration->vendor_id !== $scopedVendorId) {
            abort(403, 'Akses lintas vendor ditolak.');
        }

        $logs = IntegrationLog::withoutVendorScope()
            ->where('external_integration_id', $integration->id)
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (IntegrationLog $log) => [
                'id' => $log->id,
                'direction' => $log->direction,
                'event_type' => $log->event_type,
                'http_status' => $log->http_status,
                'status' => $log->status,
                'error_message' => $log->error_message,
                'duration_ms' => $log->duration_ms,
                'logged_at' => $log->logged_at?->toIso8601String(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $logs,
        ]);
    }

    /**
     * GET /api/v1/control-center/api-monitor
     */
    public function apiMonitor(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $vendorId = $this->resolveAuthorizedVendorScope($actor, $request);

        $deviceLogs = DeviceLog::withoutVendorScope()
            ->with('iotDevice')
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($request->filled('device_type'), fn ($q) => $q->whereHas('iotDevice', fn ($dq) => $dq->where('device_type', strtolower((string) $request->query('device_type')))))
            ->latest('logged_at')
            ->limit(30)
            ->get()
            ->map(fn (DeviceLog $l) => [
                'id' => 'devlog-' . $l->id,
                'endpoint' => '/api/v1/iot/devices/' . $l->event_type,
                'method' => 'POST',
                'status_code' => $l->log_level === 'error' ? 500 : 200,
                'response_time_ms' => null,
                'source' => $l->iotDevice?->device_code ?? 'IoT Device',
                'device_type' => $l->iotDevice?->device_type ?? 'iot',
                'error' => $l->log_level === 'error' || $l->log_level === 'warning' ? $l->message : null,
                'timestamp' => ($l->logged_at ?? $l->created_at)?->toIso8601String(),
            ]);

        $intLogs = IntegrationLog::withoutVendorScope()
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->latest('logged_at')
            ->limit(20)
            ->get()
            ->map(fn (IntegrationLog $l) => [
                'id' => 'intlog-' . $l->id,
                'endpoint' => '/integrations/' . $l->event_type,
                'method' => $l->direction === 'inbound' ? 'POST' : 'GET',
                'status_code' => $l->http_status ?? ($l->status === 'success' ? 200 : 502),
                'response_time_ms' => $l->duration_ms,
                'source' => 'Legacy Integration #' . $l->external_integration_id,
                'device_type' => 'integration',
                'error' => $l->error_message,
                'timestamp' => ($l->logged_at ?? $l->created_at)?->toIso8601String(),
            ]);

        $combined = $deviceLogs->concat($intLogs)
            ->sortByDesc('timestamp')
            ->values();

        if ($request->filled('q')) {
            $q = strtolower(trim((string) $request->query('q')));
            $combined = $combined->filter(fn ($r) => str_contains(strtolower($r['endpoint']), $q) || str_contains(strtolower($r['source']), $q))->values();
        }
        if ($request->filled('method') && $request->query('method') !== 'ALL') {
            $m = strtoupper((string) $request->query('method'));
            $combined = $combined->filter(fn ($r) => $r['method'] === $m)->values();
        }
        if ($request->filled('status_code')) {
            $code = (int) $request->integer('status_code');
            $combined = $combined->filter(fn ($r) => (int) $r['status_code'] === $code)->values();
        }

        return response()->json([
            'status' => 'success',
            'data' => $combined->take(50)->values(),
            'meta' => [
                'total' => $combined->count(),
                'source_tables' => ['device_logs', 'integration_logs'],
                'updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/control-center/remote-support/devices/{id}
     */
    public function remoteSupportDevice(Request $request, int $id): JsonResponse
    {
        $device = IoTDevice::withoutVendorScope()
            ->with(['vendor', 'location', 'gate', 'type'])
            ->find($id);

        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($request->user())->authorize('view', $device);

        $errors = DeviceLog::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->whereIn('log_level', ['error', 'critical', 'warning'])
            ->latest('logged_at')
            ->limit(20)
            ->get()
            ->map(fn (DeviceLog $l) => [
                'id' => $l->id,
                'log_level' => $l->log_level,
                'event_type' => $l->event_type,
                'message' => $l->message,
                'logged_at' => ($l->logged_at ?? $l->created_at)?->toIso8601String(),
            ])->values();

        $notes = DeviceLog::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->where('event_type', 'technician_note')
            ->latest('logged_at')
            ->limit(20)
            ->get()
            ->map(fn (DeviceLog $l) => [
                'id' => $l->id,
                'note' => $l->message,
                'resolution_status' => $l->context_json['resolution_status'] ?? 'investigating',
                'author_name' => $l->context_json['author_name'] ?? 'Technician',
                'logged_at' => ($l->logged_at ?? $l->created_at)?->toIso8601String(),
            ])->values();

        $commands = GateCommand::withoutVendorScope()
            ->where('iot_device_id', $device->id)
            ->latest('id')
            ->limit(15)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'device' => [
                    'id' => $device->id,
                    'device_code' => $device->device_code,
                    'device_name' => $device->device_name,
                    'device_type' => $device->device_type,
                    'connection_status' => $device->computedConnectionStatus()->value,
                    'operational_status' => $device->operational_status?->value,
                    'firmware_version' => $device->firmware_version,
                    'local_ip' => $device->local_ip,
                    'last_heartbeat_at' => $device->last_heartbeat_at?->toIso8601String(),
                    'location_name' => $device->location?->name,
                    'gate_name' => $device->gate?->name,
                ],
                'error_history' => $errors,
                'command_history' => GateCommandResource::collection($commands)->resolve($request),
                'technician_notes' => $notes,
                'security_policy' => [
                    'remote_shell_enabled' => false,
                    'remote_desktop_enabled' => false,
                    'requires_backend_command_approval' => true,
                ],
            ],
        ]);
    }

    /**
     * POST /api/v1/control-center/remote-support/devices/{id}/notes
     */
    public function storeTechnicianNote(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $device = IoTDevice::withoutVendorScope()->find($id);
        if (! $device) {
            return response()->json(['status' => 'error', 'message' => 'IoT device not found.'], 404);
        }

        Gate::forUser($actor)->authorize('view', $device);

        $validated = $request->validate([
            'note' => ['required', 'string', 'min:4', 'max:1000'],
            'resolution_status' => ['required', 'string', Rule::in(['open', 'investigating', 'resolved'])],
        ]);

        $log = DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $device->vendor_id,
            'location_id' => $device->location_id,
            'iot_device_id' => $device->id,
            'gate_id' => $device->gate_id,
            'log_level' => 'info',
            'event_type' => 'technician_note',
            'message' => trim($validated['note']),
            'context_json' => [
                'author_user_id' => $actor->id,
                'author_name' => $actor->name,
                'resolution_status' => $validated['resolution_status'],
            ],
            'logged_at' => now(),
        ]);

        $this->auditLogger->record(
            action: 'iot_device.technician_note_added',
            auditable: $device,
            newValues: [
                'device_log_id' => $log->id,
                'resolution_status' => $validated['resolution_status'],
                'note' => trim($validated['note']),
            ],
            actor: $actor,
            vendorId: $device->vendor_id
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan penanganan teknisi berhasil disimpan.',
            'data' => [
                'id' => $log->id,
                'note' => $log->message,
                'resolution_status' => $validated['resolution_status'],
                'author_name' => $actor->name,
                'logged_at' => $log->logged_at?->toIso8601String(),
            ],
        ], 201);
    }
}
