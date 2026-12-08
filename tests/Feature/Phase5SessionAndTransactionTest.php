<?php

namespace Tests\Feature;

use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\TransactionStatus;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\ParkingTicket;
use App\Models\Payment;
use App\Models\PaymentWebhookLog;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase5SessionAndTransactionTest extends TestCase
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

    protected ParkingRate $rateB;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected User $driverA;

    protected User $driverB;

    protected Vehicle $vehicleA;

    protected string $adminToken;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected string $driverAToken;

    protected string $driverBToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha-p5',
            'name' => 'PT Alpha Parking Nusantara',
            'slug' => 'pt-alpha-parking-p5',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta-p5',
            'name' => 'PT Beta Metro Parkir',
            'slug' => 'pt-beta-metro-p5',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-P5-A',
            'name' => 'Mall Alpha Jakarta',
            'slug' => 'mall-alpha-jakarta',
            'address' => 'Jl. Sudirman No. 10',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'latitude' => -6.2244,
            'longitude' => 106.8097,
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-P5-B',
            'name' => 'Beta Plaza Bandung',
            'slug' => 'beta-plaza-bandung',
            'address' => 'Jl. Dago No. 25',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.8895,
            'longitude' => 107.61,
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 30,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-P5-A1',
            'name' => 'Basement 1 Car',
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
            'slot_code' => 'A-01',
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
            'code' => 'IN-P5-A',
            'name' => 'Gate Masuk Alpha',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->exitGateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'OUT-P5-A',
            'name' => 'Gate Keluar Alpha',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->entryGateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'IN-P5-B',
            'name' => 'Gate Masuk Beta',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'Car Hourly Alpha',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 4000,
            'daily_max_fee' => 50000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 2000,
            'is_active' => true,
        ]);

        $this->rateB = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'name' => 'Car Hourly Beta',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 6000,
            'hourly_fee' => 5000,
            'daily_max_fee' => 60000,
            'grace_period_minutes' => 10,
            'is_active' => true,
        ]);

        $rbac = app(RbacService::class);
        $tokens = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Platform Admin',
            'email' => 'admin.p5@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokens->issueToken($this->superAdmin, 'Admin P5')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Vendor Alpha Owner',
            'email' => 'vendor.a.p5@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'Owner A P5', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Vendor Beta Owner',
            'email' => 'vendor.b.p5@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'Owner B P5', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driverA = User::create([
            'name' => 'Driver Alpha',
            'email' => 'driver.a.p5@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Motorist',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverA, RoleRegistry::ROLE_DRIVER);
        $this->driverAToken = $tokens->issueToken($this->driverA, 'Driver A P5')['plain_text_token'];

        $this->driverB = User::create([
            'name' => 'Driver Beta',
            'email' => 'driver.b.p5@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Motorist',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverB, RoleRegistry::ROLE_DRIVER);
        $this->driverBToken = $tokens->issueToken($this->driverB, 'Driver B P5')['plain_text_token'];

        $this->vehicleA = Vehicle::create([
            'user_id' => $this->driverA->id,
            'plate_number' => 'B 1234 XYZ',
            'vehicle_type' => 'car',
            'brand' => 'Toyota',
            'model' => 'Avanza',
            'color' => 'Silver',
            'is_default' => true,
        ]);
    }

    private function signWebhook(array $payload): string
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        return (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw);
    }

    public function test_vehicle_entry_registered_and_guest_creates_session_ticket_and_marks_slot_occupied(): void
    {
        // 1. Registered vehicle entry with slot
        $res = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'plate_number' => 'B 1234 XYZ',
            'vehicle_type' => 'car',
            'entry_method' => 'manual',
            'idempotency_key' => 'entry-reg-001',
        ]);

        $res->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.session.status', 'active')
            ->assertJsonPath('data.session.payment_status', 'unpaid')
            ->assertJsonPath('data.session.user_id', $this->driverA->id)
            ->assertJsonPath('data.ticket.status', 'active');

        $ticket = ParkingTicket::withoutVendorScope()->where('parking_session_id', $res->json('data.session.id'))->firstOrFail();
        $this->assertNotEmpty($ticket->qr_token);
        $this->assertStringNotContainsString('Driver Alpha', $ticket->qr_payload);
        $this->assertStringNotContainsString($this->driverA->email, $ticket->qr_payload);
        $this->assertStringNotContainsString('B 1234 XYZ', $ticket->qr_payload);

        $this->slotA1->refresh();
        $this->assertSame('occupied', $this->slotA1->occupancy_status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'parking_session.entered',
            'auditable_type' => ParkingSession::class,
            'auditable_id' => $res->json('data.session.id'),
        ]);

        // 2. Guest vehicle entry without vehicle record
        $guestRes = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'D 9999 TAMU',
            'vehicle_type' => 'car',
            'entry_method' => 'manual',
            'allow_guest' => true,
        ]);

        $guestRes->assertCreated()
            ->assertJsonPath('data.session.user_id', null)
            ->assertJsonPath('data.session.plate_number', 'D 9999 TAMU');
    }

    public function test_anpr_entry_and_manual_plate_correction_updates_plate_and_logs_audit(): void
    {
        $res = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYY',
            'entry_method' => 'anpr',
            'anpr_confidence' => 76.5,
            'entry_image_path' => 'anpr/2026/12/08/entry-001.jpg',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.session.anpr_raw_plate', 'B 1234 XYY')
            ->assertJsonPath('data.session.anpr_confidence', 76.5);

        $sessionId = $res->json('data.session.id');

        $correct = $this->withToken($this->ownerAToken)->patchJson("/api/v1/parking-sessions/{$sessionId}/plate", [
            'plate_number' => 'B 1234 XYZ',
            'reason' => 'Manual review fixed last character OCR misread',
        ]);

        $correct->assertOk()
            ->assertJsonPath('data.plate_number', 'B 1234 XYZ')
            ->assertJsonPath('data.anpr_raw_plate', 'B 1234 XYY');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'parking_session.plate_corrected',
            'auditable_id' => $sessionId,
        ]);
    }

    public function test_qr_ticket_validation_active_invalid_used_and_unauthorized(): void
    {
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ]);

        $sessionId = $entry->json('data.session.id');
        $qrToken = $entry->json('data.ticket.qr_token');

        // Valid ticket
        $this->withToken($this->driverAToken)
            ->getJson("/api/v1/tickets/{$qrToken}/validate")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('reason_code', 'VALID');

        // Tampered / invalid token
        $this->withToken($this->ownerAToken)
            ->getJson('/api/v1/tickets/deadbeefdeadbeef.tampered123/validate')
            ->assertStatus(422)
            ->assertJsonPath('valid', false)
            ->assertJsonPath('reason_code', 'INVALID_TOKEN_SIGNATURE');

        // Cross-driver unauthorized
        $this->withToken($this->driverBToken)
            ->getJson("/api/v1/tickets/{$qrToken}/validate")
            ->assertForbidden();

        // Exit within grace period marks ticket used; reusing it afterwards fails
        $this->withToken($this->ownerAToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit", [
            'ticket_token' => $qrToken,
            'exit_gate_id' => $this->exitGateA->id,
        ])->assertOk()->assertJsonPath('completed', true);

        $this->withToken($this->ownerAToken)
            ->getJson("/api/v1/tickets/{$qrToken}/validate")
            ->assertStatus(422)
            ->assertJsonPath('reason_code', 'TICKET_ALREADY_USED');
    }

    public function test_duplicate_active_session_for_same_plate_at_same_location_is_blocked(): void
    {
        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $dup = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'b1234xyz',
        ]);

        $dup->assertStatus(409)
            ->assertJsonPath('error_code', 'DUPLICATE_ACTIVE_SESSION');
    }

    public function test_estimation_vs_final_calculation_and_immutable_rate_snapshot(): void
    {
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $sessionId = $entry->json('data.session.id');
        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update([
            'entered_at' => now()->subMinutes(130), // 2h 10m -> 3 billable hours: 5000 + 2*4000 = 13000
        ]);

        // Mutate rate AFTER entry — must NOT affect active session's immutable snapshot
        $this->rateA->update([
            'base_fee' => 99000,
            'hourly_fee' => 99000,
        ]);

        $est = $this->withToken($this->driverAToken)
            ->getJson("/api/v1/parking-sessions/{$sessionId}/estimate")
            ->assertOk()
            ->assertJsonPath('data.is_final', false);

        $this->assertSame(13000, $est->json('data.estimated_fee'));

        $calc = $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/parking-sessions/{$sessionId}/calculate")
            ->assertOk()
            ->assertJsonPath('data.calculation.is_final', true);

        $this->assertSame(13000, $calc->json('data.calculation.total_fee'));
        $this->assertDatabaseHas('parking_sessions', [
            'id' => $sessionId,
            'total_fee' => 13000,
        ]);
    }

    public function test_unpaid_exit_is_blocked_with_402_then_webhook_payment_and_exit_complete_flow(): void
    {
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $sessionId = $entry->json('data.session.id');
        $qrToken = $entry->json('data.ticket.qr_token');

        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update([
            'entered_at' => now()->subMinutes(75), // 1h 15m -> 5000 + 4000 = 9000
        ]);

        // 1. Exit attempt BEFORE payment fails with 402 & transitions session to payment_pending
        $unpaidExit = $this->withToken($this->ownerAToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit", [
            'ticket_token' => $qrToken,
            'exit_gate_id' => $this->exitGateA->id,
        ]);

        $unpaidExit->assertStatus(402)
            ->assertJsonPath('payment_required', true)
            ->assertJsonPath('exit_authorized', false)
            ->assertJsonPath('fee_due', 9000)
            ->assertJsonPath('data.status', 'payment_pending');

        $this->assertSame('occupied', $this->slotA1->fresh()->occupancy_status);

        // 2. Initiate payment
        $payInit = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'payment_method_code' => 'qris',
            'gateway_provider' => 'sandbox',
            'idempotency_key' => 'pay-session-001',
        ]);

        $payInit->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.verified_by_webhook', false)
            ->assertJsonPath('data.payment.amount', 9000);

        $paymentRef = $payInit->json('data.payment.payment_reference');

        // 3. Deliver verified signed webhook
        $webhookPayload = [
            'event_id' => 'evt-paid-001',
            'payment_reference' => $paymentRef,
            'external_payment_id' => $payInit->json('data.payment.external_payment_id'),
            'vendor_id' => $this->vendorA->id,
            'amount' => 9000,
            'status' => 'paid',
        ];

        $this->postJson('/api/v1/webhooks/payments/sandbox', $webhookPayload, [
            'X-NusaPark-Signature' => $this->signWebhook($webhookPayload),
        ])->assertOk()
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.payment.verified_by_webhook', true)
            ->assertJsonPath('data.transaction.status', 'paid');

        $session = ParkingSession::withoutVendorScope()->findOrFail($sessionId);
        $this->assertSame(ParkingSessionStatus::ExitAuthorized, $session->status);
        $this->assertSame('paid', $session->payment_status);

        // 4. Duplicate payment after settlement blocked with 409
        $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'payment_method_code' => 'qris',
        ])->assertStatus(409)->assertJsonPath('error_code', 'SESSION_ALREADY_PAID' === 'x' ? 'x' : 'DOUBLE_PAYMENT_BLOCKED');

        // 5. Complete exit -> session completed, ticket used, slot released back to available
        $paidExit = $this->withToken($this->ownerAToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit", [
            'ticket_token' => $qrToken,
            'exit_gate_id' => $this->exitGateA->id,
            'exit_idempotency_key' => 'exit-paid-001',
        ]);

        $paidExit->assertOk()
            ->assertJsonPath('exit_authorized', true)
            ->assertJsonPath('completed', true)
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('available', $this->slotA1->fresh()->occupancy_status);
        $this->assertSame('used', ParkingTicket::withoutVendorScope()->where('parking_session_id', $sessionId)->first()->status);
    }

    public function test_failed_payment_preserves_attempt_history_and_allows_retry_to_succeed(): void
    {
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $sessionId = $entry->json('data.session.id');
        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update(['entered_at' => now()->subMinutes(80)]);

        $attempt1 = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'idempotency_key' => 'attempt-1',
        ])->assertCreated();

        $failPayload = [
            'event_id' => 'evt-fail-001',
            'payment_reference' => $attempt1->json('data.payment.payment_reference'),
            'amount' => $attempt1->json('data.payment.amount'),
            'vendor_id' => $this->vendorA->id,
            'status' => 'failed',
            'failure_reason' => 'Insufficient e-wallet balance',
        ];

        $this->postJson('/api/v1/webhooks/payments/sandbox', $failPayload, [
            'X-NusaPark-Signature' => $this->signWebhook($failPayload),
        ])->assertOk()->assertJsonPath('data.payment.status', 'failed');

        // Retry creates a second Payment attempt under the same parent Transaction
        $attempt2 = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'idempotency_key' => 'attempt-2',
        ])->assertCreated();

        $this->assertSame($attempt1->json('data.transaction.id'), $attempt2->json('data.transaction.id'));
        $this->assertNotSame($attempt1->json('data.payment.id'), $attempt2->json('data.payment.id'));

        $paidPayload = [
            'event_id' => 'evt-retry-paid-001',
            'payment_reference' => $attempt2->json('data.payment.payment_reference'),
            'amount' => $attempt2->json('data.payment.amount'),
            'vendor_id' => $this->vendorA->id,
            'status' => 'paid',
        ];

        $this->postJson('/api/v1/webhooks/payments/sandbox', $paidPayload, [
            'X-NusaPark-Signature' => $this->signWebhook($paidPayload),
        ])->assertOk()->assertJsonPath('data.payment.status', 'paid');

        $paymentsCount = Payment::withoutVendorScope()->where('parking_session_id', $sessionId)->count();
        $this->assertSame(2, $paymentsCount);
        $this->assertSame(PaymentStatus::Failed, Payment::withoutVendorScope()->find($attempt1->json('data.payment.id'))->status);
        $this->assertSame(PaymentStatus::Paid, Payment::withoutVendorScope()->find($attempt2->json('data.payment.id'))->status);
    }

    public function test_invalid_webhook_signature_duplicate_replay_and_vendor_mismatch_are_handled_safely(): void
    {
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $sessionId = $entry->json('data.session.id');
        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update(['entered_at' => now()->subMinutes(90)]);

        $pay = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
        ])->assertCreated();

        $paymentRef = $pay->json('data.payment.payment_reference');
        $amount = $pay->json('data.payment.amount');

        // 1. Invalid HMAC signature -> 401
        $badPayload = [
            'event_id' => 'evt-bad-sig-1',
            'payment_reference' => $paymentRef,
            'amount' => $amount,
            'status' => 'paid',
        ];

        $this->postJson('/api/v1/webhooks/payments/sandbox', $badPayload, [
            'X-NusaPark-Signature' => 'invalid_signature_hmac',
        ])->assertStatus(401);

        $this->assertSame(PaymentStatus::Pending, Payment::withoutVendorScope()->where('payment_reference', $paymentRef)->first()->status);
        $this->assertDatabaseHas('payment_webhook_logs', [
            'provider' => 'sandbox',
            'signature_valid' => false,
            'processing_status' => 'rejected',
        ]);

        // 2. Vendor boundary mismatch in signed webhook -> 403
        $wrongVendorPayload = [
            'event_id' => 'evt-wrong-vendor-1',
            'payment_reference' => $paymentRef,
            'vendor_id' => $this->vendorB->id,
            'amount' => $amount,
            'status' => 'paid',
        ];

        $this->postJson('/api/v1/webhooks/payments/sandbox', $wrongVendorPayload, [
            'X-NusaPark-Signature' => $this->signWebhook($wrongVendorPayload),
        ])->assertStatus(403);

        // 3. Valid webhook processed, then exact replay ignored idempotently
        $validPayload = [
            'event_id' => 'evt-replay-safe-1',
            'payment_reference' => $paymentRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'paid',
        ];
        $sig = $this->signWebhook($validPayload);

        $this->postJson('/api/v1/webhooks/payments/sandbox', $validPayload, ['X-NusaPark-Signature' => $sig])
            ->assertOk()
            ->assertJsonPath('duplicate', false);

        $this->postJson('/api/v1/webhooks/payments/sandbox', $validPayload, ['X-NusaPark-Signature' => $sig])
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, PaymentWebhookLog::where('event_id', 'evt-replay-safe-1')->count());
    }

    public function test_idempotency_and_cross_tenant_and_driver_isolation(): void
    {
        // Idempotent entry
        $e1 = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
            'idempotency_key' => 'idem-entry-999',
        ])->assertCreated()->assertJsonPath('idempotent_replay', false);

        $e2 = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
            'idempotency_key' => 'idem-entry-999',
        ])->assertOk()->assertJsonPath('idempotent_replay', true);

        $sessionId = $e1->json('data.session.id');
        $this->assertSame($sessionId, $e2->json('data.session.id'));

        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update(['entered_at' => now()->subMinutes(80)]);

        // Cross-vendor isolation: Vendor B cannot view, estimate, pay, or exit Vendor A's session
        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-sessions/{$sessionId}")->assertForbidden();
        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-sessions/{$sessionId}/estimate")->assertForbidden();
        $this->withToken($this->ownerBToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit")->assertForbidden();
        $this->withToken($this->ownerBToken)->postJson('/api/v1/payments', ['parking_session_id' => $sessionId])->assertForbidden();

        // Driver B cannot view, estimate, pay, or view payment of Driver A
        $this->withToken($this->driverBToken)->getJson("/api/v1/parking-sessions/{$sessionId}")->assertForbidden();
        $this->withToken($this->driverBToken)->getJson("/api/v1/parking-sessions/{$sessionId}/estimate")->assertForbidden();
        $this->withToken($this->driverBToken)->postJson('/api/v1/payments', ['parking_session_id' => $sessionId])->assertForbidden();

        // Idempotent payment creation
        $p1 = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'idempotency_key' => 'idem-pay-999',
        ])->assertCreated();

        $p2 = $this->withToken($this->driverAToken)->postJson('/api/v1/payments', [
            'parking_session_id' => $sessionId,
            'idempotency_key' => 'idem-pay-999',
        ])->assertOk()->assertJsonPath('idempotent_replay', true);

        $this->assertSame($p1->json('data.payment.id'), $p2->json('data.payment.id'));
        $this->withToken($this->driverBToken)->getJson('/api/v1/payments/' . $p1->json('data.payment.id'))->assertForbidden();

        // Settle via signed webhook, then test idempotent exit
        $wh = [
            'event_id' => 'evt-idem-exit-1',
            'payment_reference' => $p1->json('data.payment.payment_reference'),
            'amount' => $p1->json('data.payment.amount'),
            'vendor_id' => $this->vendorA->id,
            'status' => 'paid',
        ];
        $this->postJson('/api/v1/webhooks/payments/sandbox', $wh, ['X-NusaPark-Signature' => $this->signWebhook($wh)])->assertOk();

        $ex1 = $this->withToken($this->ownerAToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit", [
            'exit_gate_id' => $this->exitGateA->id,
            'exit_idempotency_key' => 'idem-exit-999',
        ])->assertOk()->assertJsonPath('idempotent_replay', false);

        $ex2 = $this->withToken($this->ownerAToken)->postJson("/api/v1/parking-sessions/{$sessionId}/exit", [
            'exit_gate_id' => $this->exitGateA->id,
            'exit_idempotency_key' => 'idem-exit-999',
        ])->assertOk()->assertJsonPath('idempotent_replay', true);

        $this->assertSame($ex1->json('data.id'), $ex2->json('data.id'));
    }

    public function test_web_portals_render_real_database_sessions_payments_revenue_and_admin_transactions(): void
    {
        // Create active session + initiate & settle payment via DB services
        $entry = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-sessions/entry', [
            'location_id' => $this->locA->id,
            'entry_gate_id' => $this->entryGateA->id,
            'plate_number' => 'B 1234 XYZ',
        ])->assertCreated();

        $sessionId = $entry->json('data.session.id');
        $sessionCode = $entry->json('data.session.session_code');

        ParkingSession::withoutVendorScope()->whereKey($sessionId)->update(['entered_at' => now()->subMinutes(90)]);

        // Driver sees real active session on /active-parking & /payment
        $this->actingAs($this->driverA)
            ->get('/active-parking')
            ->assertOk()
            ->assertSee($sessionCode)
            ->assertSee('Mall Alpha Jakarta');

        $this->actingAs($this->driverA)
            ->get('/payment')
            ->assertOk()
            ->assertSee($sessionCode);

        // Driver initiates payment on /payment/process
        $proc = $this->actingAs($this->driverA)->postJson('/payment/process', [
            'type' => 'session',
            'reference' => $sessionCode,
            'method' => 'qris',
        ])->assertOk()->assertJsonPath('status', 'awaiting_payment');

        $trxRef = $proc->json('transaction.transaction_id');

        // Driver triggers sandbox webhook simulation on /payment/simulate
        $this->actingAs($this->driverA)->postJson('/payment/simulate', [
            'transaction_id' => $trxRef,
            'action' => 'pay',
        ])->assertOk()->assertJsonPath('status', 'successful');

        // Driver sees real record on /history, other driver does NOT
        $this->actingAs($this->driverA)
            ->get('/history')
            ->assertOk()
            ->assertSee($sessionCode);

        $this->actingAs($this->driverB)
            ->get('/history')
            ->assertOk()
            ->assertDontSee($sessionCode);

        // Driver can view & store reservation
        $this->actingAs($this->driverA)
            ->get('/reservations')
            ->assertOk()
            ->assertSee('Mall Alpha Jakarta');

        $this->actingAs($this->driverA)->post('/reservations', [
            'location_id' => $this->locA->id,
            'vehicle_id' => $this->vehicleA->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '11:00',
            'duration_hours' => 2,
        ])->assertRedirect('/reservations');

        $this->assertDatabaseHas('reservations', [
            'user_id' => $this->driverA->id,
            'location_id' => $this->locA->id,
        ]);

        // Vendor A sees session, transaction, and real revenue; Vendor B does NOT
        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/parking-sessions')
            ->assertOk()
            ->assertSee($sessionCode);

        $this->actingAs($this->vendorOwnerB)
            ->get('/vendor/parking-sessions')
            ->assertOk()
            ->assertDontSee($sessionCode);

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/transactions')
            ->assertOk()
            ->assertSee($trxRef);

        $this->actingAs($this->vendorOwnerB)
            ->get('/vendor/transactions')
            ->assertOk()
            ->assertDontSee($trxRef);

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/revenue')
            ->assertOk()
            ->assertSee('Mall Alpha Jakarta');

        // Super Admin sees platform-wide transactions
        $this->actingAs($this->superAdmin)
            ->get('/admin/transactions')
            ->assertOk()
            ->assertSee($trxRef)
            ->assertSee($sessionCode);
    }
}
