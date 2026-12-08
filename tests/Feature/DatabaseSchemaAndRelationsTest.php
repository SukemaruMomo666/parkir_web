<?php

namespace Tests\Feature;

use App\Enums\DeviceConnectionStatus;
use App\Enums\DeviceOperationalStatus;
use App\Enums\GateCommandStatus;
use App\Enums\ParkingSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\TransactionStatus;
use App\Models\AuditLog;
use App\Models\DeviceCredential;
use App\Models\DeviceLog;
use App\Models\DeviceTelemetry;
use App\Models\DeviceType;
use App\Models\ExternalIntegration;
use App\Models\GateCommand;
use App\Models\GateEvent;
use App\Models\IntegrationLog;
use App\Models\Invoice;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\Notification;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\ParkingTicket;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorBilling;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseSchemaAndRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase2_migrations_can_rollback_safely_and_remigrate(): void
    {
        $this->assertTrue(Schema::hasTable('vendors'));
        $this->assertTrue(Schema::hasTable('iot_devices'));

        Artisan::call('migrate:rollback', ['--step' => 15]);

        $this->assertFalse(Schema::hasTable('vendors'));
        $this->assertFalse(Schema::hasTable('iot_devices'));
        // Existing core tables remain intact
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('vehicles'));

        Artisan::call('migrate');

        $this->assertTrue(Schema::hasTable('vendors'));
        $this->assertTrue(Schema::hasTable('iot_devices'));
    }

    public function test_all_phase2_tables_exist_in_schema(): void
    {
        $expectedTables = [
            'users', 'vehicles', 'vendors', 'roles', 'permissions', 'role_permission', 'role_user', 'vendor_user',
            'locations', 'parking_areas', 'parking_gates', 'parking_slots', 'parking_rates', 'parking_rate_histories',
            'reservations', 'parking_sessions', 'parking_tickets',
            'subscription_plans', 'subscriptions',
            'payment_methods', 'transactions', 'payments', 'payment_webhook_logs', 'invoices', 'vendor_billing',
            'device_types', 'iot_devices', 'device_credentials', 'device_logs', 'device_telemetry', 'gate_commands', 'gate_events',
            'notifications', 'audit_logs', 'external_integrations', 'integration_logs',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_foreign_key_constraints_reject_orphan_records(): void
    {
        $this->expectException(QueryException::class);

        Location::withoutVendorScope()->create([
            'vendor_id' => 999999,
            'code' => 'LOC-ORPHAN-01',
            'name' => 'Orphan Location',
            'slug' => 'orphan-location',
            'address' => 'Jl. Invalid',
            'city' => 'Jakarta',
        ]);
    }

    public function test_vendor_location_infrastructure_and_parking_session_with_immutable_rate_snapshot(): void
    {
        $vendor = Vendor::create([
            'code' => 'vdr-test-01',
            'name' => 'PT Parkir Nusantara',
            'slug' => 'pt-parkir-nusantara',
            'city' => 'Jakarta Selatan',
            'status' => 'active',
        ]);

        $location = Location::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'code' => 'LOC-JKT-01',
            'name' => 'Mall XYZ Jakarta',
            'slug' => 'mall-xyz-jakarta',
            'address' => 'Jl. M.H. Thamrin No. 1',
            'city' => 'Jakarta Pusat',
            'province' => 'DKI Jakarta',
            'latitude' => -6.1931250,
            'longitude' => 106.8218100,
            'total_capacity' => 500,
            'status' => 'operational',
        ]);

        $area = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'code' => 'B1-ZONE-A',
            'name' => 'Basement 1 Zone A',
            'floor_label' => 'B1',
            'zone_type' => 'regular',
            'capacity' => 100,
        ]);

        $slot = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_area_id' => $area->id,
            'slot_code' => 'B1-A01',
            'vehicle_type' => 'car',
            'occupancy_status' => 'available',
        ]);

        $entryGate = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_area_id' => $area->id,
            'code' => 'GATE-IN-01',
            'name' => 'Main Entry Gate',
            'direction' => 'entry',
        ]);

        $exitGate = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_area_id' => $area->id,
            'code' => 'GATE-OUT-01',
            'name' => 'Main Exit Gate',
            'direction' => 'exit',
        ]);

        $rate = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'name' => 'Tarif Mobil Reguler',
            'vehicle_type' => 'car',
            'pricing_model' => 'progressive',
            'base_duration_minutes' => 120,
            'base_fee' => 8000,
            'hourly_fee' => 4000,
            'reservation_fee' => 5000,
        ]);

        $driver = User::create([
            'name' => 'Driver One',
            'email' => 'driver.one@example.com',
            'password' => Hash::make('secret123'),
            'account_type' => 'Driver',
            'role' => 'Registered Driver',
            'status' => 'Active',
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $driver->id,
            'plate_number' => 'B 1234 XYZ',
            'type' => 'car',
            'make' => 'Toyota',
            'model' => 'Avanza',
            'is_default' => true,
        ]);

        $this->assertEquals('B1234XYZ', $vehicle->plate_normalized);

        $reservation = Reservation::withoutVendorScope()->create([
            'reservation_code' => 'RSV-20261208-0001',
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_area_id' => $area->id,
            'parking_slot_id' => $slot->id,
            'user_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'parking_rate_id' => $rate->id,
            'plate_number' => $vehicle->plate_number,
            'vehicle_type' => 'car',
            'scheduled_start_at' => now()->addHour(),
            'scheduled_end_at' => now()->addHours(3),
            'parking_fee' => 8000,
            'reservation_fee' => 5000,
            'total_amount' => 13000,
            'rate_snapshot_json' => ParkingSession::captureRateSnapshot($rate),
            'status' => ReservationStatus::Confirmed,
        ]);

        $session = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-20261208-0001',
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_area_id' => $area->id,
            'parking_slot_id' => $slot->id,
            'entry_gate_id' => $entryGate->id,
            'exit_gate_id' => $exitGate->id,
            'user_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'parking_rate_id' => $rate->id,
            'reservation_id' => $reservation->id,
            'plate_number' => $vehicle->plate_number,
            'vehicle_type' => 'car',
            'entry_method' => 'anpr',
            'entered_at' => now(),
            'rate_snapshot_json' => ParkingSession::captureRateSnapshot($rate),
            'calculated_fee' => 12000,
            'total_fee' => 12000,
            'status' => ParkingSessionStatus::Active,
            'payment_status' => 'unpaid',
        ]);

        $ticket = ParkingTicket::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'parking_session_id' => $session->id,
            'ticket_code' => 'TKT-20261208-0001',
            'qr_payload' => 'NP|TKT-20261208-0001|SES-20261208-0001',
            'issued_at' => now(),
        ]);

        // Vendor changes the tariff later; historical session snapshot must remain unchanged
        $rate->update(['base_fee' => 25000, 'hourly_fee' => 15000]);

        $freshSession = $session->fresh();
        $this->assertEquals(8000, $freshSession->rate_snapshot_json['base_fee']);
        $this->assertEquals(4000, $freshSession->rate_snapshot_json['hourly_fee']);
        $this->assertEquals($vendor->id, $location->vendor->id);
        $this->assertCount(1, $vendor->locations);
        $this->assertCount(1, $location->parkingAreas);
        $this->assertCount(2, $location->parkingGates);
        $this->assertCount(1, $area->parkingSlots);
        $this->assertCount(1, $location->parkingRates);
        $this->assertEquals($driver->id, $freshSession->user->id);
        $this->assertEquals($vehicle->id, $freshSession->vehicle->id);
        $this->assertEquals($entryGate->id, $freshSession->entryGate->id);
        $this->assertEquals($exitGate->id, $freshSession->exitGate->id);
        $this->assertEquals($ticket->id, $freshSession->ticket->id);
    }

    public function test_transactions_payments_idempotency_and_webhook_only_settlement(): void
    {
        $vendor = Vendor::create([
            'code' => 'vdr-pay-01',
            'name' => 'PT Bayar Parkir',
            'slug' => 'pt-bayar-parkir',
        ]);

        $location = Location::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'code' => 'LOC-PAY-01',
            'name' => 'Plaza Pay',
            'slug' => 'plaza-pay',
            'address' => 'Jl. Sudirman',
            'city' => 'Jakarta',
        ]);

        $rate = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'name' => 'Standard',
            'base_fee' => 10000,
        ]);

        $driver = User::create([
            'name' => 'Pay Driver',
            'email' => 'pay.driver@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $session = ParkingSession::withoutVendorScope()->create([
            'session_code' => 'SES-PAY-0001',
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'user_id' => $driver->id,
            'parking_rate_id' => $rate->id,
            'plate_number' => 'B 4444 PAY',
            'entered_at' => now()->subHour(),
            'rate_snapshot_json' => $rate->toSnapshot(),
            'total_fee' => 10000,
        ]);

        $method = PaymentMethod::withoutVendorScope()->create([
            'vendor_id' => null,
            'code' => 'qris',
            'name' => 'QRIS',
            'processing_type' => 'qr_code',
        ]);

        $trx = Transaction::withoutVendorScope()->create([
            'transaction_reference' => 'TRX-UNIQUE-001',
            'idempotency_key' => 'idem-trx-001',
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'user_id' => $driver->id,
            'parking_session_id' => $session->id,
            'payment_method_id' => $method->id,
            'gross_amount' => 10000,
            'platform_fee_amount' => 500,
            'vendor_net_amount' => 9500,
            'status' => TransactionStatus::Pending,
        ]);

        $payment = Payment::withoutVendorScope()->create([
            'payment_reference' => 'PAY-001',
            'idempotency_key' => 'idem-pay-001',
            'vendor_id' => $vendor->id,
            'transaction_id' => $trx->id,
            'payment_method_id' => $method->id,
            'gateway_provider' => 'midtrans_qris',
            'amount' => 10000,
            'status' => PaymentStatus::AwaitingPayment,
            'qr_payload' => '000201010212...',
        ]);

        // Unverified frontend settlement claim must be rejected
        try {
            $payment->rejectUntrustedClientSettlement();
            $this->fail('Expected DomainException was not thrown.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('unverified client payload', $e->getMessage());
        }

        // Duplicate idempotency_key on Payment must be rejected by DB unique constraint
        $duplicateRejected = false;
        try {
            Payment::withoutVendorScope()->create([
                'payment_reference' => 'PAY-002',
                'idempotency_key' => 'idem-pay-001',
                'vendor_id' => $vendor->id,
                'transaction_id' => $trx->id,
                'gateway_provider' => 'midtrans_qris',
                'amount' => 10000,
            ]);
        } catch (QueryException) {
            $duplicateRejected = true;
        }
        $this->assertTrue($duplicateRejected, 'Duplicate payment idempotency_key should fail unique constraint.');

        // Verified webhook settles both Payment and Transaction idempotently
        $settled = $payment->markSettledFromWebhook('EXT-GW-998877', ['status_code' => '200']);
        $this->assertEquals(PaymentStatus::Settled, $settled->status);
        $this->assertTrue($settled->verified_by_webhook);
        $this->assertEquals(TransactionStatus::Paid, $trx->fresh()->status);

        // Invoice & VendorBilling relations
        $plan = SubscriptionPlan::create([
            'code' => 'business',
            'name' => 'Business',
            'monthly_price' => 4500000,
        ]);
        $subscription = Subscription::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'subscription_plan_id' => $plan->id,
            'starts_at' => now(),
        ]);
        $invoice = Invoice::withoutVendorScope()->create([
            'invoice_number' => 'INV-202612-001',
            'vendor_id' => $vendor->id,
            'user_id' => $driver->id,
            'transaction_id' => $trx->id,
            'subscription_id' => $subscription->id,
            'total_amount' => 10000,
            'status' => 'paid',
        ]);
        $billing = VendorBilling::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'subscription_id' => $subscription->id,
            'invoice_id' => $invoice->id,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'subscription_amount' => 4500000,
            'platform_commission_amount' => 500,
            'total_due' => 4500500,
        ]);

        $this->assertEquals($trx->id, $invoice->transaction->id);
        $this->assertEquals($subscription->id, $billing->subscription->id);
    }

    public function test_iot_devices_credentials_logs_telemetry_gate_commands_and_system_tables(): void
    {
        $vendor = Vendor::create([
            'code' => 'vdr-iot-01',
            'name' => 'PT IoT Parkir',
            'slug' => 'pt-iot-parkir',
        ]);

        $location = Location::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'code' => 'LOC-IOT-01',
            'name' => 'IoT Hub Mall',
            'slug' => 'iot-hub-mall',
            'address' => 'Jl. Gatot Subroto',
            'city' => 'Jakarta',
        ]);

        $gate = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'code' => 'GATE-01',
            'name' => 'Exit Gate 01',
            'direction' => 'exit',
        ]);

        $deviceType = DeviceType::create([
            'code' => 'esp32_cam_ov5640',
            'name' => 'ESP32-S3 CAM OV5640',
            'category' => 'camera_controller',
        ]);

        $device = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'gate_id' => $gate->id,
            'device_type_id' => $deviceType->id,
            'device_code' => 'ESP32S3-IOT01-01',
            'device_name' => 'Exit Camera Controller',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-ESP32S3-0001',
            'connection_status' => DeviceConnectionStatus::Online,
            'operational_status' => DeviceOperationalStatus::Maintenance,
            'last_seen_at' => now(),
            'firmware_version' => '1.4.2',
        ]);

        $this->assertTrue($device->isOnline());
        $this->assertFalse($device->isOperational());

        $issued = DeviceCredential::issueForDevice($device);
        $credential = $issued['credential'];
        $plaintext = $issued['plaintext'];

        $this->assertNotEquals($plaintext, $credential->secret_hash);
        $this->assertTrue($credential->verifySecret($plaintext));
        $this->assertFalse($credential->verifySecret('wrong-secret'));

        $log = DeviceLog::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'iot_device_id' => $device->id,
            'gate_id' => $gate->id,
            'log_level' => 'info',
            'event_type' => 'qr_scan',
            'message' => 'Scanned exit QR ticket',
            'logged_at' => now(),
        ]);

        $telemetry = DeviceTelemetry::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'iot_device_id' => $device->id,
            'gate_id' => $gate->id,
            'cpu_temp' => 48.50,
            'free_heap' => 182400,
            'rssi' => -54,
            'sensor_state' => 'clear',
            'servo_angle' => 0,
            'recorded_at' => now(),
        ]);

        $command = GateCommand::withoutVendorScope()->create([
            'command_uuid' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'gate_id' => $gate->id,
            'iot_device_id' => $device->id,
            'command_type' => 'open',
            'source' => 'flutter_app',
            'reason' => 'Manual verification complete',
            'status' => GateCommandStatus::Queued,
            'issued_at' => now(),
        ]);

        $event = GateEvent::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'gate_id' => $gate->id,
            'iot_device_id' => $device->id,
            'event_type' => 'magnetic_cleared',
            'plate_number' => 'B 1234 XYZ',
            'confidence_score' => 98.40,
            'occurred_at' => now(),
        ]);

        $notification = Notification::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'portal_scope' => 'vendor',
            'category' => 'iot',
            'title' => 'Device in Maintenance',
            'message' => 'Gate 01 controller switched to maintenance.',
        ]);

        $audit = AuditLog::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'action' => 'gate.command.issued',
            'auditable_type' => GateCommand::class,
            'auditable_id' => $command->id,
            'new_values' => ['command_type' => 'open'],
            'created_at' => now(),
        ]);

        $integration = ExternalIntegration::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'integration_code' => 'EXT-POS-01',
            'name' => 'Legacy Barrier POS Bridge',
            'provider_type' => 'legacy_manless',
            'adapter_type' => 'local_bridge',
            'status' => 'active',
        ]);

        $intLog = IntegrationLog::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'external_integration_id' => $integration->id,
            'direction' => 'inbound',
            'event_type' => 'ticket_sync',
            'http_status' => 200,
            'status' => 'success',
            'logged_at' => now(),
        ]);

        $this->assertEquals($device->id, $log->iotDevice->id);
        $this->assertEquals($device->id, $telemetry->iotDevice->id);
        $this->assertEquals($gate->id, $command->gate->id);
        $this->assertEquals($gate->id, $event->gate->id);
        $this->assertEquals($vendor->id, $notification->vendor->id);
        $this->assertEquals($command->id, $audit->auditable_id);
        $this->assertEquals($integration->id, $intLog->externalIntegration->id);
    }
}
