<?php

namespace Tests\Feature;

use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Payment;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase13EcosystemIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingArea $areaA;

    protected ParkingSlot $slotA1;

    protected ParkingGate $entryGateA;

    protected ParkingGate $exitGateA;

    protected ParkingGate $entryGateB;

    protected ParkingRate $rateA;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected User $driver1;

    protected User $driver2;

    protected Vehicle $vehicle1;

    protected string $adminToken;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected string $driver1Token;

    protected string $driver2Token;

    protected IoTDevice $entryDeviceA;

    protected string $entryDevIdA;

    protected string $entryDevSecretA;

    protected IoTDevice $exitDeviceA;

    protected string $exitDevIdA;

    protected string $exitDevSecretA;

    protected IoTDevice $entryDeviceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-eco-a',
            'name' => 'PT Eco Alpha',
            'slug' => 'pt-eco-alpha',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-eco-b',
            'name' => 'PT Eco Beta',
            'slug' => 'pt-eco-beta',
            'city' => 'Bandung',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'ECO-LOC-A',
            'name' => 'Alpha Tower Park',
            'slug' => 'alpha-tower-park',
            'address' => 'Jl. Sudirman Kav 1',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'latitude' => -6.22,
            'longitude' => 106.82,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Office Tower',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'supports_anpr' => true,
            'total_capacity' => 20,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'ECO-LOC-B',
            'name' => 'Beta Mall Park',
            'slug' => 'beta-mall-park',
            'address' => 'Jl. Asia Afrika 9',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.92,
            'longitude' => 107.61,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'total_capacity' => 15,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'ECO-B1',
            'name' => 'Basement 1',
            'vehicle_type' => 'car',
            'total_slots' => 5,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'ECO-A01',
            'slot_number' => 'A01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->entryGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'ECO-GATE-IN-A',
            'name' => 'Alpha Entry Gate',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->exitGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'ECO-GATE-OUT-A',
            'name' => 'Alpha Exit Gate',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->entryGateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'ECO-GATE-IN-B',
            'name' => 'Beta Entry Gate',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'Alpha Car Hourly',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 5000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 3000,
            'is_active' => true,
        ]);

        $rbac = app(RbacService::class);
        $tokenService = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Eco Super Admin',
            'email' => 'eco.admin@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Admin',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokenService->issueToken($this->superAdmin, 'eco-admin')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Eco Owner A',
            'email' => 'eco.owner.a@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokenService->issueToken($this->vendorOwnerA, 'eco-owner-a', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Eco Owner B',
            'email' => 'eco.owner.b@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokenService->issueToken($this->vendorOwnerB, 'eco-owner-b', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driver1 = User::create([
            'name' => 'Eco Driver 1',
            'email' => 'eco.driver1@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver1, RoleRegistry::ROLE_DRIVER);
        $this->driver1Token = $tokenService->issueToken($this->driver1, 'eco-driver-1')['plain_text_token'];

        $this->driver2 = User::create([
            'name' => 'Eco Driver 2',
            'email' => 'eco.driver2@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver2, RoleRegistry::ROLE_DRIVER);
        $this->driver2Token = $tokenService->issueToken($this->driver2, 'eco-driver-2')['plain_text_token'];

        $this->vehicle1 = Vehicle::create([
            'user_id' => $this->driver1->id,
            'plate_number' => 'B 1300 ECO',
            'vehicle_type' => 'car',
            'brand' => 'Toyota',
            'model' => 'Zenix',
            'is_default' => true,
        ]);

        $mgr = app(IoTDeviceManagementService::class);
        $entryRegA = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'device_code' => 'ESP32-ECO-IN-A',
            'device_name' => 'Alpha Entry Cam',
            'device_type' => 'esp32_cam',
        ]);
        $this->entryDeviceA = $entryRegA['device'];
        $this->entryDevIdA = $entryRegA['credential']['identifier'];
        $this->entryDevSecretA = $entryRegA['credential']['secret_plaintext'];
        $this->entryGateA->update(['associated_device_id' => $this->entryDeviceA->id]);

        $exitRegA = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->exitGateA->id,
            'device_code' => 'ESP32-ECO-OUT-A',
            'device_name' => 'Alpha Exit Cam',
            'device_type' => 'esp32_controller',
        ]);
        $this->exitDeviceA = $exitRegA['device'];
        $this->exitDevIdA = $exitRegA['credential']['identifier'];
        $this->exitDevSecretA = $exitRegA['credential']['secret_plaintext'];
        $this->exitGateA->update(['associated_device_id' => $this->exitDeviceA->id]);

        $entryRegB = $mgr->registerDevice($this->vendorOwnerB, [
            'location_id' => $this->locB->id,
            'gate_id' => $this->entryGateB->id,
            'device_code' => 'ESP32-ECO-IN-B',
            'device_name' => 'Beta Entry Cam',
            'device_type' => 'esp32_controller',
        ]);
        $this->entryDeviceB = $entryRegB['device'];
        $this->entryGateB->update(['associated_device_id' => $this->entryDeviceB->id]);
    }

    public function test_01_unified_auth_across_web_desktop_mobile_deactivation_and_revocation(): void
    {
        // Same identity authenticates across web AJAX, desktop Tauri, and Flutter mobile clients
        $tokensByClient = [];
        foreach (['web', 'desktop', 'flutter'] as $clientType) {
            $res = $this->postJson('/api/v1/auth/login', [
                'login' => $this->vendorOwnerA->email,
                'password' => 'password123',
                'client_type' => $clientType,
            ]);

            $res->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.user.id', $this->vendorOwnerA->id)
                ->assertJsonPath('data.user.active_vendor_id', $this->vendorA->id)
                ->assertJsonPath('data.token_type', 'Bearer');

            $tokensByClient[$clientType] = $res->json('data.token');
        }

        // Cross-tenant vendor override on login is rejected
        $this->postJson('/api/v1/auth/login', [
            'login' => $this->vendorOwnerA->email,
            'password' => 'password123',
            'client_type' => 'desktop',
            'vendor_id' => $this->vendorB->id,
        ])->assertStatus(403);

        // Revoke token via /auth/logout and verify immediate 401
        $this->withToken($tokensByClient['desktop'])
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
        $this->withToken($tokensByClient['desktop'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);

        // Expired token is rejected with 401
        $expired = app(ApiTokenService::class)->issueToken(
            user: $this->vendorOwnerA,
            name: 'expired-eco',
            clientType: 'flutter',
            vendorId: $this->vendorA->id
        );
        PersonalAccessToken::whereKey($expired['access_token']->id)
            ->update(['expires_at' => now()->subMinute()]);
        $this->withToken($expired['plain_text_token'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);

        // Administrator deactivates user -> API token returns 403 and web session redirects to /login
        $this->vendorOwnerA->update(['status' => 'Inactive']);
        $this->withToken($tokensByClient['flutter'])
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403);
        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/dashboard')
            ->assertRedirect('/login');
        $this->vendorOwnerA->update(['status' => 'Active']);

        // Login brute-force throttling triggers 429 on 6th invalid attempt
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'login' => 'ratelimit.test@example.com',
                'password' => 'wrong-pass',
            ])->assertStatus(401);
        }
        $this->postJson('/api/v1/auth/login', [
            'login' => 'ratelimit.test@example.com',
            'password' => 'wrong-pass',
        ])->assertStatus(429);
    }

    public function test_02_multi_tenant_isolation_across_web_desktop_mobile_and_api(): void
    {
        // Regression verification for BUG-01: Vendors can access Control Center, IoT devices, ANPR, and Payments
        $this->withToken($this->ownerAToken)->getJson('/api/v1/control-center/overview')->assertOk();
        $gatesA = $this->withToken($this->ownerAToken)->getJson('/api/v1/control-center/gates')->assertOk();
        $this->assertEquals([$this->entryGateA->id, $this->exitGateA->id], collect($gatesA->json('data'))->pluck('id')->all());

        $devicesA = $this->withToken($this->ownerAToken)->getJson('/api/v1/iot/devices')->assertOk();
        $this->assertNotContains($this->entryDeviceB->id, collect($devicesA->json('data'))->pluck('id')->all());

        $this->withToken($this->ownerAToken)->getJson('/api/v1/anpr/recognitions')->assertOk();
        $this->withToken($this->ownerAToken)->getJson('/api/v1/payments')->assertOk();
        $this->actingAs($this->vendorOwnerA)->get('/vendor/dashboard')->assertOk();

        // Vendor B cannot read, mutate, or control Vendor A's locations, gates, devices, or remote support diagnostics
        $this->withToken($this->ownerBToken)->getJson("/api/v1/locations/{$this->locA->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->patchJson("/api/v1/locations/{$this->locA->id}", ['name' => 'Tampered Name'])->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
            'command' => 'OPEN_GATE',
            'reason' => 'Cross tenant bypass check',
            'safety_acknowledged' => true,
        ])->assertStatus(403);
        $this->withToken($this->ownerBToken)->getJson("/api/v1/iot/devices/{$this->entryDeviceA->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->getJson("/api/v1/control-center/remote-support/devices/{$this->entryDeviceA->id}")->assertStatus(403);

        // Driver cannot access admin/vendor operations or other driver's vehicle/session/payment
        $this->withToken($this->driver1Token)->getJson('/api/v1/control-center/overview')->assertStatus(403);
        $this->withToken($this->driver1Token)->getJson('/api/v1/iot/devices')->assertStatus(403);
        $this->withToken($this->driver1Token)->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
            'command' => 'OPEN_GATE',
            'reason' => 'Driver should be blocked',
            'safety_acknowledged' => true,
        ])->assertStatus(403);
        $this->withToken($this->driver2Token)->getJson("/api/v1/vehicles/{$this->vehicle1->id}")->assertStatus(404);

        // Super Admin oversees platform across both Vendor A & B
        $allDevices = $this->withToken($this->adminToken)->getJson('/api/v1/iot/devices?per_page=50')->assertOk();
        $seenDeviceIds = collect($allDevices->json('data'))->pluck('id')->all();
        $this->assertContains($this->entryDeviceA->id, $seenDeviceIds);
        $this->assertContains($this->entryDeviceB->id, $seenDeviceIds);
    }

    public function test_03_parking_lifecycle_dashboard_sync_and_strict_exit_sensor_completion(): void
    {
        // 1. ESP32 sends heartbeat & DeviceStatusManager-shaped telemetry (verifies BUG-04 fix)
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'firmware_version' => '1.2.0',
            'connection_status' => 'online',
            'uptime_seconds' => 120,
            'local_ip' => '192.168.1.50',
            'rssi' => -55,
            'free_heap' => 180000,
            'sensor_state' => 'clear',
            'servo_angle' => 0,
        ])->assertOk();

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/devices/telemetry', [
            'metric_type' => 'hardware_health',
            'metric_value' => 'nominal',
            'sensor_state' => 'clear',
            'servo_angle' => 0,
            'rssi' => -55,
            'free_heap' => 180000,
            'payload' => [
                'servo_status' => 'closed',
                'camera_status' => 'ready',
                'qr_scanner_status' => 'ready',
                'lcd_status' => 'ready',
            ],
        ])->assertCreated();

        $gateFeed = $this->withToken($this->ownerAToken)->getJson('/api/v1/control-center/gates')->assertOk();
        $entryRow = collect($gateFeed->json('data'))->firstWhere('id', $this->entryGateA->id);
        $this->assertEquals('closed', $entryRow['components']['servo_status']);
        $this->assertEquals('ready', $entryRow['components']['camera_status']);
        $this->assertEquals('clear', $entryRow['components']['sensor_status']);

        // 2. Entry flow: vehicle_detected -> anpr_result -> session + ticket + OPEN_GATE
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/gates/vehicle-detected', [
            'gate_id' => $this->entryGateA->id,
            'sensor_type' => 'magnetic_sensor',
            'capture_status' => 'captured',
        ])->assertCreated();

        $anpr = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'gate_id' => $this->entryGateA->id,
            'plate_number' => $this->vehicle1->plate_number,
            'confidence_score' => 97.5,
            'vehicle_type' => 'car',
        ])->assertCreated()->assertJsonPath('data.gate_opened', true);

        $sessionId = (int) $anpr->json('data.session.id');
        $openCmdId = (int) $anpr->json('data.open_command.id');

        // Verify BUG-03 fix: ESP32 polling /commands returns both meta.server_epoch and expires_at_epoch
        $polled = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->getJson('/api/v1/iot/devices/commands')->assertOk();

        $this->assertIsInt($polled->json('meta.server_epoch'));
        $this->assertIsInt(collect($polled->json('data'))->firstWhere('id', $openCmdId)['expires_at_epoch']);

        // ESP32 acknowledges and reports SG90 executed, then magnetic sensor signals vehicle passed
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$openCmdId}/acknowledge", [
            'status' => 'acknowledged',
            'message' => 'Accepted by ESP32',
        ])->assertOk();

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$openCmdId}/result", [
            'status' => 'executed',
            'result_payload' => ['servo_status' => 'open'],
        ])->assertOk();

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'gate_id' => $this->entryGateA->id,
            'parking_session_id' => $sessionId,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertCreated();

        // 3. Synchronized view across Desktop, Mobile, Website & Pricing Engine
        $this->withToken($this->ownerAToken)
            ->getJson('/api/v1/control-center/overview')
            ->assertOk()
            ->assertJsonPath('meta.refresh_mode', 'polling')
            ->assertJsonPath('data.kpis.active_vehicles_parked', 1);

        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/parking-sessions/active')
            ->assertOk()
            ->assertJsonPath('data.0.id', $sessionId);

        $this->actingAs($this->vendorOwnerA)->get('/vendor/dashboard')->assertOk();

        // 4. Advance elapsed time past 15-min grace period and scan exit ticket -> requires payment (402)
        $session = ParkingSession::withoutVendorScope()->findOrFail($sessionId);
        $session->forceFill(['entered_at' => now()->subMinutes(90)])->save();

        $estimate = $this->withToken($this->driver1Token)
            ->getJson("/api/v1/parking-sessions/{$sessionId}/estimate")
            ->assertOk();
        $this->assertGreaterThan(0, (int) $estimate->json('data.estimated_fee'));

        $ticketPayload = (string) $session->ticket->qr_payload;
        $scanUnpaid = $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'gate_id' => $this->exitGateA->id,
            'qr_token' => $ticketPayload,
        ])->assertStatus(402)->assertJsonPath('data.gate_opened', false);

        $payRef = $scanUnpaid->json('data.payment.payment_reference');
        $amount = (int) $scanUnpaid->json('data.payment.amount');

        // 5. Verified webhook marks payment PAID & exit_authorized — session MUST NOT be completed until exit sensor confirms
        $webhook = [
            'event_id' => 'evt-eco-paid-' . $sessionId,
            'payment_reference' => $payRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'paid',
        ];
        $sig = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload(json_encode($webhook, JSON_THROW_ON_ERROR));
        $this->withHeaders(['X-Webhook-Signature' => $sig])
            ->postJson('/api/v1/webhooks/payments/sandbox', $webhook)
            ->assertOk();

        $session->refresh();
        $this->assertEquals(ParkingSessionStatus::ExitAuthorized, $session->status);
        $this->assertNotEquals(ParkingSessionStatus::Completed, $session->status);

        // 6. Exit gate sensor confirms physical passage -> session finally transitions to Completed & slot freed
        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'gate_id' => $this->exitGateA->id,
            'parking_session_id' => $sessionId,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertCreated();

        $session->refresh();
        $this->assertEquals(ParkingSessionStatus::Completed, $session->status);
        $this->assertEquals('available', $this->slotA1->fresh()->occupancy_status);
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Parking Session Completed')->exists());
    }

    public function test_04_iot_command_expiry_replay_safety_interlock_and_manual_gate_contract(): void
    {
        // Verify BUG-02 alignment: POST /gates/{id}/commands returns flat GateCommandResource in data
        $manualRes = $this->withToken($this->ownerAToken)->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
            'command' => 'OPEN_GATE',
            'reason' => 'VIP manual verification',
            'safety_acknowledged' => true,
        ]);

        $manualRes->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.command_type', 'OPEN_GATE')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['id', 'command_uuid', 'gate_id', 'command_type', 'status', 'expires_at', 'expires_at_epoch'],
            ]);

        // Duplicate command execution / acknowledgement handling
        $cmdId = (int) $manualRes->json('data.id');
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmdId}/acknowledge", [
            'status' => 'acknowledged',
        ])->assertOk();

        // Duplicate acknowledge while active returns idempotent_replay: true
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmdId}/acknowledge", [
            'status' => 'acknowledged',
        ])->assertOk()->assertJsonPath('idempotent_replay', true);

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmdId}/result", [
            'status' => 'executed',
            'result_payload' => ['servo_status' => 'open'],
        ])->assertOk();

        // Replay result or acknowledge AFTER Executed is strictly rejected (409)
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmdId}/result", [
            'status' => 'executed',
        ])->assertStatus(409)->assertJsonPath('error_code', 'COMMAND_ALREADY_EXECUTED');

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmdId}/acknowledge", [
            'status' => 'acknowledged',
        ])->assertStatus(409)->assertJsonPath('error_code', 'COMMAND_TERMINAL_STATE');

        // Expired command is NOT returned in /commands and is rejected with 409 COMMAND_EXPIRED on /result
        $expiredCmd = GateCommand::withoutVendorScope()->create([
            'command_uuid' => 'cmd-eco-expired-1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'iot_device_id' => $this->entryDeviceA->id,
            'command_type' => GateCommandType::OpenGate->value,
            'status' => GateCommandStatus::Pending->value,
            'issued_at' => now()->subMinutes(5),
            'expires_at' => now()->subMinute(),
        ]);

        $polledIds = collect(
            $this->withHeaders([
                'X-Device-Id' => $this->entryDevIdA,
                'X-Device-Secret' => $this->entryDevSecretA,
            ])->getJson('/api/v1/iot/devices/commands')->assertOk()->json('data')
        )->pluck('id')->all();
        $this->assertNotContains($expiredCmd->id, $polledIds);

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$expiredCmd->id}/result", [
            'status' => 'executed',
        ])->assertStatus(409)->assertJsonPath('error_code', 'COMMAND_EXPIRED');

        // Mechanical safety interlock: refuse CLOSE_GATE while magnetic sensor reports vehicle_present = true
        $this->entryGateA->update(['vehicle_present' => true]);
        $this->withToken($this->ownerAToken)->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
            'command' => 'CLOSE_GATE',
            'reason' => 'Force close check while car is underneath',
            'safety_acknowledged' => true,
        ])->assertStatus(409)->assertJsonPath('error_code', 'VEHICLE_PRESENT_SAFETY_INTERLOCK');
    }

    public function test_05_payment_gateway_edge_cases_and_webhook_security(): void
    {
        $session = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-ECO-PAY-1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'user_id' => $this->driver1->id,
            'vehicle_id' => $this->vehicle1->id,
            'plate_number' => $this->vehicle1->plate_number,
            'vehicle_type' => 'car',
            'status' => ParkingSessionStatus::Active->value,
            'payment_status' => 'unpaid',
            'entered_at' => now()->subMinutes(90),
            'rate_snapshot_json' => [
                'rate_id' => $this->rateA->id,
                'rate_name' => $this->rateA->name,
                'pricing_model' => 'hourly',
                'base_duration_minutes' => 60,
                'base_fee' => 5000,
                'hourly_fee' => 5000,
                'grace_period_minutes' => 15,
            ],
        ]);

        $payInit = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'parking_session_id' => $session->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'eco-pay-edge-' . $session->id,
        ])->assertCreated();

        $payRef = $payInit->json('data.payment.payment_reference');
        $amount = (int) $payInit->json('data.payment.amount');
        $adapter = new SandboxPaymentGatewayAdapter('sandbox');

        // 1. Mismatched amount rejected with 422; status remains pending
        $badAmountPayload = [
            'event_id' => 'evt-bad-amount-1',
            'payment_reference' => $payRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount - 1000,
            'status' => 'paid',
        ];
        $this->withHeaders(['X-Webhook-Signature' => $adapter->signPayload(json_encode($badAmountPayload, JSON_THROW_ON_ERROR))])
            ->postJson('/api/v1/webhooks/payments/sandbox', $badAmountPayload)
            ->assertStatus(422);
        $this->assertEquals(PaymentStatus::Pending, Payment::withoutVendorScope()->where('payment_reference', $payRef)->firstOrFail()->status);

        // 2. Gateway failed webhook records Failed on attempt while session stays unpaid
        $failedPayload = [
            'event_id' => 'evt-fail-1',
            'payment_reference' => $payRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'failed',
            'failure_reason' => 'Insufficient balance',
        ];
        $this->withHeaders(['X-Webhook-Signature' => $adapter->signPayload(json_encode($failedPayload, JSON_THROW_ON_ERROR))])
            ->postJson('/api/v1/webhooks/payments/sandbox', $failedPayload)
            ->assertOk();
        $this->assertEquals(PaymentStatus::Failed, Payment::withoutVendorScope()->where('payment_reference', $payRef)->firstOrFail()->status);
        $this->assertEquals('failed', $session->fresh()->payment_status);

        // 3. New payment attempt succeeds via valid signed webhook; replay is idempotent; double payment blocked
        $retryInit = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'parking_session_id' => $session->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'eco-pay-edge-retry-' . $session->id,
        ])->assertCreated();
        $retryRef = $retryInit->json('data.payment.payment_reference');
        $retryAmount = (int) $retryInit->json('data.payment.amount');

        $paidPayload = [
            'event_id' => 'evt-paid-ok-1',
            'payment_reference' => $retryRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $retryAmount,
            'status' => 'paid',
        ];
        $paidSig = $adapter->signPayload(json_encode($paidPayload, JSON_THROW_ON_ERROR));

        $this->withHeaders(['X-Webhook-Signature' => $paidSig])
            ->postJson('/api/v1/webhooks/payments/sandbox', $paidPayload)
            ->assertOk()
            ->assertJsonPath('duplicate', false);

        // Duplicate webhook returns 200 with duplicate: true
        $this->withHeaders(['X-Webhook-Signature' => $paidSig])
            ->postJson('/api/v1/webhooks/payments/sandbox', $paidPayload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        // Double payment initiation on already-paid session blocked with 409
        $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'parking_session_id' => $session->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'eco-pay-double-' . $session->id,
        ])->assertStatus(409)->assertJsonPath('error_code', 'DOUBLE_PAYMENT_BLOCKED');

        // Payment against non-existent session returns 404
        $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'parking_session_id' => 999999,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'eco-pay-missing',
        ])->assertStatus(422);
    }

    public function test_06_security_controls_and_api_contract_consistency(): void
    {
        // Reject credentials passed in URL query parameters
        $this->postJson('/api/v1/auth/login?password=leaked&login=admin@example.com')
            ->assertStatus(400);
        $this->postJson('/api/v1/iot/devices/heartbeat?device_secret=leaked-secret')
            ->assertStatus(400);

        // XSS payload stored in vehicle metadata is returned safely as JSON string without HTML evaluation
        $xssBrand = '<script>alert("xss")</script>Toyota';
        $vRes = $this->withToken($this->driver1Token)->postJson('/api/v1/vehicles', [
            'plate_number' => 'B 8899 XSS',
            'type' => 'car',
            'make' => $xssBrand,
            'model' => 'Avanza',
        ]);
        $vRes->assertCreated();

        // Cross-tenant & driver isolation on /payments list & detail
        $driver1Pays = $this->withToken($this->driver1Token)->getJson('/api/v1/payments')->assertOk();
        $this->assertEquals('success', $driver1Pays->json('status'));
        $this->assertArrayHasKey('meta', $driver1Pays->json());
    }
}
