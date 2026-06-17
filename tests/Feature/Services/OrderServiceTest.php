<?php

namespace Tests\Feature\Services;

use App\Models\Order;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orderService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orderService = new OrderService();
    }

    public function test_it_generates_code_with_correct_format()
    {
        Carbon::setTestNow('2026-01-28 10:00:00');

        $code = $this->orderService->generateUniqueCode();

        $this->assertEquals('WRG-20260128-0001', $code);
    }

    public function test_it_increments_sequence_for_same_day()
    {
        Carbon::setTestNow('2026-01-28 10:00:00');

        // Create existing order
        Order::create([
            'code' => 'WRG-20260128-0001',
            'customer_name' => 'Test',
            'payment_method' => 'cash',
            'delivery_type' => 'pickup',
            'total' => 10000
        ]);

        $code = $this->orderService->generateUniqueCode();

        $this->assertEquals('WRG-20260128-0002', $code);
    }

    public function test_it_resets_sequence_for_new_day()
    {
        // Yesterday's order
        Carbon::setTestNow('2026-01-27 10:00:00');
        Order::create([
            'code' => 'WRG-20260127-0005',
            'customer_name' => 'Test',
            'payment_method' => 'cash',
            'delivery_type' => 'pickup',
            'total' => 10000
        ]);

        // Today
        Carbon::setTestNow('2026-01-28 10:00:00');

        $code = $this->orderService->generateUniqueCode();

        $this->assertEquals('WRG-20260128-0001', $code);
    }

    /**
     * Regression test for production bug observed in Supabase prod data:
     * orders.id is a mix of UUIDv4 (gen_random_uuid() default — used by
     * Flutter POS app simulator, seeders, direct SQL) and UUIDv7 (Laravel
     * HasUuids — used by web checkout). Ordering by id DESC then returns
     * the lexicographically-largest UUIDv4 record, which can be any old
     * row whose code does not match today's WRG-YYYYMMDD- prefix. The old
     * implementation fell through to '0001', colliding with the actual
     * first order of the day.
     *
     * The fix queries by code LIKE today's prefix, ignoring id ordering.
     */
    public function test_it_finds_today_sequence_even_when_unrelated_high_id_order_exists()
    {
        Carbon::setTestNow('2026-01-28 10:00:00');

        // Simulate an unrelated old record with a lexicographically high id
        // (e.g., a Flutter POS simulator entry with non-conforming code).
        // 'ffff...' > any UUIDv7 ('019e...') so this would dominate latest('id').
        // Use forceFill + save so the explicit id is not stripped by mass-
        // assignment guard (id is not in $fillable) and HasUuids does not
        // regenerate it (the boot hook only fires when the field is empty).
        $simOrder = (new Order())->forceFill([
            'id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
            'code' => 'WRG-SIM-052844-928',
            'customer_name' => 'POS Simulator',
            'payment_method' => 'cash',
            'delivery_type' => 'pickup',
            'status' => 'completed',
            'total' => 10000,
        ]);
        $simOrder->save();

        // Today's first order (HasUuids -> UUIDv7, id starts with 019e...)
        Order::create([
            'code' => 'WRG-20260128-0001',
            'customer_name' => 'First Order Today',
            'payment_method' => 'qris',
            'delivery_type' => 'pickup',
            'total' => 5000,
        ]);

        // Second checkout today must produce 0002, not 0001 (no collision).
        $code = $this->orderService->generateUniqueCode();

        $this->assertEquals('WRG-20260128-0002', $code);
    }
}
