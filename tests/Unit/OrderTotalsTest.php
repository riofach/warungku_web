<?php

namespace Tests\Unit;

use App\Models\Order;
use Tests\TestCase;

class OrderTotalsTest extends TestCase
{
    public function test_grand_total_adds_admin_fee_to_subtotal(): void
    {
        $order = new Order(['total' => 50_000, 'admin_fee' => 660]);

        $this->assertSame(50_660, $order->grand_total);
    }

    public function test_grand_total_equals_total_when_no_admin_fee(): void
    {
        $order = new Order(['total' => 30_000, 'admin_fee' => 0]);

        $this->assertSame(30_000, $order->grand_total);
    }

    public function test_formatted_accessors_use_indonesian_thousands_separator(): void
    {
        $order = new Order(['total' => 50_000, 'admin_fee' => 1_045]);

        $this->assertSame('Rp 50.000', $order->formatted_total);
        $this->assertSame('Rp 1.045', $order->formatted_admin_fee);
        $this->assertSame('Rp 51.045', $order->formatted_grand_total);
    }
}
