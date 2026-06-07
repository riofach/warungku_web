<?php

namespace App\Http\Controllers;

use App\Services\Payment\PakasirGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(protected PakasirGateway $pakasir) {}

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
     *   404 — order tidak ditemukan saat firstOrFail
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
