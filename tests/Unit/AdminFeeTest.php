<?php

namespace Tests\Unit;

use App\Support\AdminFee;
use Tests\TestCase;

class AdminFeeTest extends TestCase
{
    public function test_zero_or_negative_subtotal_has_no_fee(): void
    {
        $this->assertSame(0, AdminFee::calculate(0));
        $this->assertSame(0, AdminFee::calculate(-5000));
    }

    public function test_below_threshold_uses_tier_one(): void
    {
        // 0.7% + 310
        $this->assertSame(660, AdminFee::calculate(50_000));   // 350 + 310
        $this->assertSame(1010, AdminFee::calculate(100_000)); // 700 + 310
    }

    public function test_exactly_threshold_uses_tier_one_inclusive(): void
    {
        // Boundary 105.000 inklusif ke tier bawah: 0.007 * 105000 = 735, + 310
        $this->assertSame(1045, AdminFee::calculate(105_000));
    }

    public function test_just_above_threshold_uses_tier_two(): void
    {
        // 1% + 0 → round(0.01 * 105001) = 1050
        $this->assertSame(1050, AdminFee::calculate(105_001));
    }

    public function test_above_threshold_uses_tier_two(): void
    {
        $this->assertSame(1500, AdminFee::calculate(150_000)); // 1% of 150000
        $this->assertSame(2000, AdminFee::calculate(200_000)); // 1% of 200000
    }

    public function test_percentage_component_is_rounded_to_nearest_rupiah(): void
    {
        // 0.007 * 15050 = 105.35 → round 105, + 310 = 415
        $this->assertSame(415, AdminFee::calculate(15_050));
    }
}
