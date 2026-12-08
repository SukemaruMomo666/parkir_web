<?php

namespace Tests\Unit;

use App\Models\DeviceCredential;
use App\Models\IoTDevice;
use App\Models\Location;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\DeviceTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacAndTenancyUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_unified_rbac_seeder_and_user_permission_checks(): void
    {
        $this->seed([
            RbacSeeder::class,
            DeviceTypeSeeder::class,
            PaymentMethodSeeder::class,
            SubscriptionPlanSeeder::class,
        ]);

        $vendor = Vendor::create([
            'code' => 'vdr-rbac-01',
            'name' => 'PT RBAC Test',
            'slug' => 'pt-rbac-test',
        ]);

        $tech = User::create([
            'name' => 'Teknisi Lapangan',
            'email' => 'tech@rbac.test',
            'password' => Hash::make('password123'),
            'account_type' => 'Vendor Staff',
            'role' => 'Field Technician',
            'primary_vendor_id' => $vendor->id,
            'status' => 'Active',
        ]);

        $tech->vendors()->attach($vendor->id, [
            'role_slug' => 'parking_operator',
            'is_primary' => true,
            'status' => 'active',
        ]);

        $techRole = \App\Models\Role::where('slug', 'parking_operator')->firstOrFail();
        $tech->roles()->attach($techRole->id, ['vendor_id' => $vendor->id]);

        $this->assertTrue($tech->isVendor());
        $this->assertFalse($tech->isSuperAdmin());
        $this->assertTrue($tech->hasRole('parking_operator', $vendor->id));
        $this->assertTrue($tech->hasPermission('open_gate', $vendor->id));
        $this->assertFalse($tech->hasPermission('manage_vendors', $vendor->id));
        $this->assertEquals('/vendor/dashboard', $tech->dashboardRoute());
        $this->assertEquals([$vendor->id], $tech->authorizedVendorIds());
    }

    public function test_device_credential_never_stores_plaintext_and_verifies_hash(): void
    {
        $vendor = Vendor::create([
            'code' => 'vdr-cred-01',
            'name' => 'PT Cred Test',
            'slug' => 'pt-cred-test',
        ]);

        $location = Location::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'code' => 'LOC-CRED-01',
            'name' => 'Cred Location',
            'slug' => 'cred-location',
            'address' => 'Jl. Cred',
            'city' => 'Jakarta',
        ]);

        $device = IoTDevice::withoutVendorScope()->create([
            'vendor_id' => $vendor->id,
            'location_id' => $location->id,
            'device_code' => 'ESP32-CRED-01',
            'device_name' => 'Cred Node',
            'device_type' => 'esp32_cam_ov5640',
            'serial_number' => 'SN-CRED-01',
        ]);

        $issued = DeviceCredential::issueForDevice($device);
        $cred = $issued['credential'];

        $this->assertArrayNotHasKey('secret_hash', $cred->toArray());
        $this->assertStringStartsWith('npd_', $issued['plaintext']);
        $this->assertEquals(64, strlen($cred->secret_hash));
        $this->assertTrue($cred->verifySecret($issued['plaintext']));
        $this->assertFalse($cred->verifySecret('tampered'));

        $cred->update(['revoked_at' => now()]);
        $this->assertFalse($cred->fresh()->verifySecret($issued['plaintext']));
    }
}
