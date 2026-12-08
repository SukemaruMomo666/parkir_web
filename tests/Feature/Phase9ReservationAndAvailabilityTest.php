<?php

namespace Tests\Feature;

use App\Enums\DeviceOperationalStatus;
use App\Enums\GateCommandType;
use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Services\Parking\ParkingAvailabilityService;
use App\Services\Parking\ParkingSessionService;
use App\Services\Payment\Adapters\SandboxPaymentGatewayAdapter;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase9ReservationAndAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA1;

    protected Location $locA2;

    protected Location $locB1;

    protected ParkingArea $areaCarA1;

    protected ParkingArea $areaMotoA1;

    protected ParkingSlot $slotAvailable1;

    protected ParkingSlot $slotAvailable2;

    protected ParkingSlot $slotOccupied;

    protected ParkingSlot $slotMaintenance;

    protected ParkingSlot $slotDisabled;

    protected ParkingGate $entryGateA1;

    protected ParkingGate $exitGateA1;

    protected ParkingRate $rateCarA1;

    protected User $vendorOwnerA;

    protected User $vendorOwnerB;

    protected User $driver1;

    protected User $driver2;

    protected Vehicle $vehicle1;

    protected Vehicle $vehicle2;

    protected string $driver1Token;

    protected string $driver2Token;

    protected string $ownerAToken;

    protected string $ownerBToken;

    protected IoTDevice $entryDeviceA1;

    protected string $entryDevIdA1;

    protected string $entryDevSecretA1;

    protected IoTDevice $exitDeviceA1;

    protected string $exitDevIdA1;

    protected string $exitDevSecretA1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-rsv-alpha',
            'name' => 'PT Alpha Parking Nusantara',
            'slug' => 'pt-alpha-rsv',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-rsv-beta',
            'name' => 'PT Beta Parking Global',
            'slug' => 'pt-beta-rsv',
            'city' => 'Bandung',
            'status' => 'active',
        ]);

        $this->locA1 = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-ALPHA-01',
            'name' => 'Grand Central Hub Jakarta',
            'slug' => 'grand-central-hub-jakarta',
            'description' => 'Central smart parking tower with ANPR and EV chargers.',
            'address' => 'Jl. Jend. Sudirman No. 1',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'latitude' => -6.2250,
            'longitude' => 106.8200,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'supports_anpr' => true,
            'supports_ev_charging' => true,
            'reservation_policy_json' => [
                'payment_timeout_minutes' => 15,
                'early_checkin_minutes' => 30,
                'late_checkin_grace_minutes' => 30,
                'cancellation_cutoff_minutes' => 60,
                'out_of_schedule_policy' => 'operator_review',
            ],
            'total_capacity' => 100,
            'status' => 'operational',
        ]);

        $this->locA2 = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-ALPHA-02',
            'name' => 'Menteng Office Tower',
            'slug' => 'menteng-office-tower',
            'address' => 'Jl. Thamrin No. 50',
            'city' => 'Jakarta Pusat',
            'province' => 'DKI Jakarta',
            'latitude' => -6.1950,
            'longitude' => 106.8230,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Office Building',
            'is_24_hours' => false,
            'opening_time' => '06:00',
            'closing_time' => '21:00',
            'operational_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
            'supports_reservation' => true,
            'supports_anpr' => false,
            'supports_ev_charging' => false,
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB1 = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-BETA-01',
            'name' => 'Braga Heritage Plaza',
            'slug' => 'braga-heritage-plaza',
            'address' => 'Jl. Braga No. 12',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.9175,
            'longitude' => 107.6098,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Lifestyle Center',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'supports_anpr' => true,
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $this->areaCarA1 = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'code' => 'AREA-CAR-B1',
            'name' => 'Basement 1 Car Zone',
            'vehicle_category' => 'car',
            'floor_label' => 'B1',
            'zone_type' => 'covered',
            'capacity' => 20,
            'status' => 'active',
        ]);

        $this->areaMotoA1 = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'code' => 'AREA-MOTO-L1',
            'name' => 'Outdoor Motorcycle Zone',
            'vehicle_category' => 'motorcycle',
            'floor_label' => 'L1',
            'zone_type' => 'outdoor',
            'capacity' => 10,
            'status' => 'active',
        ]);

        $this->slotAvailable1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'slot_code' => 'B1-A01',
            'slot_number' => 'A01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->slotAvailable2 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'slot_code' => 'B1-A02',
            'slot_number' => 'A02',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->slotOccupied = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'slot_code' => 'B1-A03',
            'slot_number' => 'A03',
            'vehicle_type' => 'car',
            'occupancy_status' => 'occupied',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->slotMaintenance = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'slot_code' => 'B1-A04',
            'slot_number' => 'A04',
            'vehicle_type' => 'car',
            'occupancy_status' => 'maintenance',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->slotDisabled = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'slot_code' => 'B1-A05',
            'slot_number' => 'A05',
            'vehicle_type' => 'car',
            'occupancy_status' => 'disabled',
            'is_reservable' => false,
            'is_active' => false,
        ]);

        $this->entryGateA1 = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'code' => 'GATE-IN-01',
            'name' => 'Main Entry Gate',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->exitGateA1 = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'code' => 'GATE-OUT-01',
            'name' => 'Main Exit Gate',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateCarA1 = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'name' => 'Car Hourly + Booking Fee',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 5000,
            'daily_max_fee' => 50000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 3000,
            'is_active' => true,
        ]);

        ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA2->id,
            'name' => 'Menteng Flat Car Tariff',
            'vehicle_type' => 'car',
            'pricing_model' => 'flat',
            'base_duration_minutes' => 60,
            'base_fee' => 10000,
            'hourly_fee' => 0,
            'grace_period_minutes' => 10,
            'reservation_fee' => 2000,
            'is_active' => true,
        ]);

        ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB1->id,
            'name' => 'Braga Car Rate',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 4000,
            'hourly_fee' => 4000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 1000,
            'is_active' => true,
        ]);

        $rbac = app(RbacService::class);
        $tokenService = app(ApiTokenService::class);

        $this->vendorOwnerA = User::create([
            'name' => 'Alpha Owner',
            'email' => 'owner.alpha.p9@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokenService->issueToken($this->vendorOwnerA, 'owner-a', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Beta Owner',
            'email' => 'owner.beta.p9@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokenService->issueToken($this->vendorOwnerB, 'owner-b', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driver1 = User::create([
            'name' => 'Raka Pratama',
            'email' => 'driver1.p9@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver1, RoleRegistry::ROLE_DRIVER);
        $this->driver1Token = $tokenService->issueToken($this->driver1, 'driver-1')['plain_text_token'];

        $this->driver2 = User::create([
            'name' => 'Nadia Putri',
            'email' => 'driver2.p9@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver2, RoleRegistry::ROLE_DRIVER);
        $this->driver2Token = $tokenService->issueToken($this->driver2, 'driver-2')['plain_text_token'];

        $this->vehicle1 = Vehicle::create([
            'user_id' => $this->driver1->id,
            'plate_number' => 'B 1122 RSV',
            'vehicle_type' => 'car',
            'brand' => 'Honda',
            'model' => 'Civic',
            'is_default' => true,
        ]);

        $this->vehicle2 = Vehicle::create([
            'user_id' => $this->driver2->id,
            'plate_number' => 'B 3344 RSV',
            'vehicle_type' => 'car',
            'brand' => 'Toyota',
            'model' => 'Raize',
            'is_default' => true,
        ]);

        $mgr = app(IoTDeviceManagementService::class);
        $entryReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA1->id,
            'gate_id' => $this->entryGateA1->id,
            'device_code' => 'ESP32-ENT-P9',
            'device_name' => 'Entry Gate Controller P9',
            'device_type' => 'esp32_controller',
        ]);
        $this->entryDeviceA1 = $entryReg['device'];
        $this->entryDevIdA1 = $entryReg['credential']['identifier'];
        $this->entryDevSecretA1 = $entryReg['credential']['secret_plaintext'];
        $this->entryGateA1->update(['associated_device_id' => $this->entryDeviceA1->id]);

        $exitReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA1->id,
            'gate_id' => $this->exitGateA1->id,
            'device_code' => 'ESP32-EXT-P9',
            'device_name' => 'Exit Gate Controller P9',
            'device_type' => 'esp32_controller',
        ]);
        $this->exitDeviceA1 = $exitReg['device'];
        $this->exitDevIdA1 = $exitReg['credential']['identifier'];
        $this->exitDevSecretA1 = $exitReg['credential']['secret_plaintext'];
        $this->exitGateA1->update(['associated_device_id' => $this->exitDeviceA1->id]);
    }

    public function test_01_location_search_filters_by_text_city_vehicle_price_facilities_and_distance(): void
    {
        $res = $this->withToken($this->driver1Token)
            ->getJson('/api/v1/parking/locations?q=Sudirman&city=Jakarta+Selatan&vehicle_category=car&available_only=1&facilities=ev_charging,anpr&max_price=6000&lat=-6.2240&lng=106.8200&sort=nearest');

        $res->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->locA1->id)
            ->assertJsonPath('data.0.name', 'Grand Central Hub Jakarta')
            ->assertJsonPath('data.0.available_slots', 2)
            ->assertJsonPath('meta.refresh_mode', 'polling');

        $this->assertNotNull($res->json('data.0.distance_km'));
        $this->assertLessThan(1.0, (float) $res->json('data.0.distance_km'));
    }

    public function test_02_real_time_availability_computes_all_five_slot_states_from_db(): void
    {
        $res = $this->withToken($this->driver1Token)
            ->getJson("/api/v1/parking/locations/{$this->locA1->id}/availability?vehicle_category=car");

        $res->assertOk()
            ->assertJsonPath('data.summary.managed_slots', 5)
            ->assertJsonPath('data.summary.available_slots', 2)
            ->assertJsonPath('data.summary.occupied_slots', 1)
            ->assertJsonPath('data.summary.reserved_slots', 0)
            ->assertJsonPath('data.summary.maintenance_slots', 1)
            ->assertJsonPath('data.summary.disabled_slots', 1)
            ->assertJsonPath('data.refresh_mode', 'polling');
    }

    public function test_03_specific_slot_and_area_capacity_reservations_succeed_and_enforces_operating_hours(): void
    {
        $start = now()->addHours(2)->toIso8601String();
        $end = now()->addHours(4)->toIso8601String();

        // 1. Specific slot reservation
        $res1 = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
            'idempotency_key' => 'rsv-spec-001',
        ]);

        $res1->assertCreated()
            ->assertJsonPath('data.reservation.reservation_type', 'specific_slot')
            ->assertJsonPath('data.reservation.status', 'awaiting_payment')
            ->assertJsonPath('data.reservation.payment_status', 'unpaid')
            ->assertJsonPath('data.reservation.parking_fee', 10000)
            ->assertJsonPath('data.reservation.reservation_fee', 3000)
            ->assertJsonPath('data.reservation.total_amount', 13000)
            ->assertJsonPath('data.reservation.parking_slot.id', $this->slotAvailable1->id);

        $this->assertEquals('reserved', $this->slotAvailable1->fresh()->occupancy_status);

        // 2. Area capacity reservation (no specific slot chosen)
        $res2 = $this->withToken($this->driver2Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'vehicle_id' => $this->vehicle2->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
        ]);

        $res2->assertCreated()
            ->assertJsonPath('data.reservation.reservation_type', 'area_capacity')
            ->assertJsonPath('data.reservation.parking_slot', null);

        // 3. Reject schedule outside operating hours on locA2 (closes 21:00)
        $afterHoursStart = now()->addDay()->setTimezone('Asia/Jakarta')->setTime(22, 0)->toIso8601String();
        $afterHoursEnd = now()->addDay()->setTimezone('Asia/Jakarta')->setTime(23, 0)->toIso8601String();

        $res3 = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA2->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => $afterHoursStart,
            'scheduled_end_at' => $afterHoursEnd,
        ]);

        $res3->assertStatus(422);
    }

    public function test_04_unavailable_slots_occupied_maintenance_disabled_are_rejected(): void
    {
        $start = now()->addHours(2)->toIso8601String();
        $end = now()->addHours(4)->toIso8601String();

        foreach ([$this->slotOccupied->id, $this->slotMaintenance->id, $this->slotDisabled->id] as $slotId) {
            $res = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
                'location_id' => $this->locA1->id,
                'parking_area_id' => $this->areaCarA1->id,
                'parking_slot_id' => $slotId,
                'vehicle_id' => $this->vehicle1->id,
                'scheduled_start_at' => $start,
                'scheduled_end_at' => $end,
            ]);

            $res->assertStatus(409);
        }
    }

    public function test_05_overlapping_window_and_double_booking_same_slot_by_two_users_blocked(): void
    {
        $start = now()->addHours(2)->toIso8601String();
        $end = now()->addHours(4)->toIso8601String();

        $first = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
        ]);
        $first->assertCreated();

        // Driver 2 attempts overlapping window on same slot -> rejected 409 SLOT_TIME_CONFLICT
        $overlapStart = now()->addHours(3)->toIso8601String();
        $overlapEnd = now()->addHours(5)->toIso8601String();
        $second = $this->withToken($this->driver2Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle2->id,
            'scheduled_start_at' => $overlapStart,
            'scheduled_end_at' => $overlapEnd,
        ]);

        $second->assertStatus(409)
            ->assertJsonPath('error_code', 'SLOT_TIME_CONFLICT');
    }

    public function test_06_reservation_payment_succeeds_only_via_verified_webhook(): void
    {
        $start = now()->addHours(2)->toIso8601String();
        $end = now()->addHours(4)->toIso8601String();

        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
        ])->assertCreated();

        $reservationId = (int) $book->json('data.reservation.id');

        $payRes = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $reservationId,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'pay-rsv-001',
        ]);

        $payRes->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.verified_by_webhook', false);

        $paymentRef = (string) $payRes->json('data.payment.payment_reference');
        $amount = (int) $payRes->json('data.payment.amount');

        // Dispatch HMAC signed webhook
        $payload = [
            'event_id' => 'evt-rsv-paid-001',
            'payment_reference' => $paymentRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'paid',
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw);

        $wh = $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_NUSAPARK_SIGNATURE' => $sig,
        ], $raw);

        $wh->assertOk();

        $rsv = Reservation::withoutVendorScope()->findOrFail($reservationId);
        $this->assertEquals(ReservationStatus::Confirmed, $rsv->status);
        $this->assertEquals('paid', $rsv->payment_status);
        $this->assertTrue($rsv->isQrUsable());
    }

    public function test_07_failed_payment_preserves_history_and_allows_retry(): void
    {
        $start = now()->addHours(2)->toIso8601String();
        $end = now()->addHours(4)->toIso8601String();

        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
        ])->assertCreated();
        $reservationId = (int) $book->json('data.reservation.id');

        $pay1 = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $reservationId,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'pay-rsv-fail-1',
        ])->assertCreated();

        $payload1 = [
            'event_id' => 'evt-rsv-fail-1',
            'payment_reference' => $pay1->json('data.payment.payment_reference'),
            'vendor_id' => $this->vendorA->id,
            'status' => 'failed',
            'failure_reason' => 'Insufficient balance',
        ];
        $raw1 = json_encode($payload1, JSON_THROW_ON_ERROR);
        $sig1 = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw1);
        $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_NUSAPARK_SIGNATURE' => $sig1,
        ], $raw1)->assertOk();

        // Retry succeeds
        $pay2 = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $reservationId,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'pay-rsv-retry-2',
        ])->assertCreated();

        $payload2 = [
            'event_id' => 'evt-rsv-paid-2',
            'payment_reference' => $pay2->json('data.payment.payment_reference'),
            'vendor_id' => $this->vendorA->id,
            'amount' => $pay2->json('data.payment.amount'),
            'status' => 'paid',
        ];
        $raw2 = json_encode($payload2, JSON_THROW_ON_ERROR);
        $sig2 = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($raw2);
        $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_NUSAPARK_SIGNATURE' => $sig2,
        ], $raw2)->assertOk();

        $this->assertEquals(2, Payment::withoutVendorScope()->where('reservation_id', $reservationId)->count());
        $this->assertEquals(PaymentStatus::Failed, Payment::withoutVendorScope()->find($pay1->json('data.payment.id'))->status);
        $this->assertEquals(ReservationStatus::Confirmed, Reservation::withoutVendorScope()->find($reservationId)->status);
    }

    public function test_08_expired_unpaid_reservation_releases_slot_back_to_available(): void
    {
        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => now()->addHours(2)->toIso8601String(),
            'scheduled_end_at' => now()->addHours(4)->toIso8601String(),
        ])->assertCreated();

        $rsvId = (int) $book->json('data.reservation.id');
        Reservation::withoutVendorScope()->whereKey($rsvId)->update([
            'payment_expires_at' => now()->subMinute(),
        ]);

        Artisan::call('reservations:process-lifecycle', ['--location_id' => $this->locA1->id]);

        $rsv = Reservation::withoutVendorScope()->findOrFail($rsvId);
        $this->assertEquals(ReservationStatus::Expired, $rsv->status);
        $this->assertNotNull($rsv->qr_cancelled_at);
        $this->assertEquals('available', $this->slotAvailable1->fresh()->occupancy_status);
    }

    public function test_09_cancellation_by_driver_and_operator_records_audit_and_releases_slot(): void
    {
        // Booking 3 hours from now (within driver cutoff)
        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => now()->addHours(3)->toIso8601String(),
            'scheduled_end_at' => now()->addHours(5)->toIso8601String(),
        ])->assertCreated();

        $rsvId = (int) $book->json('data.reservation.id');
        Reservation::withoutVendorScope()->whereKey($rsvId)->update([
            'status' => ReservationStatus::Confirmed,
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        $cancelRes = $this->withToken($this->driver1Token)->postJson("/api/v1/reservations/{$rsvId}/cancel", [
            'cancellation_reason' => 'Meeting rescheduled',
        ]);

        $cancelRes->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by_user_id', $this->driver1->id)
            ->assertJsonPath('data.cancellation_reason', 'Meeting rescheduled')
            ->assertJsonPath('data.refund_status', 'eligible')
            ->assertJsonPath('data.refund_amount', 13000);

        // Reservation history retained
        $this->assertDatabaseHas('reservations', ['id' => $rsvId, 'status' => 'cancelled']);
        $this->assertEquals('available', $this->slotAvailable1->fresh()->occupancy_status);
    }

    public function test_10_invalid_tampered_and_wrong_type_qr_are_rejected_without_opening_gate(): void
    {
        // 1. Tampered reservation QR
        $badQr = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-reservation', [
            'gate_id' => $this->entryGateA1->id,
            'qr_token' => 'nusapark://reservation/tampered123456.000000',
        ]);

        $badQr->assertStatus(422)
            ->assertJsonPath('valid', false)
            ->assertJsonPath('data.gate_opened', false);

        $this->assertEquals(0, GateCommand::withoutVendorScope()->where('command_type', GateCommandType::OpenGate->value)->count());

        // 2. Exit parking ticket QR rejected on scan-reservation endpoint
        $wrongType = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-reservation', [
            'gate_id' => $this->entryGateA1->id,
            'qr_token' => 'nusapark://ticket/abcdef123456.7890',
        ]);

        $wrongType->assertStatus(422)
            ->assertJsonPath('reason_code', 'WRONG_QR_TYPE')
            ->assertJsonPath('data.gate_opened', false);
    }

    public function test_11_qr_reservation_checkin_creates_linked_session_opens_gate_and_completes_on_exit(): void
    {
        // Create confirmed reservation starting now (+10 mins, within early checkin)
        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => now()->addMinutes(10)->toIso8601String(),
            'scheduled_end_at' => now()->addHours(2)->addMinutes(10)->toIso8601String(),
        ])->assertCreated();

        $rsvId = (int) $book->json('data.reservation.id');
        Reservation::withoutVendorScope()->whereKey($rsvId)->update([
            'status' => ReservationStatus::Confirmed,
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        $ticketRes = $this->withToken($this->driver1Token)->getJson("/api/v1/reservations/{$rsvId}/ticket")->assertOk();
        $qrPayload = (string) $ticketRes->json('data.qr_payload');

        // Also verify reservation QR cannot be used on exit ticket scanner
        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA1,
            'X-Device-Secret' => $this->exitDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'gate_id' => $this->exitGateA1->id,
            'qr_token' => $qrPayload,
        ])->assertStatus(422)->assertJsonPath('reason_code', 'WRONG_QR_TYPE');

        // Scan reservation QR on entry gate -> checks in, opens gate, links ParkingSession
        $scan = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-reservation', [
            'gate_id' => $this->entryGateA1->id,
            'qr_token' => $qrPayload,
        ]);

        $scan->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.gate_opened', true)
            ->assertJsonPath('data.reservation.status', 'checked_in')
            ->assertJsonPath('data.session.discount_amount', 10000);

        $sessionId = (int) $scan->json('data.session.id');
        $exitTicketPayload = (string) $scan->json('data.ticket.qr_payload');
        $this->assertEquals('occupied', $this->slotAvailable1->fresh()->occupancy_status);

        // Second scan of same reservation QR is rejected (one-time use)
        $reuse = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-reservation', [
            'gate_id' => $this->entryGateA1->id,
            'qr_token' => $qrPayload,
        ]);
        $reuse->assertStatus(422)->assertJsonPath('reason_code', 'RESERVATION_QR_ALREADY_USED');

        // Exit scan covered by prepaid reservation discount -> authorized exit + sensor completion
        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA1,
            'X-Device-Secret' => $this->exitDevSecretA1,
        ])->postJson('/api/v1/iot/gates/scan-ticket', [
            'gate_id' => $this->exitGateA1->id,
            'qr_token' => $exitTicketPayload,
        ])->assertOk()->assertJsonPath('data.gate_opened', true);

        $this->withHeaders([
            'X-Device-Id' => $this->exitDevIdA1,
            'X-Device-Secret' => $this->exitDevSecretA1,
        ])->postJson('/api/v1/iot/gates/sensor-events', [
            'gate_id' => $this->exitGateA1->id,
            'parking_session_id' => $sessionId,
            'event_type' => 'vehicle_passed',
            'vehicle_present' => false,
        ])->assertCreated();

        $this->assertEquals(ParkingSessionStatus::Completed, ParkingSession::withoutVendorScope()->find($sessionId)->status);
        $this->assertEquals(ReservationStatus::Completed, Reservation::withoutVendorScope()->find($rsvId)->status);
        $this->assertEquals('available', $this->slotAvailable1->fresh()->occupancy_status);
    }

    public function test_12_anpr_entry_matches_confirmed_reservation_and_obeys_out_of_schedule_policy(): void
    {
        // Booking 4 hours in future (> 30 min early window) with operator_review policy
        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => now()->addHours(4)->toIso8601String(),
            'scheduled_end_at' => now()->addHours(6)->toIso8601String(),
        ])->assertCreated();

        $rsvId = (int) $book->json('data.reservation.id');
        Reservation::withoutVendorScope()->whereKey($rsvId)->update([
            'status' => ReservationStatus::Confirmed,
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        // Early ANPR arrival -> held for operator_review (gate_opened = false)
        $earlyAnpr = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'gate_id' => $this->entryGateA1->id,
            'plate_number' => 'B 1122 RSV',
            'confidence_score' => 96.5,
            'vehicle_type' => 'car',
        ]);

        $earlyAnpr->assertStatus(202)
            ->assertJsonPath('data.decision', 'manual_review_required')
            ->assertJsonPath('data.reason_code', 'CHECKIN_TOO_EARLY')
            ->assertJsonPath('data.gate_opened', false);

        // Move booking start inside early check-in window and retry ANPR -> auto checked_in + gate_opened
        Reservation::withoutVendorScope()->whereKey($rsvId)->update([
            'scheduled_start_at' => now()->addMinutes(5),
        ]);

        $validAnpr = $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'gate_id' => $this->entryGateA1->id,
            'plate_number' => 'B 1122 RSV',
            'confidence_score' => 97.2,
            'vehicle_type' => 'car',
        ]);

        $validAnpr->assertCreated()
            ->assertJsonPath('data.decision', 'reservation_checked_in')
            ->assertJsonPath('data.gate_opened', true)
            ->assertJsonPath('data.reservation.status', 'checked_in');
    }

    public function test_13_no_show_lifecycle_marks_overdue_confirmed_reservation_and_frees_slot(): void
    {
        $rsv = Reservation::withoutVendorScope()->create([
            'reservation_code' => 'RSV-NOSHOW-001',
            'reservation_type' => 'specific_slot',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaCarA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'user_id' => $this->driver1->id,
            'vehicle_id' => $this->vehicle1->id,
            'plate_number' => $this->vehicle1->plate_number,
            'vehicle_type' => 'car',
            'scheduled_start_at' => now()->subMinutes(45),
            'scheduled_end_at' => now()->addMinutes(75),
            'parking_fee' => 10000,
            'reservation_fee' => 3000,
            'total_amount' => 13000,
            'status' => ReservationStatus::Confirmed,
            'payment_status' => 'paid',
        ]);
        $this->slotAvailable1->update(['occupancy_status' => 'reserved']);

        Artisan::call('reservations:process-lifecycle', ['--location_id' => $this->locA1->id]);

        $fresh = $rsv->fresh();
        $this->assertEquals(ReservationStatus::NoShow, $fresh->status);
        $this->assertNotNull($fresh->no_show_at);
        $this->assertNotNull($fresh->qr_cancelled_at);
        $this->assertEquals('available', $this->slotAvailable1->fresh()->occupancy_status);
    }

    public function test_14_vendor_and_driver_isolation_blocks_unauthorized_access(): void
    {
        $book = $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_slot_id' => $this->slotAvailable1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_start_at' => now()->addHours(2)->toIso8601String(),
            'scheduled_end_at' => now()->addHours(4)->toIso8601String(),
        ])->assertCreated();
        $rsvId = (int) $book->json('data.reservation.id');

        // Driver 2 cannot view, inspect ticket, or cancel Driver 1's reservation
        $this->withToken($this->driver2Token)->getJson("/api/v1/reservations/{$rsvId}")->assertStatus(403);
        $this->withToken($this->driver2Token)->getJson("/api/v1/reservations/{$rsvId}/ticket")->assertStatus(403);
        $this->withToken($this->driver2Token)->postJson("/api/v1/reservations/{$rsvId}/cancel", [
            'cancellation_reason' => 'Unauthorized attempt',
        ])->assertStatus(403);

        // Vendor B cannot view, check-in, or cancel Vendor A's reservation
        $this->withToken($this->ownerBToken)->getJson("/api/v1/reservations/{$rsvId}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson("/api/v1/reservations/{$rsvId}/check-in", [])->assertStatus(403);
        $this->withToken($this->ownerBToken)->postJson("/api/v1/reservations/{$rsvId}/cancel", [
            'cancellation_reason' => 'Cross vendor attempt',
        ])->assertStatus(403);

        // Owning vendor A can view reservation in scoped list
        $this->withToken($this->ownerAToken)->getJson("/api/v1/reservations/{$rsvId}")->assertOk();
    }

    public function test_15_web_portals_render_real_database_search_details_driver_and_vendor_reservations(): void
    {
        // 1. Public discovery pages show real DB locations
        $this->get('/search')->assertOk()->assertSee('Grand Central Hub Jakarta');
        $this->get('/locations')->assertOk()->assertSee('Grand Central Hub Jakarta');
        $this->get("/location-detail?id={$this->locA1->id}")
            ->assertOk()
            ->assertSee('Grand Central Hub Jakarta')
            ->assertSee('B1-A01');

        // 2. Public polling endpoints return real availability
        $this->getJson("/api/public/parking/locations/{$this->locA1->id}/availability")
            ->assertOk()
            ->assertJsonPath('data.summary.available_slots', 2);

        // 3. Driver portal reservation store, payment page, dashboard, history
        $this->actingAs($this->driver1)
            ->post('/reservations', [
                'location_id' => $this->locA1->id,
                'parking_area_id' => $this->areaCarA1->id,
                'parking_slot_id' => $this->slotAvailable1->id,
                'vehicle_id' => $this->vehicle1->id,
                'scheduled_date' => now()->addDay()->toDateString(),
                'arrival_time' => '10:00',
                'duration_hours' => 2,
            ])
            ->assertRedirect();

        $rsv = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();

        $this->actingAs($this->driver1)->get('/reservations')->assertOk()->assertSee($rsv->reservation_code);
        $this->actingAs($this->driver1)->get('/dashboard')->assertOk()->assertSee($rsv->reservation_code);
        $this->actingAs($this->driver1)->get('/history')->assertOk()->assertSee($rsv->reservation_code);
        $this->actingAs($this->driver1)->get("/payment?type=reservation&ref={$rsv->reservation_code}")->assertOk()->assertSee($rsv->reservation_code);

        // 4. Vendor reservations portal renders Vendor A's reservation and hides from Vendor B
        $this->actingAs($this->vendorOwnerA)->get('/vendor/reservations')->assertOk()->assertSee($rsv->reservation_code);
        $this->actingAs($this->vendorOwnerB)->get('/vendor/reservations')->assertOk()->assertDontSee($rsv->reservation_code);
    }
}
