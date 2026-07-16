<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Payment\PakasirGateway;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression: pembayaran QRIS via Pakasir HANYA boleh mengirim base subtotal
 * (order->total) sebagai `amount`, bukan grand_total (yang sudah termasuk biaya
 * admin). Pakasir menambahkan fee-nya sendiri di atas amount, sehingga mengirim
 * grand_total membuat fee dihitung dua kali (double charge, mis. 1.821 → 2.144).
 *
 * Tidak memakai RefreshDatabase: order tidak disimpan dan HTTP di-fake (respon
 * non-2xx) agar createPayment berhenti sebelum $order->save() — jadi aman
 * dijalankan tanpa menyentuh database.
 */
class PakasirCreatePaymentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.pakasir.slug', 'warungluthfan');
        Config::set('services.pakasir.api_key', 'TEST-PAKASIR-KEY');
        Config::set('services.pakasir.mode', 'sandbox');
        Config::set('services.pakasir.base_url_sandbox', 'https://sandbox.pakasir.com');
        Config::set('services.pakasir.default_method', 'qris');
    }

    public function test_create_payment_sends_base_subtotal_not_grand_total(): void
    {
        // total (base) = 1500, admin_fee = 321 → grand_total = 1821.
        // Pakasir harus menerima 1500, lalu ia sendiri yang menambahkan fee.
        $order = new Order([
            'code' => 'WRG-CREATE-0001',
            'total' => 1500,
            'admin_fee' => 321,
            'payment_method' => Order::PAYMENT_QRIS,
        ]);

        $this->assertSame(1821, $order->grand_total, 'Pra-kondisi: grand_total = total + admin_fee');

        // Respon non-2xx agar createPayment return false SEBELUM $order->save()
        // (tidak ada tulisan ke database).
        Http::fake([
            'sandbox.pakasir.com/api/transactioncreate/*' => Http::response(['message' => 'stop-before-save'], 503),
        ]);

        (new PakasirGateway(new PaymentService))->createPayment($order);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/transactioncreate/')
                && (int) $request['amount'] === 1500   // base subtotal
                && (int) $request['amount'] !== 1821;   // BUKAN grand_total
        });
    }
}
