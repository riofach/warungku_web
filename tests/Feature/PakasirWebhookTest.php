<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PakasirWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.pakasir.slug', 'warungluthfan');
        Config::set('services.pakasir.api_key', 'TEST-PAKASIR-KEY');
        Config::set('services.pakasir.mode', 'sandbox');
        Config::set('services.pakasir.base_url_sandbox', 'https://sandbox.pakasir.com');
        Config::set('services.pakasir.default_method', 'qris');
    }

    /**
     * Buat order pending dengan satu item.
     */
    private function makePendingOrder(int $total = 15000, int $stock = 10, int $quantity = 1): Order
    {
        $item = Item::factory()->create(['stock' => $stock]);

        $order = Order::create([
            'code' => 'WRG-PAKASIR-' . now()->format('YmdHis'),
            'block_address' => 'U1/01',
            'customer_name' => 'Test Customer',
            'whatsapp_number' => '081234567890',
            'payment_method' => 'qris',
            'delivery_type' => 'pickup',
            'status' => 'pending',
            'total' => $total,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'item_id' => $item->id,
            'quantity' => $quantity,
            'price' => $total,
            'subtotal' => $total,
        ]);

        return $order;
    }

    public function test_route_pakasir_exists_and_bypasses_csrf(): void
    {
        // Empty payload → verifyWebhook menolak (missing order_id/amount) → 400
        $response = $this->post('/webhook/pakasir', []);
        $response->assertStatus(400);
    }

    public function test_webhook_processes_completed_payment_when_cross_check_passes(): void
    {
        $order = $this->makePendingOrder(total: 15000, stock: 10);

        // Mock cross-check API: status completed
        Http::fake([
            'sandbox.pakasir.com/api/transactiondetail*' => Http::response([
                'status' => 'completed',
                'amount' => 15000,
                'order_id' => $order->code,
            ], 200),
        ]);

        $response = $this->postJson('/webhook/pakasir', [
            'amount' => 15000,
            'order_id' => $order->code,
            'project' => 'warungluthfan',
            'status' => 'completed',
            'payment_method' => 'qris',
            'completed_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);
        $this->assertEquals('paid', $order->refresh()->status);
    }

    public function test_webhook_rejects_order_not_found(): void
    {
        $response = $this->postJson('/webhook/pakasir', [
            'amount' => 15000,
            'order_id' => 'WRG-DOES-NOT-EXIST',
            'project' => 'warungluthfan',
            'status' => 'completed',
            'payment_method' => 'qris',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['error' => 'Invalid webhook payload']);
    }

    public function test_webhook_rejects_amount_mismatch(): void
    {
        $order = $this->makePendingOrder(total: 15000);

        $response = $this->postJson('/webhook/pakasir', [
            'amount' => 999999, // tidak match order.total
            'order_id' => $order->code,
            'project' => 'warungluthfan',
            'status' => 'completed',
            'payment_method' => 'qris',
        ]);

        $response->assertStatus(400);
        $this->assertEquals('pending', $order->refresh()->status);
    }

    public function test_webhook_rejects_when_cross_check_status_mismatch(): void
    {
        $order = $this->makePendingOrder(total: 15000);

        // Payload klaim completed, tapi API Pakasir balas pending → spoofing signal
        Http::fake([
            'sandbox.pakasir.com/api/transactiondetail*' => Http::response([
                'status' => 'pending',
            ], 200),
        ]);

        $response = $this->postJson('/webhook/pakasir', [
            'amount' => 15000,
            'order_id' => $order->code,
            'project' => 'warungluthfan',
            'status' => 'completed',
            'payment_method' => 'qris',
        ]);

        $response->assertStatus(409);
        $this->assertEquals('pending', $order->refresh()->status);
    }

    public function test_webhook_handles_failed_status(): void
    {
        $order = $this->makePendingOrder(total: 15000);

        $response = $this->postJson('/webhook/pakasir', [
            'amount' => 15000,
            'order_id' => $order->code,
            'project' => 'warungluthfan',
            'status' => 'failed',
            'payment_method' => 'qris',
        ]);

        $response->assertStatus(200);
        $this->assertEquals('failed', $order->refresh()->status);
    }

    public function test_webhook_idempotent_on_duplicate_completed_callback(): void
    {
        $order = $this->makePendingOrder(total: 15000, stock: 10);

        Http::fake([
            'sandbox.pakasir.com/api/transactiondetail*' => Http::response([
                'status' => 'completed',
            ], 200),
        ]);

        $payload = [
            'amount' => 15000,
            'order_id' => $order->code,
            'project' => 'warungluthfan',
            'status' => 'completed',
            'payment_method' => 'qris',
        ];

        $first = $this->postJson('/webhook/pakasir', $payload);
        $second = $this->postJson('/webhook/pakasir', $payload);

        $first->assertStatus(200);
        $second->assertStatus(200);

        // Order tetap paid, status tidak berubah dua kali
        $this->assertEquals('paid', $order->refresh()->status);
    }
}
