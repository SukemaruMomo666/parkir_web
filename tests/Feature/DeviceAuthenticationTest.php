<?php

namespace Tests\Feature;

use App\Enums\DeviceOperationalStatus;
use App\Models\AuditLog;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingGate;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\DeviceAuthService;
use App\Services\Auth\RbacService;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeviceAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingGate $gateA;

    protected ParkingGate $gateB;

    protected IoTDevice $deviceA;

    protected User $vendorOwnerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->vendorA = Vendor::create(['code' => 'vdr-dev-a', 'name' => 'Vendor Dev A', 'slug' => 'vendor-dev-a']);
        $this->vendorB = Vendor::create(['code' => 'vdr-dev-b', 'name' => 'Vendor Dev B', 'slug' => 'vendor-dev-b']);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-DEV-A',
            'name' => 'Loc Dev A',
            'slug' => 'loc-dev-a',
            'address' => 'Jl. Dev A',
            'city' => 'Jakarta',
        ]);
        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-DEV-B',
            'name' => 'Loc Dev B',
            'slug' => 'loc-dev-b',
            'address' => 'Jl. Dev B',
            'city' => 'Bandung',
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'GATE-DEV-A',
            'name' => 'Gate Dev A',
        ]);
        $this->gateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'GATE-DEV-B',
            'name' => 'Gate Dev B',
        ]);

        $this->deviceA = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'device_code' => 'ESP32S3-A01',
            'device_name' => 'Entry CAM OV5640',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-ESP32-A01',
            'operational_status' => DeviceOperationalStatus::Active,
        ]);

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Dev A',
            'email' => 'owner.deva@vendor.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        app(RbacService::class)->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
    }

    public function test_device_authentication_heartbeat_event_and_cross_vendor_prevention(): void
    {
        $issued = app(DeviceAuthService::class)->registerCredential($this->deviceA);
        $identifier = $issued['credential']->identifier;
        $secret = $issued['plaintext'];

        // Secret is stored hashed, never plaintext
        $this->assertNotEquals($secret, $issued['credential']->secret_hash);
        $this->assertEquals(hash('sha256', $secret), $issued['credential']->secret_hash);

        // Missing headers -> 401
        $this->postJson('/api/v1/iot/heartbeat', ['rssi' => -55])->assertStatus(401);

        // Credentials in URL query params -> 400
        $this->postJson("/api/v1/iot/heartbeat?secret={$secret}")->assertStatus(400);

        // Valid device headers -> 200 heartbeat & 201 gate event
        $this->withHeaders([
            'X-Device-Id' => $identifier,
            'X-Device-Secret' => $secret,
        ])->postJson('/api/v1/iot/heartbeat', [
            'cpu_temp' => 47.2,
            'rssi' => -58,
            'sensor_state' => 'clear',
        ])->assertStatus(200);

        $this->withHeaders([
            'X-Device-Id' => $identifier,
            'X-Device-Secret' => $secret,
        ])->postJson('/api/v1/iot/events', [
            'gate_id' => $this->gateA->id,
            'event_type' => 'anpr_detected',
            'plate_number' => 'B 1234 XYZ',
            'confidence_score' => 97.5,
        ])->assertStatus(201);

        // Authenticated Device A attempting to spoof Vendor B's gate or location is blocked (403)
        $this->withHeaders([
            'X-Device-Id' => $identifier,
            'X-Device-Secret' => $secret,
        ])->postJson('/api/v1/iot/events', [
            'gate_id' => $this->gateB->id,
            'event_type' => 'anpr_detected',
        ])->assertStatus(403);

        $this->withHeaders([
            'X-Device-Id' => $identifier,
            'X-Device-Secret' => $secret,
        ])->postJson('/api/v1/iot/events', [
            'location_id' => $this->locB->id,
            'event_type' => 'anpr_detected',
        ])->assertStatus(403);

        $this->assertTrue(DeviceLog::withoutVendorScope()->where('iot_device_id', $this->deviceA->id)->exists());
    }

    public function test_device_credential_rotation_revocation_and_decommissioned_device_blocking(): void
    {
        $issued = app(DeviceAuthService::class)->registerCredential($this->deviceA);
        $oldId = $issued['credential']->identifier;
        $oldSecret = $issued['plaintext'];

        $ownerToken = app(ApiTokenService::class)->issueToken(
            user: $this->vendorOwnerA,
            name: 'owner-token',
            vendorId: $this->vendorA->id
        )['plain_text_token'];

        // Rotate credential via Vendor API
        $rotateRes = $this->withToken($ownerToken)
            ->postJson("/api/v1/vendor/iot-devices/{$this->deviceA->id}/credentials/rotate");
        $rotateRes->assertStatus(200);

        $newId = $rotateRes->json('data.identifier');
        $newSecret = $rotateRes->json('data.secret_plaintext');
        $newCredId = $rotateRes->json('data.credential_id');

        // Old credential immediately rejected (401)
        $this->withHeaders(['X-Device-Id' => $oldId, 'X-Device-Secret' => $oldSecret])
            ->postJson('/api/v1/iot/heartbeat')
            ->assertStatus(401);

        // New credential accepted (200)
        $this->withHeaders(['X-Device-Id' => $newId, 'X-Device-Secret' => $newSecret])
            ->postJson('/api/v1/iot/heartbeat')
            ->assertStatus(200);

        // Decommissioned device blocked even with valid credential (401)
        $this->deviceA->update(['operational_status' => DeviceOperationalStatus::Decommissioned]);
        $this->withHeaders(['X-Device-Id' => $newId, 'X-Device-Secret' => $newSecret])
            ->postJson('/api/v1/iot/heartbeat')
            ->assertStatus(401);

        $this->deviceA->update(['operational_status' => DeviceOperationalStatus::Active]);

        // Revoke credential via Vendor API -> immediately blocked (401)
        $this->withToken($ownerToken)
            ->postJson("/api/v1/vendor/iot-devices/{$this->deviceA->id}/credentials/{$newCredId}/revoke")
            ->assertStatus(200);

        $this->withHeaders(['X-Device-Id' => $newId, 'X-Device-Secret' => $newSecret])
            ->postJson('/api/v1/iot/heartbeat')
            ->assertStatus(401);

        // Verify audit trail recorded without plaintext secret leakage
        $logsJson = json_encode(AuditLog::withoutVendorScope()->get()->toArray());
        $this->assertStringContainsString('device.credential_rotated', $logsJson);
        $this->assertStringContainsString('device.credential_revoked', $logsJson);
        $this->assertStringNotContainsString($newSecret, $logsJson);
        $this->assertStringNotContainsString($oldSecret, $logsJson);
    }
}
