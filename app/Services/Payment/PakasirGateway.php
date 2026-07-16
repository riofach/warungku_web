<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Implementasi Pakasir untuk PaymentGateway.
 *
 * Pakasir tidak menyediakan HMAC signature pada webhook callback.
 * Verifikasi keabsahan dilakukan 3-layer:
 *  1. order_id ada di DB
 *  2. amount payload match order.total
 *  3. cross-check ke GET /api/transactiondetail sebelum processPaymentSuccess
 *
 * Customer flow: redirect ke hosted page Pakasir
 * ({base_url}/pay/{slug}/{amount}?order_id={code}). Pakasir handle render
 * QR/VA, countdown, dan refresh status. Tidak ada library QR di sisi Laravel.
 *
 * Reference: docs/plans/2026-06-07-002-feat-pakasir-payment-gateway-migration-plan.md (U3)
 */
class PakasirGateway implements PaymentGateway
{
    public function __construct(protected PaymentService $paymentService) {}

    /**
     * Base URL Pakasir sesuai mode (sandbox/production).
     * Saat ini dokumentasi Pakasir menggunakan domain yang sama
     * (app.pakasir.com) untuk keduanya, mode ditentukan di dashboard
     * per-project. Config tetap dual-URL untuk fleksibilitas masa depan.
     */
    protected function baseUrl(): string
    {
        $mode = config('services.pakasir.mode', 'sandbox');

        return $mode === 'production'
            ? config('services.pakasir.base_url_production', 'https://app.pakasir.com')
            : config('services.pakasir.base_url_sandbox', 'https://sandbox.pakasir.com');
    }

    /**
     * Buat transaksi Pakasir dan set hosted payment URL ke order.
     *
     * Hosted URL format: {base}/pay/{slug}/{amount}?order_id={code}
     * payment_token diisi dengan payment_number dari response (QR string atau VA number).
     */
    public function createPayment(Order $order): bool
    {
        $slug = config('services.pakasir.slug');
        $apiKey = config('services.pakasir.api_key');
        $method = config('services.pakasir.default_method', 'qris');
        $base = rtrim($this->baseUrl(), '/');

        if (empty($slug) || empty($apiKey)) {
            Log::error('Pakasir: Missing slug or api_key in config.', ['code' => $order->code]);

            return false;
        }

        try {
            // Amount yang dikirim ke Pakasir = subtotal belanja (base), BUKAN
            // grand total. AdminFee adalah replika struktur fee Pakasir
            // (0.7% + Rp 310 s/d 105rb, 1% di atasnya), jadi Pakasir sendiri
            // yang menambahkan fee tersebut ke customer:
            //   total_payment = amount + fee(amount) = grand_total yang ditampilkan.
            // Mengirim grand_total membuat Pakasir menghitung fee dua kali
            // (double charge, mis. 1.821 → 2.144).
            $amount = (int) $order->total;

            $response = Http::acceptJson()->asJson()->post("{$base}/api/transactioncreate/{$method}", [
                'project' => $slug,
                'order_id' => $order->code,
                'amount' => $amount,
                'api_key' => $apiKey,
            ]);

            if ($response->successful()) {
                $result = $response->json();
                Log::info('Pakasir createPayment success', ['code' => $order->code, 'method' => $method]);

                $hostedUrl = "{$base}/pay/{$slug}/{$amount}?order_id={$order->code}";
                $expiresAt = isset($result['expired_at'])
                    ? Carbon::parse($result['expired_at'])
                    : Carbon::now()->addMinutes(60);

                $order->payment_url = $hostedUrl;
                $order->payment_token = $result['payment_number'] ?? null;
                $order->payment_expires_at = $expiresAt;
                $order->save();

                return true;
            }

            Log::error('Pakasir createPayment failed', [
                'code' => $order->code,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::error('Pakasir createPayment exception: '.$e->getMessage(), ['code' => $order->code]);
        }

        return false;
    }

    /**
     * Cek status transaksi langsung ke API Pakasir.
     * Dipakai sebagai polling fallback dan sebagai cross-check di handleWebhook.
     */
    public function checkStatus(Order $order): bool
    {
        $slug = config('services.pakasir.slug');
        $apiKey = config('services.pakasir.api_key');
        $base = rtrim($this->baseUrl(), '/');

        if (empty($slug) || empty($apiKey)) {
            Log::error('Pakasir: Missing slug or api_key in config (checkStatus).', ['code' => $order->code]);

            return false;
        }

        try {
            $response = Http::acceptJson()->get("{$base}/api/transactiondetail", [
                'project' => $slug,
                // Pakasir mengidentifikasi transaksi via base amount (yang
                // dikirim saat create), bukan total_payment. Harus = order->total.
                'amount' => (int) $order->total,
                'order_id' => $order->code,
                'api_key' => $apiKey,
            ]);

            if ($response->successful()) {
                $result = $response->json();
                Log::info('Pakasir checkStatus', ['code' => $order->code, 'result' => $result]);

                // Status dapat berada di root atau di sub-key 'transaction'.
                $status = $result['status']
                    ?? $result['transaction']['status']
                    ?? null;

                return $status === 'completed';
            }

            Log::warning('Pakasir checkStatus failed', [
                'code' => $order->code,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::error('Pakasir checkStatus exception: '.$e->getMessage(), ['code' => $order->code]);
        }

        return false;
    }

    /**
     * Verifikasi webhook Pakasir.
     * Pakasir tidak mengirim HMAC signature, jadi validasi awal hanya:
     *  - order_id valid (ada di DB)
     *  - amount payload match order.total
     *
     * Cross-check API dilakukan di handleWebhook setelah verifikasi lolos.
     */
    public function verifyWebhook(Request $request): bool
    {
        $orderId = $request->input('order_id');
        $amount = $request->input('amount');

        if (empty($orderId) || $amount === null) {
            Log::warning('Pakasir webhook: missing order_id or amount', ['payload' => $request->all()]);

            return false;
        }

        $order = Order::where('code', $orderId)->first();
        if (! $order) {
            Log::warning('Pakasir webhook: order not found', ['order_id' => $orderId]);

            return false;
        }

        // Pakasir mengirimkan base amount di webhook (bukan total_payment),
        // jadi dicocokkan dengan order->total.
        if ((int) $amount !== (int) $order->total) {
            Log::warning('Pakasir webhook: amount mismatch', [
                'order_id' => $orderId,
                'webhook_amount' => (int) $amount,
                'order_total' => (int) $order->total,
            ]);

            return false;
        }

        return true;
    }

    /**
     * Proses webhook setelah verifyWebhook lolos.
     * Untuk status=completed, lakukan cross-check ke API sebelum memanggil
     * processPaymentSuccess (3-layer security defense).
     *
     * Throws RuntimeException bila cross-check status mismatch — controller
     * menerjemahkan ke HTTP 409 Conflict.
     */
    public function handleWebhook(Request $request): void
    {
        $orderId = $request->input('order_id');
        $status = $request->input('status');

        Log::info('Pakasir Webhook Processing', [
            'order_id' => $orderId,
            'status' => $status,
            'payment_method' => $request->input('payment_method'),
        ]);

        $order = Order::where('code', $orderId)->firstOrFail();

        if ($status === 'completed') {
            // Cross-check ke API sebelum memproses pembayaran sukses.
            if ($this->checkStatus($order)) {
                $this->paymentService->processPaymentSuccess($order);
            } else {
                Log::warning('Pakasir webhook: cross-check status mismatch', [
                    'order_id' => $orderId,
                    'webhook_status' => 'completed',
                    'api_status' => 'not_completed',
                ]);
                throw new \RuntimeException('Webhook status tidak cocok dengan status API Pakasir');
            }
        } elseif ($status === 'failed') {
            $order->update(['status' => 'failed']);
        }
        // Status lain (pending, dst) di-ack tanpa aksi.
    }
}
