<?php

namespace Tests\Feature;

use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Enums\TransactionStatus;
use App\Models\AuditLog;
use App\Models\ExternalIntegration;
use App\Models\GateCommand;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase11ControlCenterApiTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected ParkingGate $gateA;

    protected User $superAdmin;

    protected User $techAdmin;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected User $driver;

    protected string $adminToken;

    protected string $techToken;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected string $driverToken;

    protected int $deviceAId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-cc-alpha',
            'name' => 'PT Alpha Control Center',
            'slug' => 'pt-alpha-cc',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-cc-beta',
            'name' => 'PT Beta Control Center',
            'slug' => 'pt-beta-cc',
            'city' => 'Bandung',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'CC-LOC-A',
            'name' => 'Alpha Tower Hub',
            'slug' => 'alpha-tower-hub',
            'address' => 'Jl. Sudirman 11',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $area = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-CC',
            'name' => 'Main Car Zone',
            'vehicle_type' => 'car',
            'total_slots' => 10,
            'status' => 'active',
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $area->id,
            'code' => 'GATE-CC-01',
            'name' => 'Entry Gate CC 01',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $rbac = app(RbacService::class);
        $tokens = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Super Admin CC',
            'email' => 'superadmin.cc@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Admin',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokens->issueToken($this->superAdmin, 'cc-admin', ['*'], 'desktop')['plain_text_token'];

        $this->techAdmin = User::create([
            'name' => 'Technical Admin CC',
            'email' => 'tech.cc@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Admin',
            'role' => 'Technical Admin',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->techAdmin, RoleRegistry::ROLE_TECHNICAL_ADMIN);
        $this->techToken = $tokens->issueToken($this->techAdmin, 'cc-tech', ['*'], 'desktop')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Vendor Owner A',
            'email' => 'owner.a.cc@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'cc-owner-a', ['*'], 'desktop', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Vendor Owner B',
            'email' => 'owner.b.cc@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'cc-owner-b', ['*'], 'desktop', null, $this->vendorB->id)['plain_text_token'];

        $this->driver = User::create([
            'name' => 'Driver CC',
            'email' => 'driver.cc@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver, RoleRegistry::ROLE_DRIVER);
        $this->driverToken = $tokens->issueToken($this->driver, 'cc-driver', ['*'], 'desktop')['plain_text_token'];

        $devReg = app(IoTDeviceManagementService::class)->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'device_code' => 'ESP32-CC-01',
            'device_name' => 'Entry ESP32 CC',
            'device_type' => 'esp32_controller',
        ]);
        $this->deviceAId = $devReg['device']->id;
        $this->gateA->update(['associated_device_id' => $this->deviceAId]);
    }

    public function test_01_driver_is_blocked_with_403_from_control_center_endpoints(): void
    {
        $this->withToken($this->driverToken)->getJson('/api/v1/control-center/overview')->assertStatus(403);
        $this->withToken($this->driverToken)->getJson('/api/v1/control-center/gates')->assertStatus(403);
        $this->withToken($this->driverToken)->getJson('/api/v1/control-center/network')->assertStatus(403);
        $this->withToken($this->driverToken)->getJson('/api/v1/control-center/integrations')->assertStatus(403);
        $this->withToken($this->driverToken)->getJson('/api/v1/control-center/api-monitor')->assertStatus(403);
    }

    public function test_02_overview_gates_device_commands_and_network_return_real_db_data(): void
    {
        Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TX-CC-001',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'user_id' => $this->driver->id,
            'gross_amount' => 15000,
            'platform_fee_amount' => 1500,
            'vendor_net_amount' => 13500,
            'currency' => 'IDR',
            'status' => TransactionStatus::Paid,
            'paid_at' => now(),
        ]);

        GateCommand::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'gate_id' => $this->gateA->id,
            'iot_device_id' => $this->deviceAId,
            'command_type' => GateCommandType::OpenGate->value,
            'status' => GateCommandStatus::Pending->value,
            'reason' => 'Diagnostic inspection',
            'issued_at' => now(),
            'expires_at' => now()->addMinute(),
        ]);

        $this->withToken($this->adminToken)
            ->getJson('/api/v1/control-center/overview')
            ->assertOk()
            ->assertJsonPath('data.kpis.total_locations', 1)
            ->assertJsonPath('data.kpis.total_gates', 1)
            ->assertJsonPath('data.kpis.total_devices', 1)
            ->assertJsonPath('data.kpis.transactions_today', 1)
            ->assertJsonPath('data.kpis.revenue_today', 15000)
            ->assertJsonPath('meta.refresh_mode', 'polling');

        $this->withToken($this->techToken)
            ->getJson('/api/v1/control-center/gates')
            ->assertOk()
            ->assertJsonPath('data.0.gate_code', 'GATE-CC-01')
            ->assertJsonPath('data.0.latest_command.command_type', 'OPEN_GATE')
            ->assertJsonPath('data.0.latest_command.status', 'pending');

        $this->withToken($this->techToken)
            ->getJson("/api/v1/control-center/devices/{$this->deviceAId}/commands")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($this->techToken)
            ->getJson('/api/v1/control-center/network')
            ->assertOk()
            ->assertJsonPath('data.server_status', 'online')
            ->assertJsonPath('data.router_adapters.0.adapter', 'mikrotik_routeros')
            ->assertJsonPath('data.router_adapters.0.configured', false);
    }

    public function test_03_cross_tenant_isolation_blocks_vendor_b_from_vendor_a_devices_and_integrations(): void
    {
        $this->withToken($this->ownerBToken)
            ->getJson("/api/v1/control-center/devices/{$this->deviceAId}/commands")
            ->assertStatus(403);

        $this->withToken($this->ownerBToken)
            ->getJson("/api/v1/control-center/remote-support/devices/{$this->deviceAId}")
            ->assertStatus(403);

        $this->withToken($this->ownerBToken)
            ->getJson('/api/v1/control-center/overview?vendor_id=' . $this->vendorA->id)
            ->assertStatus(403);
    }

    public function test_04_legacy_integration_stores_hashed_credentials_and_never_exposes_plaintext(): void
    {
        $res = $this->withToken($this->adminToken)->postJson('/api/v1/control-center/integrations', [
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'name' => 'SecureGate Legacy BMS',
            'provider_type' => 'legacy_bms',
            'adapter_type' => 'rest_api',
            'endpoint_url' => 'https://legacy-bms.example.local/api',
            'credential' => 'top-secret-legacy-key-999',
            'owner_authorized' => true,
            'status' => 'testing',
            'config_json' => [
                'sync_interval_minutes' => 10,
                'secret_token' => 'should-be-redacted',
            ],
        ])->assertCreated();

        $integrationId = (int) $res->json('data.id');
        $model = ExternalIntegration::withoutVendorScope()->findOrFail($integrationId);

        $this->assertNotEquals('top-secret-legacy-key-999', $model->credential_hash);
        $this->assertTrue(Hash::check('top-secret-legacy-key-999', $model->credential_hash));
        $this->assertEquals('[REDACTED]', $model->config_json['secret_token']);

        $list = $this->withToken($this->adminToken)->getJson('/api/v1/control-center/integrations')->assertOk();
        $json = json_encode($list->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('top-secret-legacy-key-999', $json);
        $this->assertStringNotContainsString('credential_hash', $json);
    }

    public function test_05_remote_support_notes_and_api_monitor_record_audit_trails(): void
    {
        $this->withToken($this->techToken)
            ->postJson("/api/v1/control-center/remote-support/devices/{$this->deviceAId}/notes", [
                'note' => 'Checked Wi-Fi RSSI antenna and verified gate relay continuity.',
                'resolution_status' => 'resolved',
            ])
            ->assertCreated()
            ->assertJsonPath('data.resolution_status', 'resolved');

        $this->withToken($this->techToken)
            ->getJson("/api/v1/control-center/remote-support/devices/{$this->deviceAId}")
            ->assertOk()
            ->assertJsonPath('data.security_policy.remote_shell_enabled', false)
            ->assertJsonPath('data.security_policy.remote_desktop_enabled', false)
            ->assertJsonCount(1, 'data.technician_notes');

        $this->assertTrue(AuditLog::withoutVendorScope()
            ->where('action', 'iot_device.technician_note_added')
            ->where('vendor_id', $this->vendorA->id)
            ->exists());

        $this->withToken($this->techToken)
            ->getJson('/api/v1/control-center/api-monitor')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
