<?php

namespace App\Http\Controllers;

use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(protected PaymentGateway $gateway) {}

    /**
     * Handle incoming Duitku payment webhook.
     * Duitku sends data as POST Form Data (x-www-form-urlencoded), not JSON body.
     *
     * Deprecated post-Pakasir migration. Lihat handlePakasir() di U4 plan migrasi.
     */
    public function handle(Request $request): JsonResponse
    {
        Log::info('Duitku Webhook Received:', $request->all());

        if (!$this->gateway->verifyWebhook($request)) {
            Log::warning('Duitku Webhook: Invalid Signature', [
                'ip' => $request->ip(),
                'payload' => $request->all()
            ]);
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        try {
            $this->gateway->handleWebhook($request);
            return response()->json(['status' => 'success'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::error('Duitku Webhook: Order Not Found', ['order_code' => $request->input('merchantOrderId')]);
            return response()->json(['error' => 'Order not found'], 404);
        } catch (\Exception $e) {
            Log::error('Duitku Webhook: Server Error', ['message' => $e->getMessage()]);
            return response()->json(['error' => 'Server error'], 500);
        }
    }
}
