<?php

namespace Tests\Feature;

use App\Enums\AnprProcessingStatus;
use App\Enums\AnprReviewStatus;
use App\Jobs\ProcessAnprCaptureJob;
use App\Models\AnprCapture;
use App\Models\AnprRecognition;
use App\Models\GateCommand;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingSession;
use App\Models\ParkingSlot;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\Anpr\AnprProcessingService;
use App\Services\Anpr\PlateNormalizationService;
use App\Services\Auth\ApiTokenService;
use App\Services\Auth\RbacService;
use App\Services\IoT\IoTDeviceManagementService;
use App\Support\Auth\RoleRegistry;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase8AnprAndCameraRecognitionTest extends TestCase
{
    use RefreshDatabase;

    protected Vendor $vendorA;

    protected Vendor $vendorB;

    protected Location $locA;

    protected Location $locB;

    protected ParkingArea $areaA;

    protected ParkingSlot $slotA1;

    protected ParkingGate $entryGateA;

    protected ParkingGate $entryGateB;

    protected ParkingRate $rateA;

    protected User $superAdmin;

    protected User $vendorOwnerA;

    protected User $financeStaffA;

    protected User $vendorOwnerB;

    protected User $driverA;

    protected User $driverB;

    protected Vehicle $vehicleDriverA;

    protected string $ownerAToken;

    protected string $financeAToken;

    protected string $ownerBToken;

    protected string $driverAToken;

    protected string $driverBToken;

    protected IoTDevice $camA;

    protected string $camIdA;

    protected string $camSecretA;

    protected IoTDevice $camB;

    protected string $camIdB;

    protected string $camSecretB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->seed(RbacSeeder::class);
        $this->seed(DeviceTypeSeeder::class);

        $this->vendorA = Vendor::create([
            'code' => 'vdr-alpha-p8',
            'name' => 'PT Alpha ANPR Tech',
            'slug' => 'pt-alpha-p8',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'status' => 'active',
        ]);

        $this->vendorB = Vendor::create([
            'code' => 'vdr-beta-p8',
            'name' => 'PT Beta ANPR Park',
            'slug' => 'pt-beta-p8',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'status' => 'active',
        ]);

        $this->locA = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'code' => 'LOC-P8-A',
            'name' => 'Alpha CyberHub Jakarta',
            'slug' => 'alpha-cyberhub-p8',
            'address' => 'Jl. Rasuna Said No. 5',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 60,
            'status' => 'operational',
        ]);

        $this->locB = Location::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'code' => 'LOC-P8-B',
            'name' => 'Beta Grand Surabaya',
            'slug' => 'beta-grand-p8',
            'address' => 'Jl. Basuki Rahmat No. 12',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'timezone' => 'Asia/Jakarta',
            'total_capacity' => 40,
            'status' => 'operational',
        ]);

        $this->areaA = ParkingArea::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'code' => 'AREA-P8-A1',
            'name' => 'Main Car Zone',
            'vehicle_category' => 'car',
            'floor_label' => 'L1',
            'zone_type' => 'regular',
            'capacity' => 30,
            'status' => 'active',
        ]);

        $this->slotA1 = ParkingSlot::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'slot_code' => 'P8-01',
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
            'code' => 'ENT-P8-A1',
            'name' => 'Alpha ANPR Entry 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $this->entryGateB = ParkingGate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorB->id,
            'location_id' => $this->locB->id,
            'code' => 'ENT-P8-B1',
            'name' => 'Beta ANPR Entry 1',
            'direction' => 'entry',
            'operational_status' => 'operational',
            'connection_status' => 'online',
            'barrier_state' => 'closed',
        ]);

        $this->rateA = ParkingRate::withoutVendorScope()->create([
            'vendor_id' => $this->vendorA->id,
            'location_id' => $this->locA->id,
            'parking_area_id' => $this->areaA->id,
            'name' => 'Tarif Mobil Phase 8',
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
            'name' => 'Super Admin P8',
            'email' => 'admin.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Super Admin',
            'role' => 'Super Administrator',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->superAdmin, RoleRegistry::ROLE_SUPER_ADMIN);

        $this->vendorOwnerA = User::create([
            'name' => 'Owner Alpha P8',
            'email' => 'owner.a.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->vendorOwnerA, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerAToken = $tokens->issueToken($this->vendorOwnerA, 'Owner A P8', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->financeStaffA = User::create([
            'name' => 'Finance Alpha P8',
            'email' => 'finance.a.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Finance Staff',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorA, $this->financeStaffA, RoleRegistry::ROLE_FINANCE_STAFF);
        $this->financeAToken = $tokens->issueToken($this->financeStaffA, 'Finance A P8', ['*'], 'api', null, $this->vendorA->id)['plain_text_token'];

        $this->vendorOwnerB = User::create([
            'name' => 'Owner Beta P8',
            'email' => 'owner.b.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Vendor Owner',
            'status' => 'Active',
        ]);
        $rbac->assignVendorStaff($this->vendorB, $this->vendorOwnerB, RoleRegistry::ROLE_VENDOR_OWNER);
        $this->ownerBToken = $tokens->issueToken($this->vendorOwnerB, 'Owner B P8', ['*'], 'api', null, $this->vendorB->id)['plain_text_token'];

        $this->driverA = User::create([
            'name' => 'Driver Alpha P8',
            'email' => 'driver.a.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverA, RoleRegistry::ROLE_DRIVER);
        $this->driverAToken = $tokens->issueToken($this->driverA, 'Driver A P8')['plain_text_token'];

        $this->vehicleDriverA = Vehicle::create([
            'user_id' => $this->driverA->id,
            'plate_number' => 'B 1892 KRF',
            'type' => 'car',
            'make' => 'Toyota',
            'model' => 'Avanza',
            'color' => 'Silver',
            'is_default' => true,
        ]);

        $this->driverB = User::create([
            'name' => 'Driver Beta P8',
            'email' => 'driver.b.p8@nusapark.id',
            'password' => Hash::make('password123'),
            'account_type' => 'Driver',
            'role' => 'Driver',
            'status' => 'Active',
        ]);
        $rbac->assignRole($this->driverB, RoleRegistry::ROLE_DRIVER);
        $this->driverBToken = $tokens->issueToken($this->driverB, 'Driver B P8')['plain_text_token'];

        $mgr = app(IoTDeviceManagementService::class);
        $camRegA = $mgr->registerDevice($this->vendorOwnerA, [
            'location_id' => $this->locA->id,
            'gate_id' => $this->entryGateA->id,
            'device_code' => 'ESP32CAM-P8-A1',
            'device_name' => 'ESP32-S3 OV5640 Alpha Entry',
            'device_type' => 'esp32_camera',
        ]);
        $this->camA = $camRegA['device'];
        $this->camIdA = $camRegA['credential']['identifier'];
        $this->camSecretA = $camRegA['credential']['secret_plaintext'];

        $camRegB = $mgr->registerDevice($this->vendorOwnerB, [
            'location_id' => $this->locB->id,
            'gate_id' => $this->entryGateB->id,
            'device_code' => 'ESP32CAM-P8-B1',
            'device_name' => 'ESP32-S3 OV5640 Beta Entry',
            'device_type' => 'esp32_camera',
        ]);
        $this->camB = $camRegB['device'];
        $this->camIdB = $camRegB['credential']['identifier'];
        $this->camSecretB = $camRegB['credential']['secret_plaintext'];
    }

    protected function fakeJpegUpload(string $name = 'vehicle.jpg', string $uniqueSeed = ''): UploadedFile
    {
        $bytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
            . ($uniqueSeed !== '' ? $uniqueSeed : uniqid('img_', true))
            . "\xFF\xD9";

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_01_valid_image_upload_stores_privately_runs_mock_anpr_normalizes_and_opens_gate(): void
    {
        $upload = $this->fakeJpegUpload('entry_plate.jpg', 'img-unique-001');

        $res = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $upload,
            'gate_id' => $this->entryGateA->id,
            'idempotency_key' => 'cap-001',
            'plate_number' => '  b  1892   krf ',
            'confidence_score' => 93.4,
            'vehicle_type' => 'car',
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.recognition.raw_plate', 'b  1892   krf')
            ->assertJsonPath('data.recognition.normalized_plate', 'B 1892 KRF')
            ->assertJsonPath('data.recognition.plate_key', 'B1892KRF')
            ->assertJsonPath('data.recognition.pattern_valid', true)
            ->assertJsonPath('data.recognition.processing_status', 'completed')
            ->assertJsonPath('data.recognition.review_status', 'auto_verified')
            ->assertJsonPath('data.recognition.is_simulated', true)
            ->assertJsonPath('data.recognition.vehicle_id', $this->vehicleDriverA->id)
            ->assertJsonPath('data.session.plate_number', 'B 1892 KRF')
            ->assertJsonPath('data.open_command.command_type', 'OPEN_GATE');

        $capture = AnprCapture::withoutVendorScope()->firstOrFail();
        $this->assertSame('local', $capture->image_disk);
        Storage::disk('local')->assertExists($capture->image_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_02_invalid_image_mime_oversized_file_bad_auth_and_wrong_gate_are_rejected(): void
    {
        // Bad auth -> 401
        $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => 'wrong-secret',
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('a.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(401);

        // Invalid non-image MIME (.txt) -> 422
        $badFile = UploadedFile::fake()->createWithContent('notes.txt', 'plain text not an image');
        $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $badFile,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('image');

        // Oversized file (> config anpr.max_file_size_kb) -> 422
        config()->set('anpr.max_file_size_kb', 1); // 1 KB temporary cap
        $bigFile = UploadedFile::fake()->createWithContent('big.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF" . str_repeat('A', 4096) . "\xFF\xD9");
        $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $bigFile,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('image');

        config()->set('anpr.max_file_size_kb', 2048);

        // Wrong gate -> 403
        $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('x.jpg'),
            'gate_id' => $this->entryGateB->id,
        ], ['Accept' => 'application/json'])->assertStatus(403);
    }

    public function test_03_duplicate_image_sha256_and_idempotency_prevent_duplicate_files_and_sessions(): void
    {
        $first = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('dup.jpg', 'identical-image-payload-xyz'),
            'plate_number' => 'B 2222 DUP',
            'confidence_score' => 95.0,
        ], ['Accept' => 'application/json']);

        $first->assertStatus(201);

        // Same exact binary payload within duplicate window -> idempotent replay
        $second = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('dup.jpg', 'identical-image-payload-xyz'),
            'plate_number' => 'B 2222 DUP',
            'confidence_score' => 95.0,
        ], ['Accept' => 'application/json']);

        $second->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, AnprCapture::withoutVendorScope()->count());
        $this->assertSame(1, ParkingSession::withoutVendorScope()->count());
        $this->assertSame(1, GateCommand::withoutVendorScope()->where('command_type', 'OPEN_GATE')->count());
    }

    public function test_04_plate_normalization_preserves_raw_and_low_or_invalid_pattern_triggers_manual_review(): void
    {
        $normalizer = app(PlateNormalizationService::class);
        $clean = $normalizer->normalize('  b1234xyz  ');
        $this->assertSame('b1234xyz', $clean['raw_plate']);
        $this->assertSame('B 1234 XYZ', $clean['normalized_plate']);
        $this->assertSame('B1234XYZ', $clean['plate_key']);
        $this->assertTrue($clean['pattern_valid']);

        $noisy = $normalizer->normalize('B?99#X');
        $this->assertSame('B?99#X', $noisy['raw_plate']);
        $this->assertFalse($noisy['pattern_valid']);

        // Medium confidence (<85%) -> needs_review, NO session, NO OPEN_GATE
        $med = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('med.jpg', 'med-01'),
            'plate_number' => 'B 4444 MED',
            'confidence_score' => 74.0,
        ], ['Accept' => 'application/json']);

        $med->assertStatus(202)
            ->assertJsonPath('data.recognition.confidence_tier', 'medium')
            ->assertJsonPath('data.recognition.processing_status', 'needs_review')
            ->assertJsonPath('data.recognition.review_status', 'pending_review')
            ->assertJsonPath('data.session', null)
            ->assertJsonPath('data.open_command', null);

        // High confidence BUT invalid plate pattern -> still needs_review!
        $badPattern = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('badp.jpg', 'bad-pat-01'),
            'plate_number' => 'B?99#X',
            'confidence_score' => 98.0,
        ], ['Accept' => 'application/json']);

        $badPattern->assertStatus(202)
            ->assertJsonPath('data.recognition.pattern_valid', false)
            ->assertJsonPath('data.recognition.processing_status', 'needs_review')
            ->assertJsonPath('data.open_command', null);

        $this->assertSame(0, ParkingSession::withoutVendorScope()->count());
    }

    public function test_05_external_http_anpr_provider_success_and_failure_fallback_are_isolated_from_mock(): void
    {
        config()->set('anpr.external_endpoint', 'https://anpr-engine.test/v1/recognize');
        config()->set('anpr.external_api_key', 'test-ext-key');

        Http::fake([
            'https://anpr-engine.test/v1/recognize' => Http::sequence()
                ->push([
                    'plate_number' => 'D 4567 EXT',
                    'confidence_score' => 92.8,
                    'vehicle_type' => 'suv',
                ], 200)
                ->push(['error' => 'OCR timeout'], 503),
        ]);

        $extOk = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('ext1.jpg', 'ext-ok-1'),
            'provider' => 'http_external',
        ], ['Accept' => 'application/json']);

        $extOk->assertStatus(201)
            ->assertJsonPath('data.recognition.provider_name', 'http_external')
            ->assertJsonPath('data.recognition.is_simulated', false)
            ->assertJsonPath('data.recognition.normalized_plate', 'D 4567 EXT')
            ->assertJsonPath('data.open_command.command_type', 'OPEN_GATE');

        // Failure case (HTTP 503) -> marks recognition failed, keeps manual review path open, NO OPEN_GATE
        $extFail = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('ext2.jpg', 'ext-fail-1'),
            'provider' => 'http_external',
        ], ['Accept' => 'application/json']);

        $extFail->assertStatus(202)
            ->assertJsonPath('data.recognition.provider_name', 'http_external')
            ->assertJsonPath('data.recognition.is_simulated', false)
            ->assertJsonPath('data.recognition.processing_status', 'failed')
            ->assertJsonPath('data.recognition.review_status', 'pending_review')
            ->assertJsonPath('data.open_command', null)
            ->assertJsonPath('data.lcd_command.command_type', 'DISPLAY_MESSAGE');
    }

    public function test_06_async_queue_mode_dispatches_and_executes_process_anpr_capture_job(): void
    {
        Queue::fake();

        $res = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('async.jpg', 'async-job-1'),
            'async' => 1,
            'plate_number' => 'B 3030 QUE',
            'confidence_score' => 91.5,
        ], ['Accept' => 'application/json']);

        $res->assertStatus(202)
            ->assertJsonPath('status', 'queued')
            ->assertJsonPath('data.capture.processing_status', 'pending');

        Queue::assertPushed(ProcessAnprCaptureJob::class);

        $capture = AnprCapture::withoutVendorScope()->latest('id')->firstOrFail();
        $job = new ProcessAnprCaptureJob($capture->id, [
            'plate_number' => 'B 3030 QUE',
            'confidence_score' => 91.5,
        ]);
        $job->handle(app(AnprProcessingService::class));

        $this->assertSame(AnprProcessingStatus::Completed, $capture->fresh()->processing_status);
        $this->assertDatabaseHas('anpr_recognitions', [
            'anpr_capture_id' => $capture->id,
            'normalized_plate' => 'B 3030 QUE',
        ]);
    }

    public function test_07_operator_manual_review_corrects_plate_preserves_raw_and_logs_audit(): void
    {
        $low = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('dirty.jpg', 'dirty-plate-1'),
            'plate_number' => 'B 189Z KRF',
            'confidence_score' => 58.0,
        ], ['Accept' => 'application/json'])->assertStatus(202);

        $recId = $low->json('data.recognition.id');

        // Finance staff & driver rejected (403)
        $this->withToken($this->financeAToken)
            ->postJson("/api/v1/anpr/recognitions/{$recId}/review", [
                'action' => 'approve',
                'review_notes' => 'Unauthorized',
            ])->assertStatus(403);

        $this->withToken($this->driverAToken)
            ->postJson("/api/v1/anpr/recognitions/{$recId}/review", [
                'action' => 'approve',
                'review_notes' => 'Driver cannot review',
            ])->assertStatus(403);

        // Operator corrects plate & triggers authorized entry cleanly
        $review = $this->withToken($this->ownerAToken)
            ->postJson("/api/v1/anpr/recognitions/{$recId}/review", [
                'action' => 'correct',
                'corrected_plate' => 'b 1892 krf',
                'review_notes' => 'Corrected digit Z to 2 from camera frame',
                'trigger_entry' => true,
            ]);

        $review->assertOk()
            ->assertJsonPath('data.recognition.raw_plate', 'B 189Z KRF')
            ->assertJsonPath('data.recognition.normalized_plate', 'B 1892 KRF')
            ->assertJsonPath('data.recognition.review_status', 'corrected')
            ->assertJsonPath('data.recognition.processing_status', 'completed')
            ->assertJsonPath('data.session.plate_number', 'B 1892 KRF')
            ->assertJsonPath('data.open_command.command_type', 'OPEN_GATE');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'anpr_recognition.reviewed',
            'actor_user_id' => $this->vendorOwnerA->id,
            'auditable_id' => $recId,
        ]);
    }

    public function test_08_duplicate_active_session_on_second_camera_capture_is_blocked_safely(): void
    {
        $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('car1.jpg', 'first-arrival'),
            'plate_number' => 'B 5151 ACT',
            'confidence_score' => 96.0,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        // Different capture image 20s later with same still-parked plate
        $second = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('car2.jpg', 'second-arrival-same-plate'),
            'plate_number' => 'B 5151 ACT',
            'confidence_score' => 96.0,
        ], ['Accept' => 'application/json']);

        $second->assertStatus(202)
            ->assertJsonPath('data.recognition.processing_status', 'needs_review')
            ->assertJsonPath('data.session', null)
            ->assertJsonPath('data.open_command', null);

        $this->assertSame(1, ParkingSession::withoutVendorScope()->count());
    }

    public function test_09_vendor_driver_isolation_image_access_and_retention_purge(): void
    {
        $cap = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('priv.jpg', 'driver-a-owned-car'),
            'plate_number' => 'B 1892 KRF',
            'confidence_score' => 94.0,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $recId = $cap->json('data.recognition.id');

        // Vendor A can view record & download image
        $this->withToken($this->ownerAToken)->getJson("/api/v1/anpr/recognitions/{$recId}")->assertOk();
        $this->withToken($this->ownerAToken)->get("/api/v1/anpr/recognitions/{$recId}/image")->assertOk();

        // Driver A owns B 1892 KRF -> allowed on own image & vehicle history
        $this->withToken($this->driverAToken)->get('/api/v1/anpr/vehicles/B1892KRF')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->withToken($this->driverAToken)->get("/api/v1/anpr/recognitions/{$recId}/image")->assertOk();

        // Vendor B & Driver B blocked (403)
        $this->withToken($this->ownerBToken)->getJson("/api/v1/anpr/recognitions/{$recId}")->assertStatus(403);
        $this->withToken($this->ownerBToken)->get("/api/v1/anpr/recognitions/{$recId}/image")->assertStatus(403);
        $this->withToken($this->driverBToken)->get("/api/v1/anpr/recognitions/{$recId}/image")->assertStatus(403);
        $this->withToken($this->driverBToken)->getJson('/api/v1/anpr/vehicles/B1892KRF')->assertStatus(403);

        // Expire capture and run retention purge command
        $captureModel = AnprCapture::withoutVendorScope()->firstOrFail();
        $path = $captureModel->image_path;
        $captureModel->update(['expires_at' => now()->subMinute()]);

        Artisan::call('anpr:prune-captures');

        Storage::disk('local')->assertMissing($path);
        $this->assertNotNull($captureModel->fresh()->deleted_file_at);
        $this->withToken($this->ownerAToken)->getJson("/api/v1/anpr/recognitions/{$recId}/image")->assertStatus(404);
    }

    public function test_10_web_vendor_anpr_dashboard_renders_recognitions_filters_and_images(): void
    {
        $res = $this->withHeaders([
            'X-Device-Id' => $this->camIdA,
            'X-Device-Secret' => $this->camSecretA,
        ])->post('/api/v1/iot/anpr/captures', [
            'image' => $this->fakeJpegUpload('web.jpg', 'web-render-test'),
            'plate_number' => 'B 9001 WEB',
            'confidence_score' => 92.0,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $recId = $res->json('data.recognition.id');

        $this->actingAs($this->vendorOwnerA)
            ->get('/vendor/anpr?processing_status=completed&q=B+9001+WEB')
            ->assertOk()
            ->assertSee('B 9001 WEB')
            ->assertSee('ESP32CAM-P8-A1');

        $this->actingAs($this->vendorOwnerA)
            ->get("/vendor/anpr/recognitions/{$recId}/image")
            ->assertOk();

        $this->actingAs($this->vendorOwnerB)
            ->get("/vendor/anpr/recognitions/{$recId}/image")
            ->assertStatus(403);
    }
}
