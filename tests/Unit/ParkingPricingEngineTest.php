<?php

namespace Tests\Unit;

use App\Services\Parking\ParkingPricingEngine;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ParkingPricingEngineTest extends TestCase
{
    private ParkingPricingEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new ParkingPricingEngine();
    }

    public function test_grace_period_yields_zero_fee(): void
    {
        $snapshot = [
            'name' => 'Mall Hourly',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 4000,
            'daily_max_fee' => 50000,
            'grace_period_minutes' => 15,
        ];

        $entered = Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta');
        $exited = Carbon::parse('2026-12-08 10:15:00', 'Asia/Jakarta');

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertTrue($result['within_grace_period']);
        $this->assertSame(15, $result['duration_minutes']);
        $this->assertSame(0, $result['calculated_fee']);
    }

    public function test_flat_rate_pricing_charges_once_regardless_of_hours(): void
    {
        $snapshot = [
            'name' => 'Motorcycle Flat',
            'pricing_model' => 'flat',
            'base_duration_minutes' => 60,
            'base_fee' => 3000,
            'hourly_fee' => 0,
            'daily_max_fee' => null,
            'grace_period_minutes' => 10,
        ];

        $entered = Carbon::parse('2026-12-08 08:00:00', 'Asia/Jakarta');
        $exited = Carbon::parse('2026-12-08 14:45:00', 'Asia/Jakarta');

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertFalse($result['within_grace_period']);
        $this->assertSame(3000, $result['calculated_fee']);
    }

    public function test_hourly_rate_rounds_partial_hours_up_using_ceil(): void
    {
        $snapshot = [
            'name' => 'Car Standard Hourly',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 4000,
            'daily_max_fee' => 60000,
            'grace_period_minutes' => 10,
        ];

        // 1 hour 15 minutes (75 min) -> 1st hour 5000 + ceil(15/60)=1 extra hr * 4000 = 9000
        $entered = Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta');
        $exited = Carbon::parse('2026-12-08 11:15:00', 'Asia/Jakarta');

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertSame(75, $result['duration_minutes']);
        $this->assertSame(2, $result['billable_hours']);
        $this->assertSame(9000, $result['calculated_fee']);
    }

    public function test_progressive_rate_applies_tiered_hourly_steps(): void
    {
        $snapshot = [
            'name' => 'Premium Progressive',
            'pricing_model' => 'progressive',
            'base_duration_minutes' => 60,
            'base_fee' => 10000,
            'hourly_fee' => 6000,
            'daily_max_fee' => 100000,
            'grace_period_minutes' => 10,
            'rules_json' => [
                'tiers' => [
                    ['from_hour' => 2, 'rate' => 6000],
                    ['from_hour' => 3, 'rate' => 8000],
                ],
            ],
        ];

        // 3 hours 10 minutes (4 billable hours): h1=10000, h2=6000, h3=8000, h4=8000 => 32000
        $entered = Carbon::parse('2026-12-08 09:00:00', 'Asia/Jakarta');
        $exited = Carbon::parse('2026-12-08 12:10:00', 'Asia/Jakarta');

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertSame(190, $result['duration_minutes']);
        $this->assertSame(4, $result['billable_hours']);
        $this->assertSame(32000, $result['calculated_fee']);
    }

    public function test_daily_max_cap_caps_same_day_charges(): void
    {
        $snapshot = [
            'name' => 'Capped Hourly',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 5000,
            'daily_max_fee' => 25000,
            'grace_period_minutes' => 10,
        ];

        // 10 hours on same day -> uncapped 50000, capped at 25000
        $entered = Carbon::parse('2026-12-08 08:00:00', 'Asia/Jakarta');
        $exited = Carbon::parse('2026-12-08 18:00:00', 'Asia/Jakarta');

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertTrue($result['daily_cap_applied']);
        $this->assertSame(25000, $result['calculated_fee']);
    }

    public function test_cross_day_midnight_boundary_applies_per_day_caps_in_location_timezone(): void
    {
        $snapshot = [
            'name' => 'Overnight Mall Rate',
            'pricing_model' => 'hourly',
            'base_duration_minutes' => 60,
            'base_fee' => 5000,
            'hourly_fee' => 5000,
            'daily_max_fee' => 20000,
            'grace_period_minutes' => 10,
        ];

        // Day 1: 20:00 -> 24:00 (4 hrs -> 20000, hits daily max 20000)
        // Day 2: 00:00 -> 01:30 (2 billable hrs -> 10000)
        // Total across midnight = 30000
        $entered = Carbon::parse('2026-12-08 20:00:00', 'Asia/Jakarta')->utc();
        $exited = Carbon::parse('2026-12-09 01:30:00', 'Asia/Jakarta')->utc();

        $result = $this->engine->calculateFromSnapshot($snapshot, $entered, $exited, 'Asia/Jakarta');

        $this->assertSame(2, $result['calendar_days_spanned']);
        $this->assertSame(30000, $result['calculated_fee']);
        $this->assertCount(2, $result['breakdown']);
    }
}
