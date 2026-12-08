<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Models\AuditLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\PersonalAccessToken;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Phase3SecurityAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingGate $gateA;

    protected ParkingGate $gateB;

    protected IoTDevice $deviceA;

    protected IoTDevice $deviceB;

    protected Transaction $trxA;

    protected Transaction $trxB;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $parkingOperatorA;

    protected User $financeStaffA;

    protected User $driverA;

    protected User $driverB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->vendorA = Vendor::create(['code' => 'vdr-a', 'name' => 'Vendor A', 'slug' => 'vendor-a']);
        $this->vendorB = Vendor::create(['code' => 'vdr-b', 'name' => 'Vendor B', 'slug' => 'vendor-b']);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-A',
            'name' => 'Location A',
            'slug' => 'location-a',
            'address' => 'Jl. A',
            'city' => 'Jakarta',
            'status' => 'operational',
        ]);
        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-B',
            'name' => 'Location B',
            'slug' => 'location-b',
            'address' => 'Jl. B',
            'city' => 'Bandung',
            'status' => 'operational',
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'GATE-A',
            'name' => 'Gate A',
        ]);
        $this->gateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'GATE-B',
            'name' => 'Gate B',
        ]);

        $this->deviceA = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'device_code' => 'DEV-A',
            'device_name' => 'ESP32 A',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-DEV-A',
        ]);
        $this->deviceB = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'gate_id' => $this->gateB->id,
            'device_code' => 'DEV-B',
            'device_name' => 'ESP32 B',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-DEV-B',
        ]);

        $this->trxA = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TRX-A-001',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gross_amount' => 15000,
            'status' => TransactionStatus::Pending,
        ]);
        $this->trxB = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TRX-B-001',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'gross_amount' => 25000,
            'status' => TransactionStatus::Pending,
        ]);

        $rbac = app(RbacService::class);

        $this->superAdmin = User::create([
            'name' => 'Root Super Admin',
            'email' => 'root@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);

        $this->vendorOwnerA = User::create([
            'name' => 'Owner A',
            'email' => 'owner.a@vendor.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);

        $this->parkingOperatorA = User::create([
            'name' => 'Operator A',
            'email' => 'operator.a@vendor.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Parking Operator',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->parkingOperatorA, RoleRegistry::ROLE_PARKING_OPERATOR);

        $this->financeStaffA = User::create([
            'name' => 'Finance A',
            'email' => 'finance.a@vendor.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Finance Staff',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->financeStaffA, RoleRegistry::ROLE_FINANCE_STAFF);

        $this->driverA = User::create([
            'name' => 'Driver A',
            'email' => 'driver.a@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverA, RoleRegistry::ROLE_DRIVER);

        $this->driverB = User::create([
            'name' => 'Driver B',
            'email' => 'driver.b@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverB, RoleRegistry::ROLE_DRIVER);
    }

    protected function apiTokenFor(User $user, array $abilities = ['*'], ?int $vendorId = null): string
    {
        return app(ApiTokenService::class)->issueToken(
            user: $user,
            name: 'test-suite',
            abilities: $abilities,
            clientType: 'flutter',
            vendorId: $vendorId ?? $user->resolvedVendorId()
        )['plain_text_token'];
    }

    public function test_super_admin_has_global_access_across_all_vendors(): void
    {
        $token = $this->apiTokenFor($this->superAdmin);

        $vendorsRes = $this->withToken($token)->getJson('/api/v1/admin/vendors');
        $vendorsRes->assertStatus(200);
        $this->assertCount(2, $vendorsRes->json('data'));

        // Super Admin can inspect IoT devices and open gates across Vendor A and Vendor B
        $this->withToken($token)->getJson("/api/v1/vendor/iot-devices/{$this->deviceB->id}")->assertStatus(200);
        $this->withToken($token)->postJson("/api/v1/vendor/gates/{$this->gateB->id}/open", [
            'reason' => 'Platform diagnostic check',
        ])->assertStatus(200);
    }

    public function test_vendor_isolation_and_cross_vendor_direct_resource_id_prevention(): void
    {
        $tokenA = $this->apiTokenFor($this->vendorOwnerA);

        // Vendor A sees only Location A
        $locRes = $this->withToken($tokenA)->getJson('/api/v1/vendor/locations');
        $locRes->assertStatus(200);
        $this->assertEquals(['LOC-A'], collect($locRes->json('data'))->pluck('code')->all());

        // Direct ID access to Vendor B's IoT device, gate, and transaction are denied (404 via VendorScope)
        $this->withToken($tokenA)->getJson("/api/v1/vendor/iot-devices/{$this->deviceB->id}")->assertStatus(404);
        $this->withToken($tokenA)->postJson("/api/v1/vendor/gates/{$this->gateB->id}/open", [
            'reason' => 'Cross vendor attempt',
        ])->assertStatus(404);
        $this->withToken($tokenA)->postJson("/api/v1/vendor/transactions/{$this->trxB->id}/reconcile", [
            'status' => 'paid',
        ])->assertStatus(404);

        // Spoofing X-Vendor-Id header to Vendor B is rejected with 403
        $this->withToken($tokenA)
            ->withHeaders(['X-Vendor-Id' => (string) $this->vendorB->id])
            ->getJson('/api/v1/vendor/locations')
            ->assertStatus(403);
    }

    public function test_parking_operator_and_finance_staff_granular_permission_restrictions(): void
    {
        $opToken = $this->apiTokenFor($this->parkingOperatorA);
        $finToken = $this->apiTokenFor($this->financeStaffA);

        // Parking Operator CAN open own vendor gate & inspect own IoT devices
        $this->withToken($opToken)
            ->postJson("/api/v1/vendor/gates/{$this->gateA->id}/open", ['reason' => 'Vehicle ticket lost'])
            ->assertStatus(200);
        $this->withToken($opToken)->getJson("/api/v1/vendor/iot-devices/{$this->deviceA->id}")->assertStatus(200);

        // Parking Operator CANNOT access transactions, reconcile finance, create locations, or access admin
        $this->withToken($opToken)->getJson('/api/v1/vendor/transactions')->assertStatus(403);
        $this->withToken($opToken)->postJson("/api/v1/vendor/transactions/{$this->trxA->id}/reconcile", ['status' => 'paid'])->assertStatus(403);
        $this->withToken($opToken)->postJson('/api/v1/vendor/locations', [
            'code' => 'LOC-NEW', 'name' => 'New', 'slug' => 'new', 'address' => 'Jl. X', 'city' => 'JKT',
        ])->assertStatus(403);
        $this->withToken($opToken)->getJson('/api/v1/admin/vendors')->assertStatus(403);

        // Finance Staff CAN view and reconcile own vendor transactions
        $finTrxRes = $this->withToken($finToken)->getJson('/api/v1/vendor/transactions');
        $finTrxRes->assertStatus(200);
        $this->assertEquals(['TRX-A-001'], collect($finTrxRes->json('data'))->pluck('transaction_reference')->all());

        $this->withToken($finToken)->postJson("/api/v1/vendor/transactions/{$this->trxA->id}/reconcile", [
            'status' => 'paid',
            'notes' => 'Settled via bank statement',
        ])->assertStatus(200);

        // Finance Staff CANNOT open gates, manage IoT devices, or access Vendor B
        $this->withToken($finToken)->postJson("/api/v1/vendor/gates/{$this->gateA->id}/open", ['reason' => 'Finance test'])->assertStatus(403);
        $this->withToken($finToken)->getJson('/api/v1/vendor/iot-devices')->assertStatus(403);
    }

    public function test_driver_data_isolation_across_sessions_and_blocking_vendor_admin_routes(): void
    {
        $rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'name' => 'Rate A',
            'base_fee' => 8000,
        ]);

        $sessionA = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-DRVA-1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'user_id' => $this->driverA->id,
            'parking_rate_id' => $rateA->id,
            'plate_number' => 'B 1111 AAA',
            'entered_at' => now(),
            'rate_snapshot_json' => $rateA->toSnapshot(),
        ]);

        $sessionB = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-DRVB-1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'user_id' => $this->driverB->id,
            'parking_rate_id' => $rateA->id,
            'plate_number' => 'B 2222 BBB',
            'entered_at' => now(),
            'rate_snapshot_json' => $rateA->toSnapshot(),
        ]);

        $driverToken = $this->apiTokenFor($this->driverA);

        $listRes = $this->withToken($driverToken)->getJson('/api/v1/driver/sessions');
        $listRes->assertStatus(200);
        $this->assertEquals(['SES-DRVA-1'], collect($listRes->json('data'))->pluck('session_code')->all());

        $this->withToken($driverToken)->getJson("/api/v1/driver/sessions/{$sessionA->id}")->assertStatus(200);
        $this->withToken($driverToken)->getJson("/api/v1/driver/sessions/{$sessionB->id}")->assertStatus(403);
        $this->withToken($driverToken)->getJson('/api/v1/vendor/locations')->assertStatus(403);
        $this->withToken($driverToken)->getJson('/api/v1/admin/vendors')->assertStatus(403);
    }

    public function test_api_token_lifecycle_abilities_expiry_rotation_and_revocation(): void
    {
        // Login via /api/v1/auth/login with explicit abilities & client metadata
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'login' => $this->vendorOwnerA->email,
            'password' => 'password123',
            'client_type' => 'desktop',
            'device_name' => 'Tauri Gateway JKT-01',
            'abilities' => ['vendor:read', 'gate:open'],
        ]);

        $loginRes->assertStatus(200)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.active_vendor_id', $this->vendorA->id);

        $plainToken = $loginRes->json('data.token');
        [$tokenId, $rawSecret] = explode('|', $plainToken, 2);

        $stored = PersonalAccessToken::findOrFail((int) $tokenId);
        // Never stored in plaintext
        $this->assertNotEquals($rawSecret, $stored->token);
        $this->assertEquals(hash('sha256', $rawSecret), $stored->token);

        // /api/v1/auth/me returns roles & effective permissions
        $this->withToken($plainToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('data.user.roles.0', RoleRegistry::ROLE_VENDOR_OWNER);

        // Check ability middleware enforcement
        Route::middleware(['auth.api', 'ability:special:admin'])->get('/_test/ability-only', fn () => ['ok' => true]);
        $this->withToken($plainToken)->getJson('/_test/ability-only')->assertStatus(403);

        // Token rotation via /api/v1/auth/refresh invalidates old token & issues new one
        $refreshRes = $this->withToken($plainToken)->postJson('/api/v1/auth/refresh');
        $refreshRes->assertStatus(200);
        $rotatedToken = $refreshRes->json('data.token');
        $this->assertNotEquals($plainToken, $rotatedToken);

        $this->withToken($plainToken)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($rotatedToken)->getJson('/api/v1/auth/me')->assertStatus(200);

        // List active tokens & revoke specific token
        $tokensRes = $this->withToken($rotatedToken)->getJson('/api/v1/auth/tokens');
        $tokensRes->assertStatus(200);
        $newTokenId = $tokensRes->json('data.0.id');

        $this->withToken($rotatedToken)->deleteJson("/api/v1/auth/tokens/{$newTokenId}")->assertStatus(200);
        $this->withToken($rotatedToken)->getJson('/api/v1/auth/me')->assertStatus(401);

        // Expired token rejected with 401
        $expired = app(ApiTokenService::class)->issueToken(
            user: $this->driverA,
            name: 'expired-token',
            ttlMinutes: 1
        );
        $expired['access_token']->update(['expires_at' => now()->subMinute()]);
        $this->withToken($expired['plain_text_token'])->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_inactive_and_suspended_accounts_are_blocked_on_web_api_and_existing_tokens(): void
    {
        $inactive = User::create([
            'name' => 'Inactive Staff',
            'email' => 'inactive@vendor.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Parking Operator',
            'primary_vendor_id' => $this->vendorA->id,
            'status' => 'Inactive',
        ]);

        // Blocked on web login
        $this->post('/login', [
            'login' => 'inactive@vendor.id',
            'password' => 'password123',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        // Blocked on API login
        $this->postJson('/api/v1/auth/login', [
            'login' => 'inactive@vendor.id',
            'password' => 'password123',
        ])->assertStatus(403);

        // Active user gets token, then becomes Inactive -> existing token immediately rejected (403)
        $token = $this->apiTokenFor($this->driverA);
        $this->driverA->update(['status' => 'Inactive']);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(403);
        $this->assertFalse($this->driverA->fresh()->hasPermission('view_own_sessions'));
    }

    public function test_web_password_reset_email_verification_and_multi_vendor_context_switching(): void
    {
        // 1. Forgot password creates hashed token
        $this->post('/forgot-password', ['email' => $this->driverA->email])
            ->assertSessionHas('success');

        $resetRow = DB::table('password_reset_tokens')->where('email', $this->driverA->email)->first();
        $this->assertNotNull($resetRow);

        // 2. Signed email verification marks email_verified_at
        $unverified = User::create([
            'name' => 'Unverified User',
            'email' => 'verify@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $signedUrl = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $unverified->id,
            'hash' => sha1($unverified->email),
        ]);
        $this->actingAs($unverified)->get($signedUrl)->assertRedirect('/dashboard');
        $this->assertNotNull($unverified->fresh()->email_verified_at);

        // 3. Multi-vendor context switch allowed for authorized vendor, 403 for unauthorized vendor
        $this->actingAs($this->vendorOwnerA)
            ->postJson('/context/vendor', ['vendor_id' => $this->vendorA->id])
            ->assertStatus(200)
            ->assertJsonPath('active_vendor_id', $this->vendorA->id);

        $this->actingAs($this->vendorOwnerA)
            ->postJson('/context/vendor', ['vendor_id' => $this->vendorB->id])
            ->assertStatus(403);
    }

    public function test_audit_logs_record_sensitive_actions_without_leaking_secrets(): void
    {
        // Failed login + successful login + logout + gate open + transaction reconcile + permission sync
        $this->postJson('/api/v1/auth/login', [
            'login' => $this->parkingOperatorA->email,
            'password' => 'wrong-secret-password',
        ])->assertStatus(401);

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => $this->parkingOperatorA->email,
            'password' => 'password123',
        ])->assertStatus(200);
        $opToken = $login->json('data.token');

        $this->withToken($opToken)->postJson("/api/v1/vendor/gates/{$this->gateA->id}/open", [
            'reason' => 'Audit test open',
        ])->assertStatus(200);

        $this->withToken($opToken)->postJson('/api/v1/auth/logout')->assertStatus(200);

        $finToken = $this->apiTokenFor($this->financeStaffA);
        $this->withToken($finToken)->postJson("/api/v1/vendor/transactions/{$this->trxA->id}/reconcile", [
            'status' => 'paid',
        ])->assertStatus(200);

        $role = Role::where('slug', RoleRegistry::ROLE_PARKING_OPERATOR)->firstOrFail();
        app(RbacService::class)->syncRolePermissions($role, RoleRegistry::permissionsForRole(RoleRegistry::ROLE_PARKING_OPERATOR), $this->superAdmin);

        $actions = AuditLog::withoutVendorScope()->pluck('action')->all();
        $this->assertContains('auth.api_login_failed', $actions);
        $this->assertContains('auth.api_login_success', $actions);
        $this->assertContains('gate.command.open', $actions);
        $this->assertContains('auth.api_logout', $actions);
        $this->assertContains('transaction.status_changed', $actions);
        $this->assertContains('rbac.permissions_updated', $actions);

        $serializedLogs = json_encode(AuditLog::withoutVendorScope()->get()->toArray());
        $this->assertStringNotContainsString('password123', $serializedLogs);
        $this->assertStringNotContainsString('wrong-secret-password', $serializedLogs);
        $this->assertStringNotContainsString($opToken, $serializedLogs);
    }
}
