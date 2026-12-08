<?php

namespace Tests\Feature;

use App\Enums\ParkingSessionStatus;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingRateHistory;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingRateManagementService;
use App\Services\Parking\ParkingSlotManagementService;
use App\Support\Auth\RoleRegistry;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase4ParkingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingArea $areaA;

    protected ParkingArea $areaB;

    protected ParkingSlot $slotA1;

    protected ParkingSlot $slotB1;

    protected ParkingGate $gateA;

    protected ParkingGate $gateB;

    protected IoTDevice $deviceA;

    protected IoTDevice $deviceB;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected User $financeStaffA;

    protected User $driverA;

    protected string $adminToken;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected string $financeAToken;

    protected string $driverToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha',
            'name' => 'PT Alpha Parking Nusantara',
            'slug' => 'pt-alpha-parking',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta',
            'name' => 'PT Beta Metro Parkir',
            'slug' => 'pt-beta-metro',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-ALP-01',
            'name' => 'Alpha Tower Parking',
            'slug' => 'alpha-tower-parking',
            'description' => 'Primary office parking complex.',
            'address' => 'Jl. Sudirman Kav 1',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'postal_code' => '12190',
            'latitude' => -6.2244000,
            'longitude' => 106.8097000,
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-BET-01',
            'name' => 'Beta Mall Parking',
            'slug' => 'beta-mall-parking',
            'address' => 'Jl. Dago No. 10',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.8895000,
            'longitude' => 107.6100000,
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-A-B1',
            'name' => 'Basement 1 Car',
            'vehicle_category' => 'car',
            'floor_label' => 'Basement 1',
            'zone_type' => 'Basement',
            'capacity' => 10,
            'status' => 'active',
        ]);

        $this->areaB = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'AREA-B-L1',
            'name' => 'Level 1 EV',
            'vehicle_category' => 'ev',
            'floor_label' => 'Level 1',
            'zone_type' => 'EV Charging Zone',
            'capacity' => 10,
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

        $this->slotB1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'parking_area_id' => $this->areaB->id,
            'slot_code' => 'B-01',
            'slot_number' => '01',
            'vehicle_type' => 'ev',
            'occupancy_status' => 'available',
            'is_active' => true,
            'is_reservable' => true,
        ]);

        $this->gateA = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'code' => 'IN-A1',
            'name' => 'Alpha Entry 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->gateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'parking_area_id' => $this->areaB->id,
            'code' => 'IN-B1',
            'name' => 'Beta Entry 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'offline',
        ]);

        $this->deviceA = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'device_code' => 'ESP-ALP-01',
            'device_name' => 'ESP32 Gate Alpha',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-ALP-001',
        ]);

        $this->deviceB = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'device_code' => 'ESP-BET-01',
            'device_name' => 'ESP32 Gate Beta',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-BET-001',
        ]);

        $rbac = app(RbacService::class);
        $tokens = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Platform Root Admin',
            'email' => 'admin.p4@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokens->issueToken($this->superAdmin, 'Admin Test')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Alpha',
            'email' => 'owner.alpha@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'Owner A Test', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Owner Beta',
            'email' => 'owner.beta@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'Owner B Test', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->financeStaffA = User::create([
            'name' => 'Finance Alpha',
            'email' => 'finance.alpha@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Finance Staff',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->financeStaffA, RoleRegistry::ROLE_FINANCE_STAFF);
        $this->financeAToken = $tokens->issueToken($this->financeStaffA, 'Finance A Test', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->driverA = User::create([
            'name' => 'Driver Alpha',
            'email' => 'driver.alpha@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverA, RoleRegistry::ROLE_DRIVER);
        $this->driverToken = $tokens->issueToken($this->driverA, 'Driver Test')['plain_text_token'];
    }

    public function test_vendor_can_crud_own_location_with_coordinates_and_photo_and_cannot_spoof_vendor_id(): void
    {
        Storage::fake('public');

        $photo = UploadedFile::fake()->image('facility.png', 640, 480);

        // Attempting to spoof vendor_id => vendorB is blocked by tenant middleware (403)
        $this->withToken($this->ownerAToken)->post('/api/v1/locations', [
            'vendor_id' => $this->vendorB->id,
            'location_code' => 'LOC-SPOOF',
            'name' => 'Spoofed Facility',
            'address' => 'Jl. Spoof',
            'city' => 'Jakarta Selatan',
        ], ['Accept' => 'application/json'])->assertStatus(403);

        $createRes = $this->withToken($this->ownerAToken)->post('/api/v1/locations', [
            'location_code' => 'LOC-ALP-NEW',
            'name' => 'Alpha Plaza Annex',
            'address' => 'Jl. Jend. Sudirman Kav 99',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'postal_code' => '12190',
            'latitude' => -6.2201500,
            'longitude' => 106.8123400,
            'timezone' => 'Asia/Jakarta',
            'opening_time' => '06:00',
            'closing_time' => '23:00',
            'operational_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'contact_phone' => '+62 21 5550999',
            'total_capacity' => 120,
            'status' => 'operational',
            'photo' => $photo,
        ], ['Accept' => 'application/json']);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.vendor_id', $this->vendorA->id)
            ->assertJsonPath('data.location_code', 'LOC-ALP-NEW');

        $createdId = $createRes->json('data.id');
        $createdModel = Location::withoutVendorScope()->findOrFail($createdId);
        $this->assertNotNull($createdModel->image_path);
        Storage::disk('public')->assertExists($createdModel->image_path);

        // Read single location
        $this->withToken($this->ownerAToken)
            ->getJson("/api/v1/locations/{$createdId}")
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Alpha Plaza Annex')
            ->assertJsonPath('data.postal_code', '12190');

        // Attempting to change vendor_id on update is also blocked (403) & ownership unchanged
        $this->withToken($this->ownerAToken)
            ->putJson("/api/v1/locations/{$createdId}", [
                'vendor_id' => $this->vendorB->id,
                'name' => 'Ownership Hijack Attempt',
            ])
            ->assertStatus(403);

        // Normal update succeeds and preserves Vendor A ownership
        $this->withToken($this->ownerAToken)
            ->putJson("/api/v1/locations/{$createdId}", [
                'name' => 'Alpha Plaza Annex Updated',
                'total_capacity' => 150,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.vendor_id', $this->vendorA->id)
            ->assertJsonPath('data.name', 'Alpha Plaza Annex Updated')
            ->assertJsonPath('data.total_capacity', 150);

        // Soft delete
        $this->withToken($this->ownerAToken)
            ->deleteJson("/api/v1/locations/{$createdId}")
            ->assertStatus(200);

        $this->assertSoftDeleted('locations', ['id' => $createdId]);
    }

    public function test_cross_vendor_access_is_blocked_across_locations_areas_slots_gates_and_rates(): void
    {
        $rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'name' => 'Alpha Rate',
            'vehicle_type' => 'car',
            'pricing_model' => 'flat',
            'base_fee' => 5000,
            'is_active' => true,
        ]);

        // Vendor B cannot view/update/delete Vendor A's resources
        $this->withToken($this->ownerBToken)->getJson("/api/v1/locations/{$this->locA->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->putJson("/api/v1/locations/{$this->locA->id}", ['name' => 'Hijacked'])->assertStatus(403);
        $this->withToken($this->ownerBToken)->deleteJson("/api/v1/locations/{$this->locA->id}")->assertStatus(403);

        $this->withToken($this->ownerBToken)->getJson("/api/v1/locations/{$this->locA->id}/areas")->assertStatus(403);
        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-areas/{$this->areaA->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson('/api/v1/parking-areas', [
            'location_id' => $this->locA->id,
            'name' => 'Rogue Area',
            'vehicle_category' => 'car',
            'capacity' => 5,
        ])->assertStatus(403);

        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-slots/{$this->slotA1->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson('/api/v1/parking-slots', [
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'ROGUE-01',
        ])->assertStatus(403);

        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-gates/{$this->gateA->id}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson('/api/v1/parking-gates', [
            'location_id' => $this->locA->id,
            'gate_name' => 'Rogue Gate',
            'gate_type' => 'entry',
        ])->assertStatus(403);

        $this->withToken($this->ownerBToken)->getJson("/api/v1/parking-rates/{$rateA->id}")->assertStatus(403);

        // Vendor B index never contains Vendor A locations
        $listRes = $this->withToken($this->ownerBToken)->getJson('/api/v1/locations');
        $listRes->assertStatus(200);
        $returnedCodes = collect($listRes->json('data'))->pluck('code')->all();
        $this->assertContains($this->locB->code, $returnedCodes);
        $this->assertNotContains($this->locA->code, $returnedCodes);
    }

    public function test_parking_area_capacity_validation_enforces_location_limit_and_existing_slot_count(): void
    {
        // Location A has total_capacity = 50, areaA already uses 10 -> 41 more exceeds 50!
        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-areas', [
            'location_id' => $this->locA->id,
            'area_code' => 'AREA-OVER',
            'name' => 'Oversized Area',
            'vehicle_category' => 'suv',
            'total_capacity' => 45,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['total_capacity']);

        // Add a second slot to areaA so areaA now has 2 managed slots
        ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'A-02',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_active' => true,
        ]);

        // Shrinking areaA capacity to 1 (< 2 existing slots) must fail
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-areas/{$this->areaA->id}", [
            'total_capacity' => 1,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['total_capacity']);

        // Shrinking locA total_capacity below allocated areas (10) must fail
        $this->withToken($this->ownerAToken)->putJson("/api/v1/locations/{$this->locA->id}", [
            'total_capacity' => 5,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['total_capacity']);
    }

    public function test_parking_slot_code_uniqueness_within_area_and_capacity_enforcement(): void
    {
        // Duplicate slot_code in same areaA rejected
        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-slots', [
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'A-01',
            'vehicle_category' => 'car',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slot_code']);

        // Same slot_code 'A-01' in a different area of Vendor A succeeds!
        $secondArea = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-A-EV',
            'name' => 'EV Bay Zone',
            'vehicle_category' => 'ev',
            'capacity' => 1,
            'status' => 'active',
        ]);

        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-slots', [
            'parking_area_id' => $secondArea->id,
            'slot_code' => 'A-01',
            'vehicle_category' => 'ev',
        ])->assertStatus(201)
            ->assertJsonPath('data.slot_code', 'A-01');

        // Adding another slot to secondArea (capacity=1 already full) fails with 422
        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-slots', [
            'parking_area_id' => $secondArea->id,
            'slot_code' => 'EV-02',
            'vehicle_category' => 'ev',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['parking_area_id']);
    }

    public function test_parking_slot_status_consistency_and_maintenance_rules(): void
    {
        // Put slotA1 in maintenance
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-slots/{$this->slotA1->id}", [
            'slot_status' => 'maintenance',
            'maintenance_note' => 'Ultrasonic loop calibration',
        ])->assertStatus(200)
            ->assertJsonPath('data.slot_status', 'maintenance');

        // Maintenance slot cannot be transitioned directly to occupied
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-slots/{$this->slotA1->id}", [
            'slot_status' => 'occupied',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slot_status']);

        // Availability service reports 0 available when only slot is in maintenance
        $availService = app(ParkingAvailabilityService::class);
        $summary = $availService->getLocationAvailabilitySummary([$this->locA->id]);
        $this->assertSame(0, $summary[$this->locA->id]['available_slots']);

        // Restore slot to available -> now 1 available
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-slots/{$this->slotA1->id}", [
            'slot_status' => 'available',
            'is_active' => true,
        ])->assertStatus(200);

        $summary = $availService->getLocationAvailabilitySummary([$this->locA->id]);
        $this->assertSame(1, $summary[$this->locA->id]['available_slots']);

        // Create an active ParkingSession pointing to slotA1 and mark slot occupied
        ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-TEST-001',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'plate_number' => 'B 1234 XYZ',
            'vehicle_type' => 'car',
            'entered_at' => now(),
            'rate_snapshot_json' => ['base_fee' => 5000, 'hourly_fee' => 4000],
            'status' => ParkingSessionStatus::Active,
            'payment_status' => 'unpaid',
        ]);
        $this->slotA1->update(['occupancy_status' => 'occupied']);

        // Slot with active session cannot be marked available, maintenance, or deleted
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-slots/{$this->slotA1->id}", [
            'slot_status' => 'available',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slot_status']);

        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-slots/{$this->slotA1->id}", [
            'slot_status' => 'maintenance',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['slot_status']);

        $this->withToken($this->ownerAToken)
            ->deleteJson("/api/v1/parking-slots/{$this->slotA1->id}")
            ->assertStatus(422);
    }

    public function test_concurrent_transactional_slot_occupancy_prevents_double_occupation(): void
    {
        $slotService = app(ParkingSlotManagementService::class);

        // First occupancy transaction succeeds
        $occupied = $slotService->transitionStatus($this->vendorOwnerA, $this->slotA1, 'occupied');
        $this->assertSame('occupied', $occupied->occupancy_status);

        // Second concurrent attempt to occupy the same slot fails cleanly inside locked transaction
        $this->expectException(ValidationException::class);
        $slotService->transitionStatus($this->vendorOwnerA, $this->slotA1, 'occupied');
    }

    public function test_gate_ownership_separation_of_statuses_and_no_physical_actuation_on_crud(): void
    {
        $commandsBefore = GateCommand::withoutVendorScope()->count();

        // Create gate with Vendor A's IoT device, separated operational & connection statuses
        $createRes = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-gates', [
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'associated_device_id' => $this->deviceA->id,
            'gate_code' => 'EX-A99',
            'gate_name' => 'South Exit Gate 99',
            'gate_type' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'offline',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.gate_code', 'EX-A99')
            ->assertJsonPath('data.operational_status', 'operational')
            ->assertJsonPath('data.connection_status', 'offline')
            ->assertJsonPath('data.associated_device_id', $this->deviceA->id);

        $gateId = $createRes->json('data.id');

        // Updating gate operational_status to fault without dropping connection_status
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-gates/{$gateId}", [
            'operational_status' => 'fault',
            'connection_status' => 'online',
            'description' => 'Safety beam alignment check',
        ])->assertStatus(200)
            ->assertJsonPath('data.operational_status', 'fault')
            ->assertJsonPath('data.connection_status', 'online');

        // Reject associating Vendor B's device to Vendor A's gate
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-gates/{$gateId}", [
            'associated_device_id' => $this->deviceB->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['associated_device_id']);

        // Delete gate
        $this->withToken($this->ownerAToken)->deleteJson("/api/v1/parking-gates/{$gateId}")->assertStatus(200);

        // Zero physical GateCommand rows were created during Gate CRUD!
        $this->assertSame($commandsBefore, GateCommand::withoutVendorScope()->count());
    }

    public function test_parking_rate_effective_period_day_pricing_resolution_history_and_session_immutability(): void
    {
        // Reject invalid effective window (until <= from)
        $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-rates', [
            'location_id' => $this->locA->id,
            'name' => 'Invalid Window Rate',
            'vehicle_category' => 'car',
            'pricing_model' => 'hourly',
            'base_fee' => 5000,
            'effective_from' => '2026-12-10 08:00:00',
            'effective_until' => '2026-12-09 08:00:00',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['effective_until']);

        // Create valid weekday progressive rate
        $rateRes = $this->withToken($this->ownerAToken)->postJson('/api/v1/parking-rates', [
            'location_id' => $this->locA->id,
            'name' => 'Weekday Car Progressive',
            'vehicle_category' => 'car',
            'pricing_model' => 'progressive',
            'base_duration_minutes' => 60,
            'base_fee' => 6000,
            'hourly_fee' => 4000,
            'daily_max_fee' => 50000,
            'grace_period_minutes' => 15,
            'applicable_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'effective_from' => '2026-12-01 00:00:00',
            'effective_until' => '2026-12-31 23:59:59',
            'is_active' => true,
            'change_reason' => 'Q4 tariff rollout',
        ]);
        $rateRes->assertStatus(201);
        $rateId = $rateRes->json('data.id');
        $rateModel = ParkingRate::withoutVendorScope()->findOrFail($rateId);

        // Create historical ParkingSession with immutable rate_snapshot_json
        $originalSnapshot = ParkingSession::captureRateSnapshot($rateModel);
        $session = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-HIST-001',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'parking_slot_id' => $this->slotA1->id,
            'parking_rate_id' => $rateModel->id,
            'plate_number' => 'B 9999 ABC',
            'vehicle_type' => 'car',
            'entered_at' => now(),
            'rate_snapshot_json' => $originalSnapshot,
            'calculated_fee' => 6000,
            'total_fee' => 6000,
            'status' => ParkingSessionStatus::Completed,
            'payment_status' => 'paid',
        ]);

        // Resolve applicable rate on Tuesday vs Sunday
        $rateService = app(ParkingRateManagementService::class);
        $tuesday = CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Jakarta');
        $sunday = CarbonImmutable::parse('2026-12-06 10:00:00', 'Asia/Jakarta');
        $this->assertSame($rateModel->id, $rateService->resolveApplicableRate($this->locA, 'car', $tuesday)?->id);
        $this->assertNull($rateService->resolveApplicableRate($this->locA, 'car', $sunday));

        // Update the rate -> creates a new history version, NEVER alters historical session snapshot
        $this->withToken($this->ownerAToken)->putJson("/api/v1/parking-rates/{$rateId}", [
            'base_fee' => 12000,
            'hourly_fee' => 8000,
            'change_reason' => 'Peak season adjustment',
        ])->assertStatus(200)
            ->assertJsonPath('data.base_fee', 12000);

        $histories = $this->withToken($this->ownerAToken)->getJson("/api/v1/parking-rates/{$rateId}/histories");
        $histories->assertStatus(200);
        $this->assertCount(2, $histories->json('data'));
        $this->assertSame(1, ParkingRateHistory::withoutVendorScope()->where('parking_rate_id', $rateId)->where('action', 'created')->count());
        $this->assertSame(1, ParkingRateHistory::withoutVendorScope()->where('parking_rate_id', $rateId)->where('action', 'updated')->count());

        $session->refresh();
        $this->assertSame(6000, $session->rate_snapshot_json['base_fee']);
        $this->assertSame(4000, $session->rate_snapshot_json['hourly_fee']);
    }

    public function test_admin_has_global_access_across_all_vendors_and_map_filtering(): void
    {
        // Admin API sees both Vendor A & Vendor B locations
        $allRes = $this->withToken($this->adminToken)->getJson('/api/v1/locations');
        $allRes->assertStatus(200);
        $codes = collect($allRes->json('data'))->pluck('code')->all();
        $this->assertContains($this->locA->code, $codes);
        $this->assertContains($this->locB->code, $codes);

        // Map markers endpoint supports filtering by vendor_id and vehicle_category
        $evMarkers = $this->withToken($this->adminToken)->getJson('/api/v1/parking-map/markers?vehicle_category=ev');
        $evMarkers->assertStatus(200);
        $evCodes = collect($evMarkers->json('data'))->pluck('code')->all();
        $this->assertContains($this->locB->code, $evCodes);
        $this->assertNotContains($this->locA->code, $evCodes);

        // Admin creates a location for Vendor B
        $this->withToken($this->adminToken)->postJson('/api/v1/locations', [
            'vendor_id' => $this->vendorB->id,
            'location_code' => 'LOC-ADM-B2',
            'name' => 'Admin Provisioned Beta Site',
            'address' => 'Jl. Asia Afrika No. 88',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.9210000,
            'longitude' => 107.6070000,
            'total_capacity' => 80,
        ])->assertStatus(201)
            ->assertJsonPath('data.vendor_id', $this->vendorB->id);

        // Admin Web Portal /admin/locations & /admin/map render real DB data
        $this->actingAs($this->superAdmin)
            ->get('/admin/locations')
            ->assertStatus(200)
            ->assertSee('Alpha Tower Parking')
            ->assertSee('Beta Mall Parking');

        $this->actingAs($this->superAdmin)
            ->get('/admin/map?vehicle_category=ev')
            ->assertStatus(200)
            ->assertSee('Beta Mall Parking');
    }

    public function test_api_v1_authorization_and_rbac_enforcement(): void
    {
        // Unauthenticated -> 401
        $this->getJson('/api/v1/locations')->assertStatus(401);
        $this->postJson('/api/v1/locations', [])->assertStatus(401);

        // Driver can list operational locations, cannot see maintenance locations, and cannot create/mutate
        $maintLoc = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-MAINT',
            'name' => 'Closed Maintenance Lot',
            'slug' => 'closed-maintenance-lot',
            'address' => 'Jl. X',
            'city' => 'Jakarta',
            'status' => 'maintenance',
        ]);

        $driverList = $this->withToken($this->driverToken)->getJson('/api/v1/locations');
        $driverList->assertStatus(200);
        $driverCodes = collect($driverList->json('data'))->pluck('code')->all();
        $this->assertContains($this->locA->code, $driverCodes);
        $this->assertNotContains('LOC-MAINT', $driverCodes);

        $this->withToken($this->driverToken)->getJson("/api/v1/locations/{$maintLoc->id}")->assertStatus(403);
        $this->withToken($this->driverToken)->postJson('/api/v1/locations', [
            'name' => 'Driver Lot',
            'address' => 'Jl. Y',
            'city' => 'Jakarta',
        ])->assertStatus(403);

        // Finance Staff cannot create locations -> 403
        $this->withToken($this->financeAToken)->postJson('/api/v1/locations', [
            'name' => 'Finance Lot',
            'address' => 'Jl. Z',
            'city' => 'Jakarta',
        ])->assertStatus(403);
    }

    public function test_invalid_coordinates_and_invalid_photo_uploads_are_rejected(): void
    {
        Storage::fake('public');

        // Latitude out of bounds (> 90)
        $this->withToken($this->ownerAToken)->postJson('/api/v1/locations', [
            'name' => 'Bad Lat Site',
            'address' => 'Jl. Test 1',
            'city' => 'Jakarta',
            'latitude' => 95.5,
            'longitude' => 106.8,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);

        // Longitude out of bounds (< -180 or > 180)
        $this->withToken($this->ownerAToken)->postJson('/api/v1/locations', [
            'name' => 'Bad Lng Site',
            'address' => 'Jl. Test 2',
            'city' => 'Jakarta',
            'latitude' => -6.2,
            'longitude' => 190.0,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['longitude']);

        // Unpaired latitude without longitude
        $this->withToken($this->ownerAToken)->postJson('/api/v1/locations', [
            'name' => 'Unpaired Lat Site',
            'address' => 'Jl. Test 3',
            'city' => 'Jakarta',
            'latitude' => -6.2,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);

        // Non-image file upload rejected (PDF instead of jpg/png/webp)
        $badFile = UploadedFile::fake()->create('manual.pdf', 100, 'application/pdf');
        $this->withToken($this->ownerAToken)->post('/api/v1/locations', [
            'name' => 'Bad Photo Site',
            'address' => 'Jl. Test 4',
            'city' => 'Jakarta',
            'photo' => $badFile,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_vendor_and_admin_web_pages_render_real_database_records(): void
    {
        ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'name' => 'Alpha Web Rate',
            'vehicle_type' => 'car',
            'pricing_model' => 'progressive',
            'base_fee' => 5000,
            'hourly_fee' => 4000,
            'is_active' => true,
        ]);

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/locations')
            ->assertStatus(200)
            ->assertSee('Alpha Tower Parking')
            ->assertDontSee('Beta Mall Parking');

        $this->actingAs($this->vendorOwnerA)
            ->get("/vendor/parking-areas?facility={$this->locA->id}")
            ->assertStatus(200)
            ->assertSee('Basement 1 Car');

        $this->actingAs($this->vendorOwnerA)
            ->get("/vendor/parking-slots?facility={$this->locA->id}")
            ->assertStatus(200)
            ->assertSee('A-01');

        $this->actingAs($this->vendorOwnerA)
            ->get("/vendor/gates?facility={$this->locA->id}")
            ->assertStatus(200)
            ->assertSee('IN-A1');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/parking-rates')
            ->assertStatus(200)
            ->assertSee('Alpha Web Rate');

        $this->actingAs($this->vendorOwnerA)
            ->get("/vendor/parking-map?facility={$this->locA->id}")
            ->assertStatus(200)
            ->assertSee('Alpha Tower Parking')
            ->assertSee('A-01');
    }
}
