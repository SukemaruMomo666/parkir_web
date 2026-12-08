<?php

namespace Tests\Feature;

use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Tenancy\TenantGuardService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected User $vendorUserA;

    protected User $vendorUserB;

    protected User $superAdmin;

    protected User $driverA;

    protected User $driverB;

    protected Location $locationA;

    protected Location $locationB;

    protected ParkingGate $gateA;

    protected ParkingGate $gateB;

    protected IoTDevice $deviceA;

    protected IoTDevice $deviceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha',
            'name' => 'PT Alpha Parking',
            'slug' => 'pt-alpha-parking',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta',
            'name' => 'PT Beta Parking',
            'slug' => 'pt-beta-parking',
        ]);

        $this->vendorUserA = User::create([
            'name' => 'Admin Alpha',
            'email' => 'alpha@vendor.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Tenant Administrator',
            'primary_vendor_id' => $this->vendorA->id,
            'status' => 'Active',
        ]);
        $this->vendorUserA->vendors()->attach($this->vendorA->id, [
            'role_slug' => 'tenant_admin',
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->vendorUserB = User::create([
            'name' => 'Admin Beta',
            'email' => 'beta@vendor.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Tenant Administrator',
            'primary_vendor_id' => $this->vendorB->id,
            'status' => 'Active',
        ]);
        $this->vendorUserB->vendors()->attach($this->vendorB->id, [
            'role_slug' => 'tenant_admin',
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Global Super Admin',
            'email' => 'root@nusapark.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);

        $this->driverA = User::create([
            'name' => 'Driver Alpha',
            'email' => 'driver.a@nusapark.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);

        $this->driverB = User::create([
            'name' => 'Driver Beta',
            'email' => 'driver.b@nusapark.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);

        $this->locationA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-A1',
            'name' => 'Alpha Mall',
            'slug' => 'alpha-mall',
            'address' => 'Jl. Alpha 1',
            'city' => 'Jakarta',
            'status' => 'operational',
        ]);

        $this->locationB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-B1',
            'name' => 'Beta Mall',
            'slug' => 'beta-mall',
            'address' => 'Jl. Beta 1',
            'city' => 'Bandung',
            'status' => 'operational',
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locationA->id,
            'code' => 'GATE-A1',
            'name' => 'Alpha Entry',
        ]);

        $this->gateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'code' => 'GATE-B1',
            'name' => 'Beta Entry',
        ]);

        $this->deviceA = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locationA->id,
            'gate_id' => $this->gateA->id,
            'device_code' => 'DEV-A1',
            'device_name' => 'Alpha ESP32',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-A1',
        ]);

        $this->deviceB = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'gate_id' => $this->gateB->id,
            'device_code' => 'DEV-B1',
            'device_name' => 'Beta ESP32',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-B1',
        ]);

        // Register isolated in-memory test endpoints protected by auth + tenant middleware
        Route::middleware(['auth', 'tenant'])->group(function () {
            Route::get('/_test/tenancy/locations', function () {
                return response()->json([
                    'vendor_ids' => Location::query()->pluck('vendor_id')->unique()->values()->all(),
                    'codes' => Location::query()->pluck('code')->values()->all(),
                ]);
            });

            Route::post('/_test/tenancy/devices/{id}/ping', function (Request $request, int $id) {
                $device = IoTDevice::query()->find($id);
                if (! $device) {
                    return response()->json(['message' => 'Not found'], 404);
                }

                if ($request->user()->cannot('update', $device)) {
                    return response()->json(['message' => 'Forbidden'], 403);
                }

                return response()->json(['device_code' => $device->device_code]);
            });
        });
    }

    public function test_vendor_a_only_sees_own_data_and_cannot_access_or_tamper_vendor_b(): void
    {
        $response = $this->actingAs($this->vendorUserA)->getJson('/_test/tenancy/locations');

        $response->assertStatus(200)
            ->assertJson([
                'vendor_ids' => [$this->vendorA->id],
                'codes' => ['LOC-A1'],
            ]);

        // Attempting to spoof X-Vendor-Id header to Vendor B must be rejected with 403
        $spoofHeader = $this->actingAs($this->vendorUserA)
            ->withHeaders(['X-Vendor-Id' => (string) $this->vendorB->id])
            ->getJson('/_test/tenancy/locations');

        $spoofHeader->assertStatus(403);

        // Flush sticky test headers before testing scoped device access
        $this->flushHeaders();

        // Attempting to access Vendor B's IoT device is blocked by TenantScope (404) and Policy (false)
        $pingOther = $this->actingAs($this->vendorUserA)
            ->postJson("/_test/tenancy/devices/{$this->deviceB->id}/ping");

        $pingOther->assertStatus(404);
        $this->assertFalse($this->vendorUserA->can('view', $this->deviceB));
        $this->assertFalse($this->vendorUserA->can('update', $this->deviceB));
        $this->assertFalse($this->vendorUserA->can('control', $this->gateB));
        $this->assertFalse($this->vendorUserA->can('view', $this->locationB));
        $this->assertTrue($this->vendorUserA->can('view', $this->deviceA));
        $this->assertTrue($this->vendorUserA->can('control', $this->gateA));
    }

    public function test_vendor_cannot_access_transactions_or_sessions_of_another_vendor(): void
    {
        $rateB = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'name' => 'Rate B',
            'base_fee' => 10000,
        ]);

        $sessionB = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-B-001',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'user_id' => $this->driverA->id,
            'parking_rate_id' => $rateB->id,
            'plate_number' => 'B 1111 DRV',
            'entered_at' => now(),
            'rate_snapshot_json' => $rateB->toSnapshot(),
            'total_fee' => 10000,
        ]);

        $trxB = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TRX-B-001',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'user_id' => $this->driverA->id,
            'parking_session_id' => $sessionB->id,
            'gross_amount' => 10000,
        ]);

        $this->assertFalse($this->vendorUserA->can('view', $sessionB));
        $this->assertFalse($this->vendorUserA->can('update', $sessionB));
        $this->assertFalse($this->vendorUserA->can('view', $trxB));
        $this->assertFalse($this->vendorUserA->can('reconcile', $trxB));

        app(TenantContext::class)->reset()->setVendorId($this->vendorA->id);
        $this->assertNull(Transaction::query()->find($trxB->id));
        $this->assertNull(ParkingSession::query()->find($sessionB->id));
    }

    public function test_global_super_admin_can_access_all_vendors_and_resources(): void
    {
        $response = $this->actingAs($this->superAdmin)->getJson('/_test/tenancy/locations');

        $response->assertStatus(200);
        $codes = $response->json('codes');
        $this->assertContains('LOC-A1', $codes);
        $this->assertContains('LOC-B1', $codes);

        $this->assertTrue($this->superAdmin->can('view', $this->vendorA));
        $this->assertTrue($this->superAdmin->can('view', $this->vendorB));
        $this->assertTrue($this->superAdmin->can('update', $this->deviceA));
        $this->assertTrue($this->superAdmin->can('update', $this->deviceB));
        $this->assertTrue($this->superAdmin->can('control', $this->gateA));
        $this->assertTrue($this->superAdmin->can('control', $this->gateB));
    }

    public function test_driver_can_park_across_vendors_but_is_isolated_from_other_drivers_and_vendor_ops(): void
    {
        $rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locationA->id,
            'name' => 'Rate A',
            'base_fee' => 8000,
        ]);

        $rateB = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'name' => 'Rate B',
            'base_fee' => 10000,
        ]);

        $vehicleA = Vehicle::create([
            'user_id' => $this->driverA->id,
            'plate_number' => 'B 1000 AAA',
            'type' => 'car',
            'is_default' => true,
        ]);

        $vehicleB = Vehicle::create([
            'user_id' => $this->driverB->id,
            'plate_number' => 'B 2000 BBB',
            'type' => 'car',
            'is_default' => true,
        ]);

        $sessionInVendorA = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-DRV-A1',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locationA->id,
            'user_id' => $this->driverA->id,
            'vehicle_id' => $vehicleA->id,
            'parking_rate_id' => $rateA->id,
            'plate_number' => $vehicleA->plate_number,
            'entered_at' => now(),
            'rate_snapshot_json' => $rateA->toSnapshot(),
        ]);

        $sessionInVendorB = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-DRV-B1',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'user_id' => $this->driverA->id,
            'vehicle_id' => $vehicleA->id,
            'parking_rate_id' => $rateB->id,
            'plate_number' => $vehicleA->plate_number,
            'entered_at' => now(),
            'rate_snapshot_json' => $rateB->toSnapshot(),
        ]);

        $otherDriverSession = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-DRV-OTHER',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locationA->id,
            'user_id' => $this->driverB->id,
            'vehicle_id' => $vehicleB->id,
            'parking_rate_id' => $rateA->id,
            'plate_number' => $vehicleB->plate_number,
            'entered_at' => now(),
            'rate_snapshot_json' => $rateA->toSnapshot(),
        ]);

        $reservationA = Reservation::withoutVendorScope()->create([
            'reservation_code' => 'RSV-DRV-A1',
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locationB->id,
            'user_id' => $this->driverA->id,
            'vehicle_id' => $vehicleA->id,
            'plate_number' => $vehicleA->plate_number,
            'scheduled_start_at' => now()->addHour(),
            'scheduled_end_at' => now()->addHours(2),
            'total_amount' => 15000,
        ]);

        Notification::withoutVendorScope()->create([
            'user_id' => $this->driverA->id,
            'portal_scope' => 'driver',
            'category' => 'session',
            'title' => 'Active Session',
            'message' => 'Parked at Alpha Mall',
        ]);

        // Driver A can access public operational locations & their own cross-vendor sessions/reservations
        $this->assertTrue($this->driverA->can('view', $this->locationA));
        $this->assertTrue($this->driverA->can('view', $this->locationB));
        $this->assertTrue($this->driverA->can('view', $sessionInVendorA));
        $this->assertTrue($this->driverA->can('view', $sessionInVendorB));
        $this->assertTrue($this->driverA->can('view', $reservationA));
        $this->assertTrue($this->driverA->can('view', $vehicleA));

        // Driver A cannot access Driver B's vehicle/session OR any vendor internal/IoT/gate controls
        $this->assertFalse($this->driverA->can('view', $vehicleB));
        $this->assertFalse($this->driverA->can('view', $otherDriverSession));
        $this->assertFalse($this->driverA->can('view', $this->vendorA));
        $this->assertFalse($this->driverA->can('update', $this->locationA));
        $this->assertFalse($this->driverA->can('view', $this->deviceA));
        $this->assertFalse($this->driverA->can('control', $this->gateA));

        // Driver scoped queries return only Driver A's records across vendors
        $this->assertCount(2, ParkingSession::ownedByDriver($this->driverA)->get());
        $this->assertCount(1, Notification::forDriver($this->driverA)->get());

        // Driver trying to spoof X-Vendor-Id header on tenant middleware gets 403
        $spoof = $this->actingAs($this->driverA)
            ->withHeaders(['X-Vendor-Id' => (string) $this->vendorA->id])
            ->getJson('/_test/tenancy/locations');
        $spoof->assertStatus(403);
    }

    public function test_tenant_guard_service_blocks_unauthorized_vendor_resolution(): void
    {
        $guard = app(TenantGuardService::class);

        $this->assertEquals(
            $this->vendorA->id,
            $guard->resolveAuthorizedVendorId($this->vendorUserA)
        );

        $this->expectException(AuthorizationException::class);
        $guard->resolveAuthorizedVendorId($this->vendorUserA, $this->vendorB->id);
    }
}
