<?php

namespace Tests\Feature;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Enums\GateCommandStatus;
use App\Enums\ParkingSessionStatus;
use App\Models\AuditLog;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\GateCommand;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\DeviceAuthService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\Parking\ParkingSessionService;
use App\Support\Auth\RoleRegistry;
use Carbon\Carbon;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase6IoTDeviceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingArea $areaA;

    protected ParkingSlot $slotA1;

    protected ParkingGate $gateA;

    protected ParkingGate $gateB;

    protected ParkingRate $rateA;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected string $adminToken;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha-p6',
            'name' => 'PT Alpha Smart Parking',
            'slug' => 'pt-alpha-p6',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta-p6',
            'name' => 'PT Beta Metro Parkir',
            'slug' => 'pt-beta-p6',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-P6-A',
            'name' => 'Alpha Hub Jakarta',
            'slug' => 'alpha-hub-jkt',
            'address' => 'Jl. Sudirman No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-P6-B',
            'name' => 'Beta Plaza Bandung',
            'slug' => 'beta-plaza-bdg',
            'address' => 'Jl. Asia Afrika No. 2',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-P6-A1',
            'name' => 'Basement Car Alpha',
            'vehicle_category' => 'car',
            'floor_label' => 'B1',
            'zone_type' => 'regular',
            'capacity' => 20,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'A1-01',
            'slot_number' => '01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_active' => true,
            'is_reservable' => true,
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'GATE-P6-A1',
            'name' => 'Alpha Entry Gate 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->gateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'GATE-P6-B1',
            'name' => 'Beta Entry Gate 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'Tarif Mobil Alpha',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 4000,
            'daily_max_fee' => 50000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 0,
            'is_active' => true,
        ]);

        $rbac = app(RbacService::class);
        $tokens = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Super Admin P6',
            'email' => 'admin.p6@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokens->issueToken($this->superAdmin, 'Admin P6')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Alpha P6',
            'email' => 'owner.a.p6@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'Owner A P6', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Owner Beta P6',
            'email' => 'owner.b.p6@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'Owner B P6', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];
    }

    /** @return array{device: IoTDevice, identifier: string, secret: string} */
    protected function provisionDeviceForA(array $overrides = []): array
    {
        $result = app(IoTDeviceManagementService::class)->registerDevice($this->vendorOwnerA, array_merge([
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'device_code' => 'ESP32-CTRL-' . strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'device_name' => 'ESP32 Main Controller A1',
            'device_type' => 'esp32_controller',
            'firmware_version' => 'v1.4.0',
            'local_ip' => '192.168.10.50',
        ], $overrides));

        return [
            'device' => $result['device'],
            'identifier' => $result['credential']['identifier'],
            'secret' => $result['credential']['secret_plaintext'],
        ];
    }

    public function test_01_device_registration_returns_one_time_secret_and_never_reexposes_plaintext(): void
    {
        $res = $this->withToken($this->ownerAToken)
            ->postJson('/api/v1/iot/devices/register', [
                'location_id' => $this->locA->id,
                'gate_id' => $this->gateA->id,
                'device_code' => 'ESP32-CAM-A1',
                'device_name' => 'Kamera Pintu Masuk A1',
                'description' => 'OV5640 plate & ticket camera',
                'device_type' => 'esp32_camera',
                'firmware_version' => 'v2.1.0',
                'local_ip' => '192.168.10.21',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.device.device_code', 'ESP32-CAM-A1')
            ->assertJsonPath('data.device.vendor_id', $this->vendorA->id)
            ->assertJsonPath('data.device.gate_id', $this->gateA->id)
            ->assertJsonStructure([
                'data' => [
                    'device' => ['id', 'device_code', 'connection_status', 'operational_status'],
                    'credentials' => ['id', 'identifier', 'secret_plaintext', 'secret_prefix', 'scopes'],
                ],
            ]);

        $plaintext = $res->json('data.credentials.secret_plaintext');
        $identifier = $res->json('data.credentials.identifier');
        $deviceId = $res->json('data.device.id');

        $this->assertNotEmpty($plaintext);
        $this->assertStringStartsWith('npd_', $plaintext);

        $cred = DeviceCredential::withoutVendorScope()->where('identifier', $identifier)->firstOrFail();
        $this->assertNotSame($plaintext, $cred->secret_hash);
        $this->assertSame(hash('sha256', $plaintext), $cred->secret_hash);

        $detail = $this->withToken($this->ownerAToken)->getJson("/api/v1/iot/devices/{$deviceId}");
        $detail->assertOk();
        $this->assertStringNotContainsString($plaintext, $detail->getContent());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'iot_device.registered',
            'auditable_id' => $deviceId,
        ]);
    }

    public function test_02_device_authentication_succeeds_and_invalid_credentials_are_logged_without_secret_leak(): void
    {
        $prov = $this->provisionDeviceForA();

        $ok = $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->getJson('/api/v1/iot/devices/config');

        $ok->assertOk()
            ->assertJsonPath('data.device_code', $prov['device']->device_code)
            ->assertJsonPath('data.location.id', $this->locA->id)
            ->assertJsonPath('data.gate.id', $this->gateA->id);

        $badSecret = 'wrong-secret-must-not-leak-999';
        $fail = $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $badSecret,
        ])->getJson('/api/v1/iot/devices/config');

        $fail->assertStatus(401);

        $authFailLog = DeviceLog::withoutVendorScope()
            ->where('iot_device_id', $prov['device']->id)
            ->where('event_type', 'auth_failed')
            ->latest('id')
            ->first();

        $this->assertNotNull($authFailLog);
        $this->assertSame('warning', $authFailLog->log_level);
        $this->assertStringNotContainsString($badSecret, (string) json_encode($authFailLog->toArray()));

        $auditFail = AuditLog::where('action', 'device.auth_failed')->latest('id')->first();
        $this->assertNotNull($auditFail);
        $this->assertStringNotContainsString($badSecret, (string) json_encode($auditFail->toArray()));

        $querySecret = $this->getJson('/api/v1/iot/devices/config?secret=' . $prov['secret']);
        $querySecret->assertStatus(400);
    }

    public function test_03_credential_rotation_and_revocation_invalidate_old_secret(): void
    {
        $prov = $this->provisionDeviceForA();
        $deviceId = $prov['device']->id;

        $rotate = $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/iot/devices/{$deviceId}/credentials/rotate");

        $rotate->assertOk();
        $newIdentifier = $rotate->json('data.credentials.identifier');
        $newSecret = $rotate->json('data.credentials.secret_plaintext');
        $newCredId = $rotate->json('data.credentials.id');

        $this->assertNotSame($prov['secret'], $newSecret);

        $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->getJson('/api/v1/iot/devices/config')->assertStatus(401);

        $this->withHeaders([
            'X-Device-Id' => $newIdentifier,
            'X-Device-Secret' => $newSecret,
        ])->getJson('/api/v1/iot/devices/config')->assertOk();

        $this->withToken($this->ownerAToken)
            ->deleteJson("/api/v1/iot/devices/{$deviceId}/credentials/{$newCredId}")
            ->assertOk();

        $this->withHeaders([
            'X-Device-Id' => $newIdentifier,
            'X-Device-Secret' => $newSecret,
        ])->getJson('/api/v1/iot/devices/config')->assertStatus(401);
    }

    public function test_04_heartbeat_updates_timestamps_and_server_computes_offline_after_timeout(): void
    {
        $prov = $this->provisionDeviceForA();

        $hb = $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'firmware_version' => 'v1.5.2',
            'uptime_seconds' => 3600,
            'local_ip' => '192.168.10.88',
            'cpu_temp' => 44.5,
            'rssi' => -56,
            'voltage' => 5.02,
            'sensor_state' => 'clear',
        ]);

        $hb->assertOk()
            ->assertJsonPath('data.connection_status', 'online')
            ->assertJsonPath('data.device.firmware_version', 'v1.5.2')
            ->assertJsonPath('data.device.uptime_seconds', 3600)
            ->assertJsonPath('data.device.local_ip', '192.168.10.88')
            ->assertJsonPath('data.telemetry.rssi', -56);

        $timeout = (int) config('iot.heartbeat_timeout_seconds', 120);
        Carbon::setTestNow(now()->addSeconds($timeout + 30));

        try {
            $freshDevice = $prov['device']->fresh();
            $this->assertSame(DeviceConnectionStatus::Offline, $freshDevice->computedConnectionStatus());
            $this->assertFalse($freshDevice->isOnline());

            $synced = app(IoTDeviceManagementService::class)->syncStaleDevices($this->vendorA->id);
            $this->assertSame(1, $synced);
            $this->assertSame(DeviceConnectionStatus::Offline, $freshDevice->fresh()->connection_status);

            $apiCheck = $this->withToken($this->ownerAToken)->getJson("/api/v1/iot/devices/{$freshDevice->id}");
            $apiCheck->assertOk()->assertJsonPath('data.device.connection_status', 'offline');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_05_telemetry_ingestion_handles_flexible_sensors_idempotency_and_gate_isolation(): void
    {
        $provA = $this->provisionDeviceForA();

        $magRes = $this->withHeaders([
            'X-Device-Id' => $provA['identifier'],
            'X-Device-Secret' => $provA['secret'],
        ])->postJson('/api/v1/iot/devices/telemetry', [
            'idempotency_key' => 'tel-mag-001',
            'metric_type' => 'magnetic_sensor',
            'metric_value' => 'vehicle_detected',
            'sensor_state' => 'triggered',
            'cpu_temp' => 42.1,
            'voltage' => 4.98,
            'rssi' => -61,
            'payload' => ['coil_mv' => 312, 'qr_scanner_status' => 'ready'],
        ]);

        $magRes->assertStatus(201)
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('data.metric_type', 'magnetic_sensor')
            ->assertJsonPath('data.metric_value', 'vehicle_detected')
            ->assertJsonPath('data.sensor_state', 'triggered');

        $replay = $this->withHeaders([
            'X-Device-Id' => $provA['identifier'],
            'X-Device-Secret' => $provA['secret'],
        ])->postJson('/api/v1/iot/devices/telemetry', [
            'idempotency_key' => 'tel-mag-001',
            'metric_type' => 'magnetic_sensor',
            'metric_value' => 'vehicle_detected',
        ]);

        $replay->assertOk()
            ->assertJsonPath('idempotent_replay', true)
            ->assertJsonPath('data.id', $magRes->json('data.id'));

        $provA2 = $this->provisionDeviceForA(['device_code' => 'ESP32-SENS-A2']);
        $this->withHeaders([
            'X-Device-Id' => $provA2['identifier'],
            'X-Device-Secret' => $provA2['secret'],
        ])->postJson('/api/v1/iot/devices/telemetry', [
            'idempotency_key' => 'tel-mag-001',
            'metric_type' => 'servo_status',
            'metric_value' => 'closed',
        ])->assertStatus(409);

        $this->withHeaders([
            'X-Device-Id' => $provA['identifier'],
            'X-Device-Secret' => $provA['secret'],
        ])->postJson('/api/v1/iot/devices/telemetry', [
            'gate_id' => $this->gateB->id,
            'metric_type' => 'servo_status',
            'metric_value' => 'open',
        ])->assertStatus(403);
    }

    public function test_06_device_logs_redacts_secrets_updates_last_error_and_respects_idempotency(): void
    {
        $prov = $this->provisionDeviceForA();

        $res = $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->postJson('/api/v1/iot/devices/logs', [
            'idempotency_key' => 'log-err-01',
            'log_level' => 'error',
            'event_type' => 'camera_init_failed',
            'message' => 'OV5640 SCCB probe failed',
            'context' => [
                'i2c_addr' => '0x3C',
                'wifi_password' => 'super-secret-wifi-pass',
                'api_token' => 'secret-token-value',
            ],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.log_level', 'error')
            ->assertJsonPath('data.context.wifi_password', '[REDACTED]')
            ->assertJsonPath('data.context.api_token', '[REDACTED]')
            ->assertJsonPath('data.context.i2c_addr', '0x3C');

        $this->assertSame('OV5640 SCCB probe failed', $prov['device']->fresh()->last_error_message);

        $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->postJson('/api/v1/iot/devices/logs', [
            'idempotency_key' => 'log-err-01',
            'log_level' => 'error',
            'event_type' => 'camera_init_failed',
            'message' => 'OV5640 SCCB probe failed',
        ])->assertOk()->assertJsonPath('idempotent_replay', true);
    }

    public function test_07_device_polls_commands_and_acknowledges_cleanly_with_isolation(): void
    {
        $provA1 = $this->provisionDeviceForA();
        $provA2 = $this->provisionDeviceForA(['device_code' => 'ESP32-CTRL-A2', 'gate_id' => null]);

        $cmd = GateCommand::withoutVendorScope()->create([
            'command_uuid' => (string) Str::uuid(),
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'iot_device_id' => $provA1['device']->id,
            'issued_by_user_id' => $this->vendorOwnerA->id,
            'command_type' => 'sync_config',
            'source' => 'vendor_portal',
            'reason' => 'Sync display welcome message',
            'payload_json' => ['display_text' => 'SELAMAT DATANG'],
            'status' => GateCommandStatus::Queued,
            'issued_at' => now(),
            'expires_at' => now()->addMinutes(5),
        ]);

        $poll = $this->withHeaders([
            'X-Device-Id' => $provA1['identifier'],
            'X-Device-Secret' => $provA1['secret'],
        ])->getJson('/api/v1/iot/devices/commands');

        $poll->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cmd->id)
            ->assertJsonPath('data.0.status', 'sent');

        $this->withHeaders([
            'X-Device-Id' => $provA2['identifier'],
            'X-Device-Secret' => $provA2['secret'],
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/acknowledge", [
            'status' => 'acknowledged',
        ])->assertStatus(403);

        $ack = $this->withHeaders([
            'X-Device-Id' => $provA1['identifier'],
            'X-Device-Secret' => $provA1['secret'],
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/acknowledge", [
            'status' => 'acknowledged',
            'message' => 'LCD updated cleanly',
            'ack_payload' => ['applied' => true],
        ]);

        $ack->assertOk()->assertJsonPath('data.status', 'acknowledged');
        $this->assertSame(GateCommandStatus::Acknowledged, $cmd->fresh()->status);

        $expired = GateCommand::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'iot_device_id' => $provA1['device']->id,
            'command_type' => 'ping',
            'source' => 'system',
            'status' => GateCommandStatus::Queued,
            'issued_at' => now()->subMinutes(10),
            'expires_at' => now()->subMinute(),
        ]);

        $this->withHeaders([
            'X-Device-Id' => $provA1['identifier'],
            'X-Device-Secret' => $provA1['secret'],
        ])->postJson("/api/v1/iot/devices/commands/{$expired->id}/acknowledge", [
            'status' => 'acknowledged',
        ])->assertStatus(409);
    }

    public function test_08_qr_scanner_validates_ticket_at_own_location_and_blocks_cross_location(): void
    {
        $scanner = $this->provisionDeviceForA([
            'device_code' => 'QR-SCAN-A1',
            'device_name' => 'QR Scanner Entry A1',
            'device_type' => 'qr_scanner',
        ]);

        $entry = app(ParkingSessionService::class)->recordEntry($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'entry_gate_id' => $this->gateA->id,
            'plate_number' => 'B 6123 QR',
            'vehicle_type' => 'car',
            'entry_source' => 'qr_scanner',
        ]);

        $qrToken = $entry['ticket']->qr_token;

        $validScan = $this->withHeaders([
            'X-Device-Id' => $scanner['identifier'],
            'X-Device-Secret' => $scanner['secret'],
        ])->postJson('/api/v1/iot/devices/qr-scan', [
            'qr_token' => $qrToken,
        ]);

        $validScan->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.plate_number', 'B 6123 QR')
            ->assertJsonPath('data.ticket_number', $entry['ticket']->ticket_number);

        $this->withHeaders([
            'X-Device-Id' => $scanner['identifier'],
            'X-Device-Secret' => $scanner['secret'],
        ])->postJson('/api/v1/iot/devices/qr-scan', [
            'qr_token' => 'INVALID-QR-TOKEN-999',
        ])->assertStatus(422)->assertJsonPath('valid', false);

        $credB = app(DeviceAuthService::class)->registerCredential(IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'gate_id' => $this->gateB->id,
            'device_code' => 'QR-SCAN-B1',
            'device_name' => 'QR Scanner Beta 1',
            'device_type' => 'qr_scanner',
            'serial_number' => 'SN-QR-B1',
            'operational_status' => DeviceOperationalStatus::Active,
            'connection_status' => DeviceConnectionStatus::Offline,
        ]));

        $this->withHeaders([
            'X-Device-Id' => $credB['credential']->identifier,
            'X-Device-Secret' => $credB['plaintext'],
        ])->postJson('/api/v1/iot/devices/qr-scan', [
            'qr_token' => $qrToken,
        ])->assertStatus(403);
    }

    public function test_09_disabled_inactive_devices_blocked_while_maintenance_can_report_diagnostics(): void
    {
        $prov = $this->provisionDeviceForA();

        foreach ([DeviceOperationalStatus::Disabled, DeviceOperationalStatus::Inactive] as $blockedStatus) {
            app(IoTDeviceManagementService::class)->updateOperationalStatus($this->vendorOwnerA, $prov['device'], $blockedStatus);

            $this->withHeaders([
                'X-Device-Id' => $prov['identifier'],
                'X-Device-Secret' => $prov['secret'],
            ])->postJson('/api/v1/iot/devices/heartbeat', [
                'uptime_seconds' => 120,
            ])->assertStatus(401);
        }

        app(IoTDeviceManagementService::class)->updateOperationalStatus($this->vendorOwnerA, $prov['device'], DeviceOperationalStatus::Maintenance);

        $this->withHeaders([
            'X-Device-Id' => $prov['identifier'],
            'X-Device-Secret' => $prov['secret'],
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'uptime_seconds' => 240,
            'device_condition' => 'maintenance_calibration',
        ])->assertOk();
    }

    public function test_10_cross_vendor_isolation_and_super_admin_global_access(): void
    {
        $provA = $this->provisionDeviceForA();
        $deviceId = $provA['device']->id;

        $this->withToken($this->ownerAToken)
            ->postJson('/api/v1/iot/devices/register', [
                'location_id' => $this->locB->id,
                'device_code' => 'HIJACK-B1',
                'device_name' => 'Hijack Attempt',
                'device_type' => 'esp32_controller',
            ])->assertStatus(403);

        $this->withToken($this->ownerBToken)->getJson("/api/v1/iot/devices/{$deviceId}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->putJson("/api/v1/iot/devices/{$deviceId}", ['device_name' => 'Tampered'])->assertStatus(403);
        $this->withToken($this->ownerBToken)->deleteJson("/api/v1/iot/devices/{$deviceId}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson("/api/v1/iot/devices/{$deviceId}/credentials/rotate")->assertStatus(403);

        $this->withToken($this->adminToken)->getJson('/api/v1/iot/devices')
            ->assertOk()
            ->assertJsonFragment(['device_code' => $provA['device']->device_code]);

        $this->withToken($this->adminToken)->getJson("/api/v1/iot/devices/{$deviceId}")
            ->assertOk()
            ->assertJsonPath('data.device.device_code', $provA['device']->device_code);
    }

    public function test_11_web_portals_render_real_database_iot_anpr_and_gate_data(): void
    {
        $ctrl = $this->provisionDeviceForA([
            'device_code' => 'ESP32-UI-CTRL-01',
            'device_name' => 'Controller Alpha Portal',
            'device_type' => 'esp32_controller',
        ]);
        $cam = $this->provisionDeviceForA([
            'device_code' => 'ANPR-UI-CAM-01',
            'device_name' => 'Kamera ANPR Alpha Portal',
            'device_type' => 'anpr_camera',
        ]);

        // Send a live heartbeat & log for controller
        $this->withHeaders([
            'X-Device-Id' => $ctrl['identifier'],
            'X-Device-Secret' => $ctrl['secret'],
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'uptime_seconds' => 900,
            'cpu_temp' => 45.2,
            'rssi' => -52,
        ])->assertOk();

        GateEvent::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'iot_device_id' => $cam['device']->id,
            'event_type' => 'anpr_capture',
            'plate_number' => 'B 6789 IOT',
            'confidence_score' => 96.5,
            'payload_json' => ['vehicle_type' => 'Car', 'review_status' => 'Verified'],
            'occurred_at' => now(),
        ]);

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/iot-devices')
            ->assertOk()
            ->assertSee('ESP32-UI-CTRL-01')
            ->assertSee('Controller Alpha Portal')
            ->assertSee('ANPR-UI-CAM-01');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/gates')
            ->assertOk()
            ->assertSee('GATE-P6-A1');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/anpr')
            ->assertOk()
            ->assertSee('ANPR-UI-CAM-01')
            ->assertSee('B 6789 IOT');

        $this->actingAs($this->superAdmin)
            ->get('/admin/iot')
            ->assertOk()
            ->assertSee('ESP32-UI-CTRL-01')
            ->assertSee('PT Alpha Smart Parking')
            ->assertSee('Alpha Hub Jakarta');
    }
}
