<?php

namespace App\Http\Controllers;

use App\Services\Payment\DuitkuGateway;
use App\Services\Payment\PakasirGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Webhook controller mempertahankan referensi eksplisit ke setiap
     * gateway karena tiap endpoint webhook adalah kontrak vendor-spesifik
     * (signature, payload shape, response semantics berbeda).
     *
     * Catatan: PaymentGateway binding di AppServiceProvider menentukan
     * gateway aktif untuk PaymentController (createPayment, checkStatus
     * fallback) — bukan untuk endpoint webhook ini.
     */
    public function __construct(
        protected DuitkuGateway $duitku,
        protected PakasirGateway $pakasir,
    ) {}

    /**
     * Handle Duitku webhook callback (DEPRECATED — akan dihapus di U6
     * setelah konfirmasi tidak ada order Duitku pending tersisa).
     * Duitku mengirim POST x-www-form-urlencoded dengan signature MD5.
     */
    public function handle(Request $request): JsonResponse
    {
        Log::info('Duitku Webhook Received:', $request->all());

        if (!$this->duitku->verifyWebhook($request)) {
            Log::warning('Duitku Webhook: Invalid Signature', [
                'ip' => $request->ip(),
                'payload' => $request->all(),
            ]);
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        try {
            $this->duitku->handleWebhook($request);
            return response()->json(['status' => 'success'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::error('Duitku Webhook: Order Not Found', ['order_code' => $request->input('merchantOrderId')]);
            return response()->json(['error' => 'Order not found'], 404);
        } catch (\Exception $e) {
            Log::error('Duitku Webhook: Server Error', ['message' => $e->getMessage()]);
            return response()->json(['error' => 'Server error'], 500);
        }
    }

    /**
     * Handle Pakasir webhook callback.
     *
     * Pakasir mengirim POST JSON dengan payload:
     *   { amount, order_id, project, status, payment_method, completed_at }
     *
     * Pakasir TIDAK menyediakan HMAC signature. Verifikasi multi-layer:
     *   1. order_id ada di DB + amount match (PakasirGateway::verifyWebhook)
     *   2. cross-check ke API /api/transactiondetail (PakasirGateway::handleWebhook)
     *
     * Response codes:
     *   200 — webhook processed (sukses, failed, atau ack-only)
     *   400 — verifikasi awal gagal (order_id/amount tidak konsisten)
     *   404 — order tidak ditemukan saat firstOrFail di handleWebhook
     *   409 — cross-check API mismatch (potensi spoofing)
     *   500 — error tak terduga
     */
    public function handlePakasir(Request $request): JsonResponse
    {
        Log::info('Pakasir Webhook Received:', $request->all());

        if (!$this->pakasir->verifyWebhook($request)) {
            return response()->json(['error' => 'Invalid webhook payload'], 400);
        }

        try {
            $this->pakasir->handleWebhook($request);
            return response()->json(['status' => 'success'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::error('Pakasir Webhook: Order Not Found', ['order_id' => $request->input('order_id')]);
            return response()->json(['error' => 'Order not found'], 404);
        } catch (\RuntimeException $e) {
            // Cross-check status mismatch — kemungkinan spoofing
            return response()->json(['error' => $e->getMessage()], 409);
        } catch (\Exception $e) {
            Log::error('Pakasir Webhook: Server Error', ['message' => $e->getMessage()]);
            return response()->json(['error' => 'Server error'], 500);
        }
    }
}
