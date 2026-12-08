<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\ParkingArea;
use App\Models\ParkingGate;
use App\Models\ParkingRate;
use App\Models\ParkingRateHistory;
use App\Models\ParkingSlot;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Auth\RoleRegistry;
use Illuminate\Database\Seeder;

class CoreTenantSeeder extends Seeder
{
    public function run(): void
    {
        $vendorA = Vendor::updateOrCreate(
            ['code' => 'vdr-jkt-01'],
            [
                'name' => 'PT Parkir Cipta Nusantara',
                'legal_name' => 'PT Parkir Cipta Nusantara Tbk',
                'slug' => 'pt-parkir-cipta-nusantara',
                'contact_email' => 'ops@parkircipta.co.id',
                'contact_phone' => '+62 21 5550101',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'status' => 'active',
                'platform_fee_bps' => 500,
            ]
        );

        $vendorB = Vendor::updateOrCreate(
            ['code' => 'vdr-bdg-02'],
            [
                'name' => 'PT Metro Parkir Bandung',
                'legal_name' => 'PT Metro Parkir Bandung',
                'slug' => 'pt-metro-parkir-bandung',
                'contact_email' => 'ops@metroparkir.id',
                'contact_phone' => '+62 22 4200102',
                'city' => 'Bandung',
                'province' => 'Jawa Barat',
                'status' => 'active',
                'platform_fee_bps' => 500,
            ]
        );

        $vendorOwnerRole = Role::where('slug', RoleRegistry::ROLE_VENDOR_OWNER)->first();
        $superAdminRole = Role::where('slug', RoleRegistry::ROLE_SUPER_ADMIN)->first();
        $driverRole = Role::where('slug', RoleRegistry::ROLE_DRIVER)->first();

        $vendorUser = User::where('email', 'budi.santoso@nusapark.id')->first();
        if ($vendorUser) {
            $vendorUser->update(['primary_vendor_id' => $vendorA->id]);
            $vendorUser->vendors()->syncWithoutDetaching([
                $vendorA->id => [
                    'role_id' => $vendorOwnerRole?->id,
                    'role_slug' => RoleRegistry::ROLE_VENDOR_OWNER,
                    'is_primary' => true,
                    'status' => 'active',
                    'joined_at' => now(),
                ],
            ]);
            if ($vendorOwnerRole) {
                $vendorUser->roles()->syncWithoutDetaching([
                    $vendorOwnerRole->id => ['vendor_id' => $vendorA->id],
                ]);
            }
        }

        $superAdmin = User::where('email', 'raditya.pratama@nusapark.id')->first();
        if ($superAdmin && $superAdminRole) {
            $superAdmin->roles()->syncWithoutDetaching([
                $superAdminRole->id => ['vendor_id' => null],
            ]);
        }

        foreach (User::where('account_type', 'Driver')->get() as $driver) {
            if ($driverRole) {
                $driver->roles()->syncWithoutDetaching([
                    $driverRole->id => ['vendor_id' => null],
                ]);
            }
        }

        // Seed realistic Phase 4 parking infrastructure idempotently
        $locA = Location::withoutVendorScope()->updateOrCreate(
            ['code' => 'LOC-JKT-SCBD01'],
            [
                'vendor_id' => $vendorA->id,
                'name' => 'Pacific Place SCBD Smart Parking',
                'slug' => 'pacific-place-scbd-smart-parking',
                'description' => 'Central flagship parking complex in SCBD with ANPR and EV bays.',
                'address' => 'Jl. Jend. Sudirman Kav. 52-53, SCBD',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12190',
                'latitude' => -6.2244000,
                'longitude' => 106.8097000,
                'timezone' => 'Asia/Jakarta',
                'opening_time' => '06:00',
                'closing_time' => '23:59',
                'operational_days' => config('parking.days_of_week'),
                'contact_phone' => '+62 21 57973000',
                'contact_person' => 'Budi Santoso',
                'facility_type' => 'Commercial Mall',
                'is_24_hours' => true,
                'supports_reservation' => true,
                'supports_anpr' => true,
                'supports_ev_charging' => true,
                'total_capacity' => 200,
                'status' => 'operational',
            ]
        );

        $areaA1 = ParkingArea::withoutVendorScope()->updateOrCreate(
            ['location_id' => $locA->id, 'code' => 'AREA-B1-CAR'],
            [
                'vendor_id' => $vendorA->id,
                'name' => 'Basement 1 - Visitor Car Zone',
                'description' => 'Primary passenger car parking area with ultrasonic loop sensors.',
                'vehicle_category' => 'car',
                'floor_label' => 'Basement 1',
                'zone_type' => 'Basement',
                'capacity' => 100,
                'status' => 'active',
            ]
        );

        foreach (['A-01', 'A-02', 'A-03', 'A-04'] as $idx => $slotCode) {
            ParkingSlot::withoutVendorScope()->updateOrCreate(
                ['parking_area_id' => $areaA1->id, 'slot_code' => $slotCode],
                [
                    'vendor_id' => $vendorA->id,
                    'location_id' => $locA->id,
                    'slot_number' => $slotCode,
                    'vehicle_type' => 'car',
                    'occupancy_status' => 'available',
                    'is_active' => true,
                    'is_reservable' => true,
                    'coord_x' => $idx + 1,
                    'coord_y' => 1,
                    'last_status_changed_at' => now(),
                ]
            );
        }

        ParkingGate::withoutVendorScope()->updateOrCreate(
            ['location_id' => $locA->id, 'code' => 'IN-01'],
            [
                'vendor_id' => $vendorA->id,
                'parking_area_id' => $areaA1->id,
                'name' => 'SCBD North Entry Gate',
                'lane_name' => 'Lane 1 (Visitor Inbound)',
                'barrier_type' => 'Servo SG90 High-Speed',
                'direction' => 'entry',
                'barrier_state' => 'closed',
                'operational_status' => 'operational',
                'connection_status' => 'online',
            ]
        );

        $rateA = ParkingRate::withoutVendorScope()->updateOrCreate(
            ['location_id' => $locA->id, 'name' => 'Standard Car Progressive Tariff'],
            [
                'vendor_id' => $vendorA->id,
                'parking_area_id' => null,
                'description' => 'IDR 5,000 first hour, IDR 4,000 subsequent hours, 10-minute grace period.',
                'vehicle_type' => 'car',
                'pricing_model' => 'progressive',
                'base_duration_minutes' => 60,
                'base_fee' => 5000,
                'hourly_fee' => 4000,
                'daily_max_fee' => 60000,
                'grace_period_minutes' => 10,
                'reservation_fee' => 2000,
                'applicable_days' => config('parking.days_of_week'),
                'is_active' => true,
                'effective_from' => now()->subDay(),
            ]
        );

        if ($rateA->histories()->withoutVendorScope()->count() === 0) {
            ParkingRateHistory::withoutVendorScope()->create([
                'parking_rate_id' => $rateA->id,
                'vendor_id' => $vendorA->id,
                'location_id' => $locA->id,
                'changed_by_user_id' => $vendorUser?->id,
                'action' => 'created',
                'snapshot_json' => $rateA->toSnapshot(),
                'change_reason' => 'Initial seeded location tariff',
                'created_at' => now(),
            ]);
        }

        Location::withoutVendorScope()->updateOrCreate(
            ['code' => 'LOC-BDG-PVJ01'],
            [
                'vendor_id' => $vendorB->id,
                'name' => 'Paris Van Java Sky Park',
                'slug' => 'paris-van-java-sky-park',
                'address' => 'Jl. Sukajadi No. 131-139',
                'city' => 'Bandung',
                'province' => 'Jawa Barat',
                'postal_code' => '40162',
                'latitude' => -6.8895000,
                'longitude' => 107.5957000,
                'timezone' => 'Asia/Jakarta',
                'is_24_hours' => false,
                'opening_time' => '08:00',
                'closing_time' => '23:00',
                'operational_days' => config('parking.days_of_week'),
                'total_capacity' => 150,
                'status' => 'operational',
            ]
        );
    }
}
