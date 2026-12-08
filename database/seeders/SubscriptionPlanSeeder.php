<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name' => 'Starter',
                'description' => 'Single-location smart parking operator plan.',
                'monthly_price' => 1500000,
                'annual_price' => 15000000,
                'max_locations' => 1,
                'max_gates' => 4,
                'max_devices' => 16,
                'features_json' => ['anpr_basic', 'qris_payments', 'vendor_portal'],
                'is_active' => true,
            ],
            [
                'code' => 'business',
                'name' => 'Business',
                'description' => 'Multi-location operator plan with IoT telemetry & local gateway.',
                'monthly_price' => 4500000,
                'annual_price' => 45000000,
                'max_locations' => 10,
                'max_gates' => 40,
                'max_devices' => 160,
                'features_json' => ['anpr_pro', 'qris_payments', 'local_gateway', 'flutter_ops'],
                'is_active' => true,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'National multi-province parking operator with external integrations.',
                'monthly_price' => 12000000,
                'annual_price' => 120000000,
                'max_locations' => 100,
                'max_gates' => 500,
                'max_devices' => 2000,
                'features_json' => ['anpr_pro', 'external_integrations', 'dedicated_sla', 'api_clients'],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(['code' => $plan['code']], $plan);
        }
    }
}
