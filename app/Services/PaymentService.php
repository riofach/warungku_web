<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Service gateway-agnostic untuk pembayaran.
 *
 * Logika vendor-spesifik (Duitku/Pakasir/dst) berada di
 * implementasi App\Services\Payment\PaymentGateway.
 *
 * Tanggung jawab class ini hanya:
 * - processPaymentSuccess: update status order + reduce stock secara idempotent.
 */
class PaymentService
{
    /**
     * Single source of truth: process a successful payment.
     * Update order status to 'paid' and reduce stock atomically.
     * Safe to call multiple times (idempotent - checks if already paid).
     */
    public function processPaymentSuccess(Order $order): void
    {
        // Idempotent: skip if already processed
        if ($order->status === 'paid' || $order->status === 'processing' ||
            $order->status === 'ready' || $order->status === 'completed') {
            Log::info('PaymentService: Order already processed, skipping.', ['code' => $order->code, 'status' => $order->status]);
            return;
        }

        DB::transaction(function () use ($order) {
            // 1. Update order status
            $order->update(['status' => 'paid']);

            // 2. Reduce stock via Supabase RPC function (more robust than Eloquent)
            try {
                DB::select('SELECT reduce_stock_for_order(?::uuid)', [$order->id]);
                Log::info('PaymentService: Stock reduced via RPC for order', ['code' => $order->code]);
            } catch (\Exception $rpcException) {
                // Fallback: reduce stock via Eloquent ORM if RPC fails
                Log::warning('PaymentService: RPC failed, falling back to Eloquent.', ['error' => $rpcException->getMessage()]);
                foreach ($order->orderItems as $orderItem) {
                    $item = $orderItem->item;
                    if ($item) {
                        $item->decrement('stock', $orderItem->quantity);
                        Log::info('PaymentService: Stock decremented via Eloquent', [
                            'item_id' => $item->id,
                            'quantity' => $orderItem->quantity,
                        ]);
                    } else {
                        Log::error('PaymentService: Item not found for orderItem', ['order_item_id' => $orderItem->id]);
                    }
                }
            }
        });
    }
}
