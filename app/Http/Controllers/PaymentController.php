<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Payment\PaymentGateway;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        protected PaymentGateway $gateway,
        protected PaymentService $paymentService,
    ) {}

    /**
     * Display the payment page.
     */
    public function show(string $code): View|RedirectResponse
    {
        $order = Order::where('code', $code)->firstOrFail();

        // If order is not pending, redirect to tracking
        if ($order->status !== Order::STATUS_PENDING) {
            return redirect()->route('tracking.show', ['code' => $code]);
        }

        // Generate payment URL if missing
        if (empty($order->payment_url)) {
            $success = $this->gateway->createPayment($order);

            if ($success) {
                $order->refresh();
            } else {
                // API failed — show error but still render the page
                // The view handles null payment_url gracefully
                session()->flash('payment_error', 'Gagal menghubungi payment gateway. Silakan refresh halaman atau coba beberapa saat lagi.');
                $order->refresh();
            }
        }

        return view('checkout.payment', compact('order'));
    }

    /**
     * Check order status via JSON (for polling).
     * Also verifies payment status directly with gateway API as webhook fallback.
     */
    public function check(string $code): JsonResponse
    {
        $order = Order::where('code', $code)->firstOrFail();

        // Fallback: If order is still pending, check gateway API directly
        if ($order->status === Order::STATUS_PENDING) {
            $isPaid = $this->gateway->checkStatus($order);
            if ($isPaid) {
                // Process payment success (idempotent - safe to call multiple times)
                $this->paymentService->processPaymentSuccess($order);
                $order->refresh();
            }
        }

        return response()->json([
            'status' => $order->status,
        ]);
    }
}
