<?php

namespace Tests\Feature;

use App\Enums\DeviceConnectionStatus;
use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\AuditLog;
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
use App\Models\Reservation;
use App\Models\SystemEvent;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\Notification\EventCenterService;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase13SystemIntegrationAndE2ETest extends TestCase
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

    protected ParkingRate $rateA;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $vendorStaffA;

    protected User $vendorOwnerB;

    protected User $driver1;

    protected User $driver2;

    protected Vehicle $vehicle1;

    protected string $adminToken;

    protected string $ownerAToken;

    protected string $staffAToken;

    protected string $ownerBToken;

    protected string $driver1Token;

    protected string $driver2Token;

    protected IoTDevice $entryDeviceA;

    protected string $entryDevIdA;

    protected string $entryDevSecretA;

    protected IoTDevice $exitDeviceA;

    protected string $exitDevIdA;

    protected string $exitDevSecretA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-e2e-alpha',
            'name' => 'PT Alpha SmartPark E2E',
            'slug' => 'pt-alpha-e2e',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-e2e-beta',
            'name' => 'PT Beta SmartPark E2E',
            'slug' => 'pt-beta-e2e',
            'city' => 'Surabaya',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'E2E-LOC-A',
            'name' => 'Sudirman Smart Plaza E2E',
            'slug' => 'sudirman-smart-plaza-e2e',
            'address' => 'Jl. Sudirman No. 88',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'latitude' => -6.225,
            'longitude' => 106.820,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'supports_anpr' => true,
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'E2E-LOC-B',
            'name' => 'Tunjungan Hub E2E',
            'slug' => 'tunjungan-hub-e2e',
            'address' => 'Jl. Tunjungan No. 12',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'latitude' => -7.262,
            'longitude' => 112.738,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'total_capacity' => 25,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-E2E-1',
            'name' => 'Level B1 Car',
            'vehicle_type' => 'car',
            'total_slots' => 5,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'E2E-A01',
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
            'code' => 'GATE-IN-E2E',
            'name' => 'Main Entry Gate E2E',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->exitGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'GATE-OUT-E2E',
            'name' => 'Main Exit Gate E2E',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'E2E Standard Car Tariff',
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
            'name' => 'E2E Super Admin',
            'email' => 'admin.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Admin',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokenService->issueToken($this->superAdmin, 'admin-e2e')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Alpha Owner E2E',
            'email' => 'owner.alpha.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokenService->issueToken($this->vendorOwnerA, 'owner-a-e2e', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorStaffA = User::create([
            'name' => 'Alpha Operator E2E',
            'email' => 'staff.alpha.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Operator',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorStaffA, RoleRegistry::ROLE_PARKING_OPERATOR);
        $this->staffAToken = $tokenService->issueToken($this->vendorStaffA, 'staff-a-e2e', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Beta Owner E2E',
            'email' => 'owner.beta.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokenService->issueToken($this->vendorOwnerB, 'owner-b-e2e', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driver1 = User::create([
            'name' => 'Driver One E2E',
            'email' => 'driver1.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver1, RoleRegistry::ROLE_DRIVER);
        $this->driver1Token = $tokenService->issueToken($this->driver1, 'driver-1-e2e')['plain_text_token'];

        $this->driver2 = User::create([
            'name' => 'Driver Two E2E',
            'email' => 'driver2.e2e@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver2, RoleRegistry::ROLE_DRIVER);
        $this->driver2Token = $tokenService->issueToken($this->driver2, 'driver-2-e2e')['plain_text_token'];

        $this->vehicle1 = Vehicle::create([
            'user_id' => $this->driver1->id,
            'plate_number' => 'B 2026 E2E',
            'vehicle_type' => 'car',
            'brand' => 'Hyundai',
            'model' => 'Ioniq 5',
            'is_default' => true,
        ]);

        $mgr = app(IoTDeviceManagementService::class);
        $entryReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'device_code' => 'ESP32-ENT-E2E',
            'device_name' => 'Entry Gate E2E Controller',
            'device_type' => 'esp32_controller',
        ]);
        $this->entryDeviceA = $entryReg['device'];
        $this->entryDevIdA = $entryReg['credential']['identifier'];
        $this->entryDevSecretA = $entryReg['credential']['secret_plaintext'];
        $this->entryGateA->update(['associated_device_id' => $this->entryDeviceA->id]);

        $exitReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->exitGateA->id,
            'device_code' => 'ESP32-EXT-E2E',
            'device_name' => 'Exit Gate E2E Controller',
            'device_type' => 'esp32_controller',
        ]);
        $this->exitDeviceA = $exitReg['device'];
        $this->exitDevIdA = $exitReg['credential']['identifier'];
        $this->exitDevSecretA = $exitReg['credential']['secret_plaintext'];
        $this->exitGateA->update(['associated_device_id' => $this->exitDeviceA->id]);
    }

    public function test_01_auth_and_rbac_matrix_across_all_roles(): void
    {
        $this->getJson('/api/v1/notifications')->assertStatus(401);
        $this->get('/vendor/dashboard')->assertRedirect('/login');

        // Driver blocked from vendor & admin portals/endpoints
        $this->actingAs($this->driver1)->get('/vendor/dashboard')->assertRedirect();
        $this->actingAs($this->driver1)->get('/admin/alerts')->assertRedirect();
        $this->withToken($this->driver1Token)->getJson('/api/v1/events')->assertStatus(403);

        // Vendor blocked from admin portal
        $this->actingAs($this->vendorOwnerA)->get('/admin/dashboard')->assertRedirect();

        // Super admin allowed on admin portal & global events
        $this->actingAs($this->superAdmin)->get('/admin/alerts')->assertOk();
        $this->withToken($this->adminToken)->getJson('/api/v1/events')->assertOk();

        // Vendor owner & operator allowed on vendor portals
        $this->actingAs($this->vendorOwnerA)->get('/vendor/notifications')->assertOk();
        $this->actingAs($this->vendorStaffA)->get('/vendor/parking-sessions')->assertOk();
    }

    public function test_02_multi_tenant_strict_isolation_matrix(): void
    {
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '10:00',
            'duration_hours' => 1,
        ])->assertCreated();

        $rsvA = Reservation::withoutVendorScope()->latest('id')->firstOrFail();

        // Vendor B cannot inspect Vendor A's locations, reservations, devices, or events
        $this->actingAs($this->vendorOwnerB)
            ->get('/vendor/reservations')
            ->assertOk()
            ->assertDontSee($rsvA->reservation_code);

        $this->withToken($this->ownerBToken)
            ->getJson("/api/v1/iot/devices/{$this->entryDeviceA->id}")
            ->assertStatus(403);

        $vendorBEvents = $this->withToken($this->ownerBToken)->getJson('/api/v1/events')->assertOk();
        $seenVendors = collect($vendorBEvents->json('data'))->pluck('vendor_id')->filter()->unique()->all();
        $this->assertNotContains($this->vendorA->id, $seenVendors);
    }

    public function test_03_full_parking_entry_to_exit_end_to_end(): void
    {
        // 1. Entry via ESP32 ANPR at Entry Gate
        $anprEntry = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'gate_id' => $this->entryGateA->id,
            'plate_number' => $this->vehicle1->plate_number,
            'confidence_score' => 98.4,
            'vehicle_type' => 'car',
        ]);

        $anprEntry->assertCreated()
            ->assertJsonPath('data.gate_opened', true);

        $session = ParkingSession::withoutVendorScope()->latest('id')->firstOrFail();
        $this->assertEquals(ParkingSessionStatus::Active, $session->status);
        $this->assertEquals($this->areaA->id, $session->parking_area_id);

        // Driver received VEHICLE_ENTERED notification
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Vehicle Entered Parking')->exists());

        // Advance entry time past 15-min grace period so parking fee is charged
        $session->forceFill(['entered_at' => now()->subMinutes(90)])->save();

        // 2. Initiate parking session payment & settle via HMAC signed webhook
        $payInit = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'parking_session_id' => $session->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'e2e-pay-' . $session->id,
        ])->assertCreated();

        $payRef = $payInit->json('data.payment.payment_reference');
        $amount = (int) $payInit->json('data.payment.amount');

        $webhookPayload = [
            'event_id' => 'evt-e2e-session-paid-1',
            'payment_reference' => $payRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'paid',
        ];
        $raw = json_encode($webhookPayload, JSON_THROW_ON_ERROR);
        $sig = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw);

        $this->withHeaders(['X-Webhook-Signature' => $sig])
            ->postJson('/api/v1/webhooks/payments/sandbox', $webhookPayload)
            ->assertOk();

        $this->assertEquals(PaymentStatus::Paid, Payment::withoutVendorScope()->where('payment_reference', $payRef)->firstOrFail()->status);
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Payment Verified')->exists());

        // 3. Exit scan ticket & ultrasonic sensor clears gate
        $session->refresh();
        $exitTicketPayload = $session->ticket?->qr_payload
            ?? app(\App\Services\Parking\TicketQrService::class)->generateForSession($session)['qr_payload'];

        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'gate_id' => $this->exitGateA->id,
            'qr_token' => $exitTicketPayload,
        ])->assertOk()->assertJsonPath('data.gate_opened', true);

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Exit Authorized')->exists());

        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'gate_id' => $this->exitGateA->id,
            'parking_session_id' => $session->id,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertCreated();

        // 4. Final database, slot, notification & audit log integrity
        $session->refresh();
        $this->assertEquals(ParkingSessionStatus::Completed, $session->status);
        $this->assertEquals('available', $this->slotA1->fresh()->occupancy_status);
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Parking Session Completed')->exists());
        $this->assertTrue(AuditLog::withoutVendorScope()->where('vendor_id', $this->vendorA->id)->exists());
    }

    public function test_04_full_reservation_to_exit_end_to_end(): void
    {
        // 1. Discover available location via API
        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/parking/locations?city=Jakarta+Selatan&available_only=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->locA->id)
            ->assertJsonPath('meta.refresh_mode', 'polling');

        // 2. Book reservation now+10m in location timezone so immediate QR check-in is valid within early_checkin_minutes
        $startAt = now($this->locA->timezone)->addMinutes(10);
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => $startAt->toDateString(),
            'arrival_time' => $startAt->format('H:i'),
            'duration_hours' => 2,
        ])->assertCreated();

        $rsv = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();

        // 3. Pay & confirm via signed webhook
        $payInit = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $rsv->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'e2e-rsv-' . $rsv->id,
        ])->assertCreated();

        $webhookPayload = [
            'event_id' => 'evt-e2e-rsv-paid-1',
            'payment_reference' => $payInit->json('data.payment.payment_reference'),
            'vendor_id' => $this->vendorA->id,
            'amount' => (int) $payInit->json('data.payment.amount'),
            'status' => 'paid',
        ];
        $raw = json_encode($webhookPayload, JSON_THROW_ON_ERROR);
        $sig = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw);

        $this->withHeaders(['X-Webhook-Signature' => $sig])
            ->postJson('/api/v1/webhooks/payments/sandbox', $webhookPayload)
            ->assertOk();

        $rsv->refresh();
        $this->assertEquals(ReservationStatus::Confirmed, $rsv->status);
        $this->assertNotNull($rsv->qr_payload);

        // 4. Scan Reservation QR on Entry Gate
        $scanRes = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/gates/scan-reservation', [
            'gate_id' => $this->entryGateA->id,
            'qr_token' => $rsv->qr_payload,
        ])->assertOk()->assertJsonPath('data.gate_opened', true);

        $sessionId = (int) $scanRes->json('data.session.id');
        $exitTicketPayload = (string) $scanRes->json('data.ticket.qr_payload');

        // 5. Exit Gate scan + vehicle_passed completes session & reservation and frees slot
        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'gate_id' => $this->exitGateA->id,
            'qr_token' => $exitTicketPayload,
        ])->assertOk()->assertJsonPath('data.gate_opened', true);

        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA,
            'X-Device-Secret' => $this->exitDevSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'gate_id' => $this->exitGateA->id,
            'parking_session_id' => $sessionId,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertCreated();

        $this->assertEquals(ReservationStatus::Completed, $rsv->fresh()->status);
        $this->assertEquals(ParkingSessionStatus::Completed, ParkingSession::withoutVendorScope()->find($sessionId)->status);
        $this->assertEquals('available', $this->slotA1->fresh()->occupancy_status);
    }

    public function test_05_iot_failure_offline_and_recovery_end_to_end(): void
    {
        $cmd = GateCommand::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'iot_device_id' => $this->entryDeviceA->id,
            'command_type' => GateCommandType::OpenGate->value,
            'command_token' => 'CMD-E2E-FAIL-1',
            'status' => GateCommandStatus::Delivered->value,
            'issued_at' => now(),
            'expires_at' => now()->addMinute(),
        ]);

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", [
            'status' => 'failed',
            'error_message' => 'SG90 actuator timeout',
        ])->assertOk();

        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'GATE_ERROR')->exists());

        // Device goes offline
        $this->entryDeviceA->forceFill([
            'connection_status' => DeviceConnectionStatus::Online->value,
            'last_heartbeat_at' => now()->subMinutes(15),
        ])->save();

        Artisan::call('iot:check-offline');
        $this->assertEquals(DeviceConnectionStatus::Offline, $this->entryDeviceA->fresh()->connection_status);
        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'DEVICE_OFFLINE')->exists());

        // Recovery heartbeat restores online status and resumes gate operation
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA,
            'X-Device-Secret' => $this->entryDevSecretA,
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'firmware_version' => '1.1.0',
            'rssi_dbm' => -50,
            'uptime_seconds' => 60,
        ])->assertOk();

        $this->assertEquals(DeviceConnectionStatus::Online, $this->entryDeviceA->fresh()->connection_status);
        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'DEVICE_ONLINE')->exists());
    }

    public function test_06_security_idor_forged_webhook_query_creds_sqli_and_redaction(): void
    {
        // 1. Device secret in query string rejected with 400
        $this->postJson('/api/v1/iot/devices/heartbeat?device_secret=leaked-secret')
            ->assertStatus(400);

        // 2. Forged payment webhook signature rejected
        $this->withHeaders(['X-Webhook-Signature' => 'forged-invalid-hmac'])
            ->postJson('/api/v1/webhooks/payments/sandbox', [
                'event_id' => 'evt-forged',
                'payment_reference' => 'PAY-NONE',
                'amount' => 5000,
                'status' => 'paid',
            ])
            ->assertStatus(401);

        // 3. Cross-user IDOR on driver reservations & notifications blocked (403)
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '10:00',
            'duration_hours' => 1,
        ])->assertCreated();
        $rsv1 = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();
        $notif1 = Notification::forDriver($this->driver1)->firstOrFail();

        $this->withToken($this->driver2Token)->getJson("/api/v1/reservations/{$rsv1->id}")->assertStatus(403);
        $this->withToken($this->driver2Token)->patchJson("/api/v1/notifications/{$notif1->id}/read")->assertStatus(403);

        // 4. SQL injection attempt inside search filter safely parameterized (200 OK, zero leakage)
        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/parking/locations?q=' . urlencode("' OR '1'='1'; DROP TABLE users;--"))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // 5. Sensitive fields redacted inside EventCenter & Notification persistence
        $event = app(EventCenterService::class)->recordAndDispatch('SECURITY_ALERT', 'security_audit', [
            'category' => 'security',
            'priority' => 'critical',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'related_type' => 'SecurityTest',
            'related_id' => 'SEC-E2E',
            'dedupe_key' => 'sec-e2e-redact',
            'payload' => [
                'token' => 'secret-bearer-token',
                'password' => 'db-password',
                'qr_token' => 'nusapark://raw-qr-token',
            ],
        ]);
        $this->assertEquals('[REDACTED]', $event->fresh()->payload_json['token']);
        $this->assertEquals('[REDACTED]', $event->fresh()->payload_json['password']);
        $this->assertEquals('[REDACTED]', $event->fresh()->payload_json['qr_token']);
    }
}
