<?php

namespace Tests\Feature;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Exceptions\DomainConflictException;
use App\Models\AuditLog;
use App\Models\DeviceLog;
use App\Models\GateCommand;
use App\Models\GateEvent;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\DeviceAuthService;
use App\Services\Auth\RbacService;
use App\Services\IoT\GateCommandService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\Parking\ParkingSessionService;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase7GateControlAndEsp32Test extends TestCase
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

    protected User $financeStaffA;

    protected User $vendorOwnerB;

    protected User $driverA;

    protected string $ownerAToken;

    protected string $financeAToken;

    protected string $ownerBToken;

    protected IoTDevice $entryControllerA;

    protected string $entryIdA;

    protected string $entrySecretA;

    protected IoTDevice $exitControllerA;

    protected string $exitIdA;

    protected string $exitSecretA;

    protected IoTDevice $controllerB;

    protected string $idB;

    protected string $secretB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha-p7',
            'name' => 'PT Alpha Gate Smart',
            'slug' => 'pt-alpha-p7',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta-p7',
            'name' => 'PT Beta Gate Metro',
            'slug' => 'pt-beta-p7',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-P7-A',
            'name' => 'Alpha Tower Jakarta',
            'slug' => 'alpha-tower-p7',
            'address' => 'Jl. Thamrin No. 8',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-P7-B',
            'name' => 'Beta Center Bandung',
            'slug' => 'beta-center-p7',
            'address' => 'Jl. Braga No. 9',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 30,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-P7-A1',
            'name' => 'VIP Ground Floor',
            'vehicle_category' => 'car',
            'floor_label' => 'GF',
            'zone_type' => 'regular',
            'capacity' => 25,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'G-01',
            'slot_number' => '01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_active' => true,
            'is_reservable' => true,
        ]);

        $this->entryGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'ENT-P7-A1',
            'name' => 'Alpha Entry Barrier 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $this->exitGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'EXT-P7-A1',
            'name' => 'Alpha Exit Barrier 1',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $this->entryGateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'ENT-P7-B1',
            'name' => 'Beta Entry Barrier 1',
            'direction' => 'bidirectional',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'Tarif Mobil Phase 7',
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
            'name' => 'Super Admin P7',
            'email' => 'admin.p7@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Alpha P7',
            'email' => 'owner.a.p7@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'Owner A P7', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->financeStaffA = User::create([
            'name' => 'Finance Alpha P7',
            'email' => 'finance.a.p7@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Finance Staff',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->financeStaffA, RoleRegistry::ROLE_FINANCE_STAFF);
        $this->financeAToken = $tokens->issueToken($this->financeStaffA, 'Finance A P7', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Owner Beta P7',
            'email' => 'owner.b.p7@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'Owner B P7', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driverA = User::create([
            'name' => 'Driver Test P7',
            'email' => 'driver.p7@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverA, RoleRegistry::ROLE_DRIVER);

        // Register controllers cleanly via IoTDeviceManagementService
        $mgr = app(IoTDeviceManagementService::class);

        $entryReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'device_code' => 'ESP32-ENT-P7',
            'device_name' => 'ESP32 Entry Controller A1',
            'device_type' => 'esp32_controller',
        ]);
        $this->entryControllerA = $entryReg['device'];
        $this->entryIdA = $entryReg['credential']['identifier'];
        $this->entrySecretA = $entryReg['credential']['secret_plaintext'];
        $this->entryGateA->update(['associated_device_id' => $this->entryControllerA->id]);

        $exitReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->exitGateA->id,
            'device_code' => 'ESP32-EXT-P7',
            'device_name' => 'ESP32 Exit Controller A1',
            'device_type' => 'esp32_controller',
        ]);
        $this->exitControllerA = $exitReg['device'];
        $this->exitIdA = $exitReg['credential']['identifier'];
        $this->exitSecretA = $exitReg['credential']['secret_plaintext'];
        $this->exitGateA->update(['associated_device_id' => $this->exitControllerA->id]);

        $bReg = $mgr->registerDevice($this->vendorOwnerB, [
            'location_id' => $this->locB->id,
            'gate_id' => $this->entryGateB->id,
            'device_code' => 'ESP32-ENT-B7',
            'device_name' => 'ESP32 Entry Controller B1',
            'device_type' => 'esp32_controller',
        ]);
        $this->controllerB = $bReg['device'];
        $this->idB = $bReg['credential']['identifier'];
        $this->secretB = $bReg['credential']['secret_plaintext'];
    }

    public function test_01_gate_command_lifecycle_created_delivered_acknowledged_and_executed(): void
    {
        $issued = app(GateCommandService::class)->issueCommand(
            gate: $this->entryGateA,
            type: GateCommandType::OpenGate,
            payload: ['action' => 'open'],
            source: 'test_suite',
            reason: 'Verification test'
        );

        $cmd = $issued['command'];
        $this->assertSame(GateCommandStatus::Pending, $cmd->status);
        $this->assertNotEmpty($cmd->command_uuid);
        $this->assertNotNull($cmd->expires_at);

        // Poll delivers command -> delivered
        $poll = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->getJson('/api/v1/iot/devices/commands');

        $poll->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.command_uuid', $cmd->command_uuid)
            ->assertJsonPath('data.0.status', 'delivered');

        // Acknowledge receipt
        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/acknowledge", [
            'status' => 'acknowledged',
            'message' => 'Servo starting',
        ])->assertOk()->assertJsonPath('data.status', 'acknowledged');

        // Report execution result
        $res = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", [
            'status' => 'executed',
            'result_payload' => ['servo_angle' => 90, 'servo_status' => 'open'],
        ]);

        $res->assertOk()
            ->assertJsonPath('data.command.status', 'executed')
            ->assertJsonPath('data.barrier_state', 'open');

        $this->assertSame('open', $this->entryGateA->fresh()->barrier_state);
        $this->assertNotNull($cmd->fresh()->executed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'gate_command.executed', 'auditable_id' => $cmd->id]);
    }

    public function test_02_wrong_device_expired_and_duplicate_open_gate_commands_are_rejected(): void
    {
        $issued = app(GateCommandService::class)->issueCommand(
            gate: $this->entryGateA,
            type: GateCommandType::OpenGate,
            payload: ['action' => 'open'],
            idempotencyKey: 'open-unique-1'
        );
        $cmd = $issued['command'];

        // Duplicate idempotent OPEN_GATE issuance returns existing command instead of queueing twice
        $dupIssue = app(GateCommandService::class)->issueCommand(
            gate: $this->entryGateA,
            type: GateCommandType::OpenGate,
            payload: ['action' => 'open'],
            idempotencyKey: 'open-unique-1'
        );
        $this->assertTrue($dupIssue['idempotent_replay']);
        $this->assertSame($cmd->id, $dupIssue['command']->id);

        // Wrong device (exit controller A or Beta controller B) rejected with 403
        $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", ['status' => 'executed'])
            ->assertStatus(403);

        $this->withHeaders([
            'X-Device-Id' => $this->idB,
            'X-Device-Secret' => $this->secretB,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/acknowledge", ['status' => 'acknowledged'])
            ->assertStatus(403);

        // Execute once cleanly -> second result attempt rejected 409
        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", ['status' => 'executed'])
            ->assertOk();

        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", ['status' => 'executed'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'COMMAND_ALREADY_EXECUTED');

        // Expired command rejected on result reporting and skipped in poll
        $expiredCmd = app(GateCommandService::class)->issueCommand(
            gate: $this->entryGateA,
            type: GateCommandType::DisplayMessage,
            payload: ['line_1' => 'TEST']
        )['command'];
        $expiredCmd->update(['expires_at' => now()->subSeconds(5)]);

        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$expiredCmd->id}/result", ['status' => 'executed'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'COMMAND_EXPIRED');

        $this->assertSame(GateCommandStatus::Expired, $expiredCmd->fresh()->status);
    }

    public function test_03_entry_gate_vehicle_detected_and_low_confidence_anpr_held_for_manual_review(): void
    {
        $detect = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/vehicle-detected', [
            'sensor_type' => 'magnetic_sensor',
            'capture_status' => 'captured',
            'image_path' => '/captures/entry-001.jpg',
            'simulated' => true,
        ]);

        $detect->assertStatus(201)
            ->assertJsonPath('data.vehicle_present', true)
            ->assertJsonPath('data.lcd_command.command_type', 'DISPLAY_MESSAGE');

        $this->assertTrue($this->entryGateA->fresh()->vehicle_present);

        // Low-confidence ANPR (<85%) MUST NOT open gate or create session
        $anprHold = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'plate_number' => 'B 999 XX',
            'confidence_score' => 61.5,
            'image_path' => '/captures/entry-001.jpg',
        ]);

        $anprHold->assertStatus(202)
            ->assertJsonPath('status', 'pending_review')
            ->assertJsonPath('data.gate_opened', false)
            ->assertJsonPath('data.manual_review_required', true)
            ->assertJsonPath('data.open_command', null)
            ->assertJsonPath('data.session', null);

        $this->assertSame(0, ParkingSession::withoutVendorScope()->count());
        $this->assertDatabaseHas('gate_events', [
            'gate_id' => $this->entryGateA->id,
            'event_type' => 'unreadable_plate',
        ]);
    }

    public function test_04_entry_gate_valid_anpr_creates_idempotent_session_ticket_open_gate_and_sensor_close(): void
    {
        $anprOk = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'idempotency_key' => 'entry-anpr-evt-100',
            'plate_number' => 'B 7123 NP',
            'confidence_score' => 94.5,
            'vehicle_type' => 'car',
            'parking_slot_id' => $this->slotA1->id,
            'image_path' => '/captures/b7123np.jpg',
        ]);

        $anprOk->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.gate_opened', true)
            ->assertJsonPath('data.session.plate_number', 'B 7123 NP')
            ->assertJsonPath('data.open_command.command_type', 'OPEN_GATE')
            ->assertJsonPath('data.lcd_command.command_type', 'DISPLAY_MESSAGE');

        // Confirm LCD payload contains NO personal user info
        $lcdJson = json_encode($anprOk->json('data.lcd_command.payload'));
        $this->assertStringNotContainsString('@nusapark.id', (string) $lcdJson);

        $sessionId = $anprOk->json('data.session.id');
        $openCmdId = $anprOk->json('data.open_command.id');

        $this->assertSame('occupied', $this->slotA1->fresh()->occupancy_status);

        // Duplicate request with same idempotency key does NOT create duplicate session or OPEN_GATE
        $replay = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'idempotency_key' => 'entry-anpr-evt-100',
            'plate_number' => 'B 7123 NP',
            'confidence_score' => 94.5,
        ]);

        $replay->assertOk()
            ->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.session.id', $sessionId)
            ->assertJsonPath('data.open_command.id', $openCmdId);

        $this->assertSame(1, ParkingSession::withoutVendorScope()->count());
        $this->assertSame(1, GateCommand::withoutVendorScope()->where('command_type', 'OPEN_GATE')->count());

        // Vehicle clears magnetic sensor -> backend issues safe CLOSE_GATE + idle DISPLAY_MESSAGE
        $passed = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'parking_session_id' => $sessionId,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ]);

        $passed->assertStatus(201)
            ->assertJsonPath('data.vehicle_present', false)
            ->assertJsonPath('data.close_command.command_type', 'CLOSE_GATE');
    }

    public function test_05_safety_interlock_blocks_closing_gate_while_vehicle_is_present(): void
    {
        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'event_type' => 'vehicle_present',
            'vehicle_present' => true,
        ])->assertStatus(201)->assertJsonPath('data.vehicle_present', true);

        try {
            app(GateCommandService::class)->issueCommand(
                gate: $this->entryGateA,
                type: GateCommandType::CloseGate
            );
            $this->fail('Expected DomainConflictException when closing barrier with vehicle present.');
        } catch (DomainConflictException $e) {
            $this->assertSame('VEHICLE_PRESENT_SAFETY_INTERLOCK', $e->errorCode);
        }

        // Manual CLOSE_GATE via API while vehicle_present=true also returns 409
        $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
                'command' => 'CLOSE_GATE',
                'reason' => 'Operator attempting premature close',
                'safety_acknowledged' => true,
            ])->assertStatus(409)->assertJsonPath('error_code', 'VEHICLE_PRESENT_SAFETY_INTERLOCK');
    }

    public function test_06_exit_gate_rejects_invalid_or_cross_vendor_qr_and_generates_gateway_qr_when_unpaid(): void
    {
        // Invalid QR rejected 422
        $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'qr_token' => 'INVALID-QR-TOKEN-PHASE7',
        ])->assertStatus(422)->assertJsonPath('data.gate_opened', false);

        // Create active session 90 minutes old so fee = 5000 + 4000 = 9000 IDR
        $entry = app(ParkingSessionService::class)->recordEntry($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 5555 EXT',
            'vehicle_type' => 'car',
        ]);
        $session = $entry['session'];
        $session->update(['entered_at' => now()->subMinutes(90)]);
        $qrToken = $entry['ticket']->qr_token;

        // Cross-vendor controller trying to scan Vendor A's ticket returns 403
        $this->withHeaders([
            'X-Device-Id' => $this->idB,
            'X-Device-Secret' => $this->secretB,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'qr_token' => $qrToken,
        ])->assertStatus(403);

        // Exit scanner scans unpaid ticket -> 402 Payment Required + authentic sandbox payment QR + DISPLAY_PAYMENT_QR (NO OPEN_GATE)
        $scan = $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'qr_token' => $qrToken,
        ]);

        $scan->assertStatus(402)
            ->assertJsonPath('status', 'payment_required')
            ->assertJsonPath('data.gate_opened', false)
            ->assertJsonPath('data.payment_required', true)
            ->assertJsonPath('data.amount_due', 9000)
            ->assertJsonPath('data.payment.gateway_provider', 'sandbox')
            ->assertJsonPath('data.command.command_type', 'DISPLAY_PAYMENT_QR');

        $this->assertStringContainsString('NUSAPARKSANDBOX', (string) $scan->json('data.payment.qr_payload'));
        $this->assertSame(0, GateCommand::withoutVendorScope()->where('gate_id', $this->exitGateA->id)->where('command_type', 'OPEN_GATE')->count());
        $this->assertSame(ParkingSessionStatus::PaymentPending, $session->fresh()->status);
    }

    public function test_07_verified_webhook_payment_authorizes_exit_queues_open_gate_and_sensor_completes_session(): void
    {
        $entry = app(ParkingSessionService::class)->recordEntry($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 8888 PAY',
            'vehicle_type' => 'car',
        ]);
        $session = $entry['session'];
        $session->update(['entered_at' => now()->subMinutes(80)]);

        // Driver scans at exit gate -> generates pending Payment
        $scan = $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'qr_token' => $entry['ticket']->qr_token,
        ])->assertStatus(402);

        $payRef = $scan->json('data.payment.payment_reference');
        $amount = (int) $scan->json('data.amount_due');

        // Gateway sends cryptographically signed HMAC webhook
        $webhookPayload = [
            'event_id' => 'evt-p7-' . $payRef,
            'payment_reference' => $payRef,
            'status' => 'paid',
            'amount' => $amount,
        ];
        $rawBody = json_encode($webhookPayload);
        $sig = (new SandboxPaymentGatewayAdapter())->signPayload($rawBody);

        $this->postJson('/api/v1/webhooks/payments/sandbox', $webhookPayload, [
            'X-NusaPark-Signature' => $sig,
        ])->assertOk();

        // CRITICAL: Payment settled -> session is ExitAuthorized (NOT Completed yet until vehicle passes sensor!)
        $this->assertSame(ParkingSessionStatus::ExitAuthorized, $session->fresh()->status);
        $this->assertNull($session->fresh()->exited_at);
        $this->assertSame('occupied', $this->slotA1->fresh()->occupancy_status);

        // Controller polls exit commands and receives OPEN_GATE
        $poll = $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->getJson('/api/v1/iot/devices/commands');

        $poll->assertOk();
        $openCmd = collect($poll->json('data'))->firstWhere('command_type', 'OPEN_GATE');
        $this->assertNotNull($openCmd);

        // Execute OPEN_GATE on ESP32
        $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson("/api/v1/iot/devices/commands/{$openCmd['id']}/result", [
            'status' => 'executed',
            'result_payload' => ['servo_status' => 'open'],
        ])->assertOk();

        // Still ExitAuthorized before vehicle crosses magnetic sensor
        $this->assertSame(ParkingSessionStatus::ExitAuthorized, $session->fresh()->status);

        // Magnetic sensor confirms vehicle passed exit gate -> session Completed, ticket Used, slot Available, CLOSE_GATE issued
        $sensorDone = $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ]);

        $sensorDone->assertStatus(201)
            ->assertJsonPath('data.completed_session.status', 'completed')
            ->assertJsonPath('data.close_command.command_type', 'CLOSE_GATE');

        $this->assertSame(ParkingSessionStatus::Completed, $session->fresh()->status);
        $this->assertNotNull($session->fresh()->exited_at);
        $this->assertTrue($entry['ticket']->fresh()->isUsed());
        $this->assertSame('available', $this->slotA1->fresh()->occupancy_status);
    }

    public function test_08_grace_period_zero_fee_exit_authorizes_without_payment_and_completes_on_sensor_passed(): void
    {
        $entry = app(ParkingSessionService::class)->recordEntry($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1010 GRC',
            'vehicle_type' => 'car',
        ]);

        $scan = $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'qr_token' => $entry['ticket']->qr_token,
        ]);

        $scan->assertOk()
            ->assertJsonPath('data.gate_opened', true)
            ->assertJsonPath('data.payment_required', false)
            ->assertJsonPath('data.session.status', 'exit_authorized')
            ->assertJsonPath('data.command.command_type', 'OPEN_GATE');

        $this->withHeaders([
            'X-Device-Id' => $this->exitIdA,
            'X-Device-Secret' => $this->exitSecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertStatus(201)->assertJsonPath('data.completed_session.status', 'completed');
    }

    public function test_09_manual_operator_gate_control_enforces_permissions_safety_and_vendor_isolation(): void
    {
        // Finance staff (no open_gate permission) rejected 403
        $this->withToken($this->financeAToken)
            ->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
                'command' => 'OPEN_GATE',
                'reason' => 'Unauthorized attempt',
                'safety_acknowledged' => true,
            ])->assertStatus(403);

        // Cross-vendor owner B rejected 403
        $this->withToken($this->ownerBToken)
            ->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
                'command' => 'OPEN_GATE',
                'reason' => 'Cross vendor tampering',
                'safety_acknowledged' => true,
            ])->assertStatus(403);

        // Missing safety_acknowledged rejected 422
        $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
                'command' => 'OPEN_GATE',
                'reason' => 'Emergency pass-through',
                'safety_acknowledged' => false,
            ])->assertStatus(422);

        // Authorized Vendor Owner A with reason + safety confirmation succeeds & logs audit
        $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/gates/{$this->entryGateA->id}/commands", [
                'command' => 'OPEN_GATE',
                'reason' => 'VIP escort manual release',
                'safety_acknowledged' => true,
            ])->assertStatus(201)->assertJsonPath('data.command_type', 'OPEN_GATE');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'gate_command.manual_issued',
            'actor_user_id' => $this->vendorOwnerA->id,
            'auditable_id' => $this->entryGateA->id,
        ]);

        // Web POST route enforces permission too
        $this->actingAs($this->financeStaffA)
            ->post("/vendor/gates/{$this->entryGateA->id}/command", [
                'command' => 'raise',
                'reason' => 'Finance web attempt',
                'safety_acknowledged' => '1',
            ])->assertStatus(403);
    }

    public function test_10_device_get_gate_status_and_sensor_timeout_recovery(): void
    {
        $status = $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->getJson("/api/v1/iot/gates/{$this->entryGateA->id}/status");

        $status->assertOk()
            ->assertJsonPath('data.gate.code', 'ENT-P7-A1')
            ->assertJsonPath('data.idle_lcd_payload.title', 'NusaPark');

        // Cross-gate status forbidden 403
        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->getJson("/api/v1/iot/gates/{$this->entryGateB->id}/status")->assertStatus(403);

        // Timeout recovery preserves safety state and logs warning
        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'event_type' => 'sensor_timeout_recovery',
            'vehicle_present' => true,
        ])->assertStatus(201)->assertJsonPath('data.sensor_status', 'timeout_recovery');

        $this->assertDatabaseHas('device_logs', [
            'iot_device_id' => $this->entryControllerA->id,
            'event_type' => 'sensor_timeout_recovery',
            'log_level' => 'warning',
        ]);
    }

    public function test_11_web_dashboards_render_real_gate_commands_and_component_statuses(): void
    {
        // Trigger manual command & entry ANPR session for live web inspection
        $this->actingAs($this->vendorOwnerA)
            ->post("/vendor/gates/{$this->entryGateA->id}/command", [
                'command' => 'raise',
                'reason' => 'Opening gate for morning calibration',
                'safety_acknowledged' => '1',
            ])->assertRedirect();

        $this->withHeaders([
            'X-Device-Id' => $this->entryIdA,
            'X-Device-Secret' => $this->entrySecretA,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'plate_number' => 'B 7777 WEB',
            'confidence_score' => 95.0,
        ])->assertStatus(201);

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/gates')
            ->assertOk()
            ->assertSee('ENT-P7-A1')
            ->assertSee('Polling');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/iot-devices')
            ->assertOk()
            ->assertSee('ESP32-ENT-P7');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/anpr')
            ->assertOk()
            ->assertSee('B 7777 WEB');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/parking-sessions')
            ->assertOk()
            ->assertSee('B 7777 WEB');

        $this->actingAs($this->superAdmin)
            ->get('/admin/iot')
            ->assertOk()
            ->assertSee('ESP32-ENT-P7');
    }
}
