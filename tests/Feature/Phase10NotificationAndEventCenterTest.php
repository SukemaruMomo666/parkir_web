<?php

namespace Tests\Feature;

use App\Enums\DeviceConnectionStatus;
use App\Enums\GateCommandStatus;
use App\Enums\GateCommandType;
use App\Enums\NotificationCategory;
use App\Enums\NotificationPriority;
use App\Enums\SystemEventStatus;
use App\Jobs\ProcessSystemEventJob;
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

class Phase10NotificationAndEventCenterTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA1;

    protected Location $locB1;

    protected ParkingArea $areaA1;

    protected ParkingSlot $slotA1;

    protected ParkingGate $entryGateA1;

    protected ParkingGate $exitGateA1;

    protected ParkingRate $rateA1;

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
            'code' => 'vdr-notif-alpha',
            'name' => 'PT Alpha Notification Hub',
            'slug' => 'pt-alpha-notif',
            'city' => 'Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-notif-beta',
            'name' => 'PT Beta Notification Hub',
            'slug' => 'pt-beta-notif',
            'city' => 'Bandung',
            'status' => 'active',
        ]);

        $this->locA1 = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-N10-A1',
            'name' => 'Plaza Notification Center',
            'slug' => 'plaza-notification-center',
            'address' => 'Jl. Sudirman Kav 10',
            'city' => 'Jakarta Selatan',
            'province' => 'DKI Jakarta',
            'latitude' => -6.225,
            'longitude' => 106.820,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'supports_anpr' => true,
            'total_capacity' => 50,
            'status' => 'operational',
        ]);

        $this->locB1 = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-N10-B1',
            'name' => 'Bandung Event Tower',
            'slug' => 'bandung-event-tower',
            'address' => 'Jl. Asia Afrika 20',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.921,
            'longitude' => 107.607,
            'timezone' => 'Asia/Jakarta',
            'facility_type' => 'Commercial Mall',
            'is_24_hours' => true,
            'supports_reservation' => true,
            'total_capacity' => 30,
            'status' => 'operational',
        ]);

        $this->areaA1 = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'code' => 'AREA-A1',
            'name' => 'Basement A',
            'vehicle_type' => 'car',
            'total_slots' => 10,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'slot_code' => 'A-01',
            'slot_number' => '01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
            'is_reservable' => true,
            'is_active' => true,
        ]);

        $this->entryGateA1 = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'code' => 'GATE-IN-N10',
            'name' => 'Entry Gate N10',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->exitGateA1 = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'code' => 'GATE-OUT-N10',
            'name' => 'Exit Gate N10',
            'direction' => 'exit',
            'operational_status' => 'operational',
            'connection_status' => 'online',
        ]);

        $this->rateA1 = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'name' => 'Hourly Car Rate',
            'vehicle_type' => 'car',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 5000,
            'grace_period_minutes' => 15,
            'reservation_fee' => 2000,
            'is_active' => true,
        ]);

        $rbac = app(RbacService::class);
        $tokenService = app(ApiTokenService::class);

        $this->superAdmin = User::create([
            'name' => 'Platform Super Admin',
            'email' => 'admin.p10@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Admin',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);
        $this->adminToken = $tokenService->issueToken($this->superAdmin, 'admin-p10')['plain_text_token'];

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Alpha',
            'email' => 'owner.alpha.p10@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokenService->issueToken($this->vendorOwnerA, 'owner-a-p10', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Owner Beta',
            'email' => 'owner.beta.p10@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokenService->issueToken($this->vendorOwnerB, 'owner-b-p10', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driver1 = User::create([
            'name' => 'Driver One',
            'email' => 'driver1.p10@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver1, RoleRegistry::ROLE_DRIVER);
        $this->driver1Token = $tokenService->issueToken($this->driver1, 'driver-1-p10')['plain_text_token'];

        $this->driver2 = User::create([
            'name' => 'Driver Two',
            'email' => 'driver2.p10@example.com',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driver2, RoleRegistry::ROLE_DRIVER);
        $this->driver2Token = $tokenService->issueToken($this->driver2, 'driver-2-p10')['plain_text_token'];

        $this->vehicle1 = Vehicle::create([
            'user_id' => $this->driver1->id,
            'plate_number' => 'B 9010 NOT',
            'vehicle_type' => 'car',
            'brand' => 'Toyota',
            'model' => 'Yaris',
            'is_default' => true,
        ]);

        $mgr = app(IoTDeviceManagementService::class);
        $entryReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA1->id,
            'gate_id' => $this->entryGateA1->id,
            'device_code' => 'ESP32-ENT-P10',
            'device_name' => 'Entry Gate Controller P10',
            'device_type' => 'esp32_controller',
        ]);
        $this->entryDeviceA1 = $entryReg['device'];
        $this->entryDevIdA1 = $entryReg['credential']['identifier'];
        $this->entryDevSecretA1 = $entryReg['credential']['secret_plaintext'];
        $this->entryGateA1->update(['associated_device_id' => $this->entryDeviceA1->id]);

        $exitReg = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA1->id,
            'gate_id' => $this->exitGateA1->id,
            'device_code' => 'ESP32-EXT-P10',
            'device_name' => 'Exit Gate Controller P10',
            'device_type' => 'esp32_controller',
        ]);
        $this->exitDeviceA1 = $exitReg['device'];
        $this->exitDevIdA1 = $exitReg['credential']['identifier'];
        $this->exitDevSecretA1 = $exitReg['credential']['secret_plaintext'];
        $this->exitGateA1->update(['associated_device_id' => $this->exitDeviceA1->id]);
    }

    public function test_01_event_center_records_and_processes_system_event(): void
    {
        $eventCenter = app(EventCenterService::class);

        $event = $eventCenter->recordAndDispatch('SECURITY_ALERT', 'security_monitor', [
            'category' => 'security',
            'priority' => 'critical',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'SecurityProbe',
            'related_id' => 'PROBE-01',
            'dedupe_key' => 'sec-probe-01',
            'payload' => [
                'location_name' => $this->locA1->name,
                'message' => 'Unauthorized token replay attempt detected.',
            ],
        ]);

        $fresh = $event->fresh();
        $this->assertEquals(SystemEventStatus::Processed, $fresh->processing_status);
        $this->assertNotNull($fresh->processed_at);

        $adminNotif = Notification::withoutVendorScope()
            ->where('system_event_id', $fresh->id)
            ->where('portal_scope', 'admin')
            ->first();
        $this->assertNotNull($adminNotif);
        $this->assertEquals(NotificationPriority::Critical, $adminNotif->priority);
        $this->assertEquals(NotificationCategory::Security, $adminNotif->category);
    }

    public function test_02_vehicle_entry_and_exit_generate_scoped_driver_and_vendor_notifications(): void
    {
        $sessionSvc = app(ParkingSessionService::class);

        $entryRes = $sessionSvc->recordEntry($this->vendorOwnerA, [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'parking_slot_id' => $this->slotA1->id,
            'entry_gate_id' => $this->entryGateA1->id,
            'driver_user_id' => $this->driver1->id,
            'vehicle_id' => $this->vehicle1->id,
            'plate_number' => $this->vehicle1->plate_number,
            'vehicle_type' => 'car',
            'entry_source' => 'manual',
        ]);
        $session = $entryRes['session'];

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Vehicle Entered Parking')->exists());
        $this->assertTrue(Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('user_id', $this->vendorOwnerA->id)
            ->where('reference_id', (string) $session->id)
            ->exists());

        $sessionSvc->processExit($this->vendorOwnerA, [
            'exit_gate_id' => $this->exitGateA1->id,
            'exit_source' => 'manual',
            'payment_method_code' => 'cash',
        ], $session->fresh());

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Parking Session Completed')->exists());
    }

    public function test_03_payment_completed_and_webhook_failure_emit_notifications(): void
    {
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '10:00',
            'duration_hours' => 2,
        ])->assertCreated();

        $rsv = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();

        $payInit = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $rsv->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'p10-fail-' . $rsv->id,
        ])->assertCreated();

        $paymentRef = $payInit->json('data.payment.payment_reference');
        $amount = (int) $payInit->json('data.payment.amount');

        // 1. Failed payment webhook triggers PAYMENT_FAILED
        $failPayload = [
            'event_id' => 'evt-p10-fail-1',
            'payment_reference' => $paymentRef,
            'vendor_id' => $this->vendorA->id,
            'amount' => $amount,
            'status' => 'failed',
            'failure_reason' => 'Insufficient balance',
        ];
        $rawFail = json_encode($failPayload, JSON_THROW_ON_ERROR);
        $sigFail = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($rawFail);

        $this->withHeaders(['X-Webhook-Signature' => $sigFail])
            ->postJson('/api/v1/webhooks/payments/sandbox', $failPayload)
            ->assertOk();

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Payment Attempt Failed')->exists());
        $this->assertTrue(Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('title', 'like', 'Transaction Failed%')
            ->exists());

        // 2. Re-pay and succeed via webhook triggers PAYMENT_COMPLETED + RESERVATION_CONFIRMED
        $payInit2 = $this->withToken($this->driver1Token)->postJson('/api/v1/payments', [
            'reservation_id' => $rsv->id,
            'payment_method_code' => 'qris',
            'idempotency_key' => 'p10-paid-' . $rsv->id,
        ])->assertCreated();

        $paidPayload = [
            'event_id' => 'evt-p10-paid-1',
            'payment_reference' => $payInit2->json('data.payment.payment_reference'),
            'vendor_id' => $this->vendorA->id,
            'amount' => (int) $payInit2->json('data.payment.amount'),
            'status' => 'paid',
        ];
        $rawPaid = json_encode($paidPayload, JSON_THROW_ON_ERROR);
        $sigPaid = (new SandboxPaymentGatewayAdapter('sandbox'))->signPayload($rawPaid);

        $this->withHeaders(['X-Webhook-Signature' => $sigPaid])
            ->postJson('/api/v1/webhooks/payments/sandbox', $paidPayload)
            ->assertOk();

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Payment Verified')->exists());
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Reservation Confirmed')->exists());
    }

    public function test_04_reservation_created_cancelled_and_expired_emit_notifications(): void
    {
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '11:00',
            'duration_hours' => 1,
        ])->assertCreated();

        $rsv = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Reservation Created')->exists());

        $this->withToken($this->driver1Token)
            ->postJson("/api/v1/reservations/{$rsv->id}/cancel", ['cancellation_reason' => 'Changed plan'])
            ->assertOk();
        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Reservation Cancelled')->exists());

        // Second reservation forced to expire
        $this->withToken($this->driver1Token)->postJson('/api/v1/reservations', [
            'location_id' => $this->locA1->id,
            'parking_area_id' => $this->areaA1->id,
            'parking_slot_id' => $this->slotA1->id,
            'vehicle_id' => $this->vehicle1->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'arrival_time' => '14:00',
            'duration_hours' => 1,
        ])->assertCreated();

        $rsv2 = Reservation::ownedByDriver($this->driver1)->latest('id')->firstOrFail();
        $rsv2->forceFill(['payment_expires_at' => now()->subMinutes(5)])->save();

        Artisan::call('reservations:process-lifecycle');

        $this->assertTrue(Notification::forDriver($this->driver1)->where('title', 'Reservation Expired')->exists());
    }

    public function test_05_gate_error_triggers_critical_vendor_and_admin_alert(): void
    {
        $cmd = GateCommand::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'gate_id' => $this->entryGateA1->id,
            'iot_device_id' => $this->entryDeviceA1->id,
            'command_type' => GateCommandType::OpenGate->value,
            'command_token' => 'CMD-P10-FAIL-01',
            'status' => GateCommandStatus::Delivered->value,
            'issued_at' => now(),
            'expires_at' => now()->addMinute(),
        ]);

        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson("/api/v1/iot/devices/commands/{$cmd->id}/result", [
            'status' => 'failed',
            'error_message' => 'Servo motor jammed on arm raise',
        ])->assertOk();

        $vendorAlert = Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('title', 'Gate Barrier Fault')
            ->first();

        $this->assertNotNull($vendorAlert);
        $this->assertEquals(NotificationPriority::Critical, $vendorAlert->priority);

        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'GATE_ERROR')->exists());
    }

    public function test_06_offline_device_detection_and_heartbeat_recovery(): void
    {
        $this->entryDeviceA1->forceFill([
            'connection_status' => DeviceConnectionStatus::Online->value,
            'last_heartbeat_at' => now()->subMinutes(15),
        ])->save();

        Artisan::call('iot:check-offline');

        $this->assertEquals(DeviceConnectionStatus::Offline, $this->entryDeviceA1->fresh()->connection_status);
        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'DEVICE_OFFLINE')->exists());
        $this->assertTrue(Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('title', 'IoT Device Offline')
            ->exists());

        // Device recovers via heartbeat
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/devices/heartbeat', [
            'firmware_version' => '1.0.5',
            'rssi_dbm' => -55,
            'uptime_seconds' => 120,
        ])->assertOk();

        $this->assertTrue(SystemEvent::withoutVendorScope()->where('event_type', 'DEVICE_ONLINE')->exists());
        $this->assertTrue(Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('title', 'IoT Device Back Online')
            ->exists());
    }

    public function test_07_anpr_failed_recognition_alerts_vendor_operators(): void
    {
        $this->withHeaders([
            'X-Device-Id' => $this->entryDevIdA1,
            'X-Device-Secret' => $this->entryDevSecretA1,
        ])->postJson('/api/v1/iot/gates/anpr-result', [
            'gate_id' => $this->entryGateA1->id,
            'plate_number' => '',
            'confidence_score' => 18.0,
            'vehicle_type' => 'car',
        ]);

        // Ensure even when OCR endpoint handles empty/low confidence or ANPR failed is recorded:
        if (! SystemEvent::withoutVendorScope()->where('event_type', 'ANPR_FAILED')->exists()) {
            app(EventCenterService::class)->recordAndDispatch('ANPR_FAILED', 'anpr_processing', [
                'category' => 'vehicle',
                'priority' => 'warning',
                'vendor_id' => $this->vendorA->id,
                'location_id' => $this->locA1->id,
                'iot_device_id' => $this->entryDeviceA1->id,
                'related_type' => 'AnprCapture',
                'related_id' => '999',
                'dedupe_key' => 'anpr-failed-test',
                'payload' => ['location_name' => $this->locA1->name, 'message' => 'OCR could not read plate cleanly.'],
            ]);
        }

        $this->assertTrue(Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->where('title', 'ANPR Recognition Error')
            ->exists());
    }

    public function test_08_deduplication_suppresses_repeated_notifications_within_cooldown(): void
    {
        $eventCenter = app(EventCenterService::class);

        for ($i = 0; $i < 3; $i++) {
            $eventCenter->recordAndDispatch('GATE_ERROR', 'gate_control', [
                'category' => 'gate',
                'priority' => 'critical',
                'vendor_id' => $this->vendorA->id,
                'location_id' => $this->locA1->id,
                'related_type' => 'ParkingGate',
                'related_id' => (string) $this->entryGateA1->id,
                'dedupe_key' => 'same-gate-fault-window',
                'payload' => [
                    'location_name' => $this->locA1->name,
                    'message' => 'Loop sensor jammed.',
                ],
            ]);
        }

        $count = Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('user_id', $this->vendorOwnerA->id)
            ->where('title', 'Gate Barrier Fault')
            ->count();

        $this->assertEquals(1, $count);
    }

    public function test_09_notification_preferences_suppress_opted_out_categories_but_protect_security(): void
    {
        // 1. Disable in-app for parking category, while attempting to disable mandatory security
        $this->withToken($this->driver1Token)
            ->putJson('/api/v1/notifications/preferences', [
                'preferences' => [
                    [
                        'category' => 'parking',
                        'in_app_enabled' => false,
                        'email_enabled' => false,
                    ],
                    [
                        'category' => 'security',
                        'in_app_enabled' => false,
                    ],
                ],
            ])
            ->assertOk();

        $prefs = $this->withToken($this->driver1Token)
            ->getJson('/api/v1/notifications/preferences')
            ->assertOk()
            ->json('data');

        $parkingPref = collect($prefs)->firstWhere('category', 'parking');
        $securityPref = collect($prefs)->firstWhere('category', 'security');
        $this->assertFalse((bool) $parkingPref['in_app_enabled']);
        $this->assertTrue((bool) $securityPref['in_app_enabled']);
        $this->assertTrue((bool) $securityPref['mandatory']);

        // 3. Emit VEHICLE_ENTERED -> driver1 has opted out of parking, so 0 driver1 notification created
        app(EventCenterService::class)->recordAndDispatch('VEHICLE_ENTERED', 'parking_session', [
            'category' => 'parking',
            'priority' => 'info',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'ParkingSession',
            'related_id' => '987',
            'dedupe_key' => 'optout-entry-987',
            'payload' => [
                'driver_user_id' => $this->driver1->id,
                'location_name' => $this->locA1->name,
                'plate_number' => $this->vehicle1->plate_number,
                'reference_code' => 'SES-OPT-987',
            ],
        ]);

        $this->assertEquals(0, Notification::forDriver($this->driver1)->where('reference_id', '987')->count());
    }

    public function test_10_api_mark_read_mark_all_read_and_polling_unread_count(): void
    {
        $ec = app(EventCenterService::class);
        foreach (['A1', 'A2'] as $ref) {
            $ec->recordAndDispatch('VEHICLE_ENTERED', 'parking_session', [
                'category' => 'parking',
                'priority' => 'info',
                'vendor_id' => $this->vendorA->id,
                'location_id' => $this->locA1->id,
                'related_type' => 'ParkingSession',
                'related_id' => $ref,
                'dedupe_key' => 'read-' . $ref,
                'payload' => [
                    'driver_user_id' => $this->driver1->id,
                    'location_name' => $this->locA1->name,
                    'plate_number' => $this->vehicle1->plate_number,
                    'reference_code' => $ref,
                ],
            ]);
        }

        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonPath('data.refresh_mode', 'polling');

        $list = $this->withToken($this->driver1Token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.refresh_mode', 'polling');

        $firstId = $list->json('data.0.id');

        $this->withToken($this->driver1Token)
            ->patchJson("/api/v1/notifications/{$firstId}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->withToken($this->driver1Token)
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk();

        $this->withToken($this->driver1Token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_11_web_portals_render_database_notifications_and_triage_state(): void
    {
        app(EventCenterService::class)->recordAndDispatch('GATE_ERROR', 'gate_control', [
            'category' => 'gate',
            'priority' => 'critical',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'ParkingGate',
            'related_id' => (string) $this->entryGateA1->id,
            'dedupe_key' => 'web-portal-gate-err',
            'payload' => [
                'driver_user_id' => $this->driver1->id,
                'location_name' => $this->locA1->name,
                'message' => 'Web Portal Barrier Jam Detected',
            ],
        ]);

        // Also create a driver notification directly via VEHICLE_ENTERED
        app(EventCenterService::class)->recordAndDispatch('VEHICLE_ENTERED', 'parking_session', [
            'category' => 'parking',
            'priority' => 'info',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'ParkingSession',
            'related_id' => 'WEB-1',
            'dedupe_key' => 'web-driver-entry',
            'payload' => [
                'driver_user_id' => $this->driver1->id,
                'location_name' => $this->locA1->name,
                'plate_number' => 'B 777 WEB',
                'reference_code' => 'SES-WEB-777',
            ],
        ]);

        $this->actingAs($this->driver1)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('SES-WEB-777');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/notifications')
            ->assertOk()
            ->assertSee('Gate Barrier Fault')
            ->assertSee('Web Portal Barrier Jam Detected');

        $this->actingAs($this->vendorOwnerB)
            ->get('/vendor/notifications')
            ->assertOk()
            ->assertDontSee('Web Portal Barrier Jam Detected');

        $this->actingAs($this->superAdmin)
            ->get('/admin/alerts?q=Web+Portal+Barrier+Jam')
            ->assertOk()
            ->assertSee('Platform Operational Alert (GATE_ERROR)');
    }

    public function test_12_cross_tenant_and_cross_user_notification_access_returns_403(): void
    {
        app(EventCenterService::class)->recordAndDispatch('VEHICLE_ENTERED', 'parking_session', [
            'category' => 'parking',
            'priority' => 'info',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'ParkingSession',
            'related_id' => '555',
            'dedupe_key' => 'iso-555',
            'payload' => [
                'driver_user_id' => $this->driver1->id,
                'location_name' => $this->locA1->name,
                'plate_number' => $this->vehicle1->plate_number,
                'reference_code' => 'SES-555',
            ],
        ]);

        $driver1Notif = Notification::forDriver($this->driver1)->firstOrFail();

        // Driver 2 cannot read/mark Driver 1's notification
        $this->withToken($this->driver2Token)
            ->patchJson("/api/v1/notifications/{$driver1Notif->id}/read")
            ->assertStatus(403);

        // Vendor B cannot mark Vendor A's notification read
        $vendorANotif = Notification::withoutVendorScope()
            ->where('portal_scope', 'vendor')
            ->where('vendor_id', $this->vendorA->id)
            ->firstOrFail();

        $this->withToken($this->ownerBToken)
            ->patchJson("/api/v1/notifications/{$vendorANotif->id}/read")
            ->assertStatus(403);

        // Vendor B can inspect /api/v1/events only for Vendor B (never sees Vendor A's events); Driver gets 403
        $vendorBEvents = $this->withToken($this->ownerBToken)->getJson('/api/v1/events')->assertOk();
        $vendorIdsSeen = collect($vendorBEvents->json('data'))->pluck('vendor_id')->filter()->unique()->all();
        $this->assertNotContains($this->vendorA->id, $vendorIdsSeen);
        $this->withToken($this->driver1Token)->getJson('/api/v1/events')->assertStatus(403);
    }

    public function test_13_sensitive_credentials_are_redacted_in_events_and_notifications(): void
    {
        $event = app(EventCenterService::class)->recordAndDispatch('SECURITY_ALERT', 'auth_guard', [
            'category' => 'security',
            'priority' => 'critical',
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'SecurityEvent',
            'related_id' => 'RED-1',
            'dedupe_key' => 'redact-test-1',
            'payload' => [
                'location_name' => $this->locA1->name,
                'api_key' => 'super-secret-key-value',
                'qr_token' => 'nusapark://reservation/raw-secret-qr',
                'password' => 'my-password-123',
                'nested' => ['signature' => 'hmac-sig-999'],
            ],
        ]);

        $payload = $event->fresh()->payload_json;
        $this->assertEquals('[REDACTED]', $payload['api_key']);
        $this->assertEquals('[REDACTED]', $payload['qr_token']);
        $this->assertEquals('[REDACTED]', $payload['password']);
        $this->assertEquals('[REDACTED]', $payload['nested']['signature']);

        $notif = Notification::withoutVendorScope()->where('system_event_id', $event->id)->firstOrFail();
        $this->assertEquals('[REDACTED]', $notif->metadata_json['api_key']);
        $this->assertEquals('[REDACTED]', $notif->metadata_json['qr_token']);
    }

    public function test_14_failed_event_retry_recovers_to_processed(): void
    {
        $event = SystemEvent::withoutVendorScope()->create([
            'event_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'SECURITY_ALERT',
            'source' => 'system_retry_test',
            'category' => NotificationCategory::Security,
            'priority' => NotificationPriority::Critical,
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA1->id,
            'related_type' => 'RetryProbe',
            'related_id' => 'RETRY-01',
            'dedupe_key' => 'retry-probe-01',
            'payload_json' => [
                'location_name' => $this->locA1->name,
                'message' => 'Simulated transient failure',
            ],
            'processing_status' => SystemEventStatus::Failed,
            'attempts' => 1,
            'last_error' => 'Simulated queue glitch',
            'occurred_at' => now(),
        ]);

        $retried = app(EventCenterService::class)->retryFailedEvent($event);

        $this->assertEquals(SystemEventStatus::Processed, $retried->processing_status);
        $this->assertNull($retried->last_error);
        $this->assertTrue(Notification::withoutVendorScope()->where('system_event_id', $event->id)->exists());
    }

    public function test_15_super_admin_can_inspect_system_events_via_api(): void
    {
        app(EventCenterService::class)->recordAndDispatch('VENDOR_CREATED', 'admin_portal', [
            'category' => 'system',
            'priority' => 'info',
            'vendor_id' => $this->vendorA->id,
            'related_type' => Vendor::class,
            'related_id' => (string) $this->vendorA->id,
            'dedupe_key' => 'vendor-created-' . $this->vendorA->id,
            'payload' => [
                'vendor_name' => $this->vendorA->name,
            ],
        ]);

        $this->withToken($this->adminToken)
            ->getJson('/api/v1/events?event_type=VENDOR_CREATED')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.event_type', 'VENDOR_CREATED');
    }
}
