<?php

namespace Tests\Feature\Services;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pasca migrasi Pakasir (U2 plan), PaymentService hanya menyimpan logika
 * gateway-agnostic: processPaymentSuccess.
 *
 * Logika vendor-specific (createPayment / verifyWebhook / checkStatus /
 * handleWebhook) ada di App\Services\Payment\PakasirGateway dan diuji
 * lewat tests/Feature/PakasirWebhookTest.
 */
class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $paymentService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService = new PaymentService();
    }

    private function makePendingOrderWithItem(int $stock = 10, int $quantity = 2): array
    {
        $item = Item::factory()->create(['stock' => $stock]);

        $order = Order::create([
            'code' => 'WRG-PS-' . now()->format('YmdHis'),
            'block_address' => 'U1/01',
            'customer_name' => 'Tester',
            'whatsapp_number' => '081234567890',
            'payment_method' => 'qris',
            'delivery_type' => 'pickup',
            'status' => 'pending',
            'total' => 10000,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'item_id' => $item->id,
            'quantity' => $quantity,
            'price' => 5000,
            'subtotal' => 5000 * $quantity,
        ]);

        return [$order, $item];
    }

    public function test_process_payment_success_updates_status_and_reduces_stock(): void
    {
        [$order, $item] = $this->makePendingOrderWithItem(stock: 10, quantity: 2);

        $this->paymentService->processPaymentSuccess($order);

        $this->assertEquals('paid', $order->refresh()->status);
        $this->assertEquals(8, $item->refresh()->stock);
    }

    public function test_process_payment_success_is_idempotent_for_already_paid_order(): void
    {
        [$order, $item] = $this->makePendingOrderWithItem(stock: 10, quantity: 2);

        $this->paymentService->processPaymentSuccess($order);
        $this->paymentService->processPaymentSuccess($order); // pemanggilan kedua
        $this->paymentService->processPaymentSuccess($order); // pemanggilan ketiga

        $this->assertEquals('paid', $order->refresh()->status);
        $this->assertEquals(8, $item->refresh()->stock, 'Stock harus dikurangi tepat satu kali, bukan kelipatan');
    }

}
