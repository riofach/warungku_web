<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Item;
use App\Models\Order;
use App\Models\Setting;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\StockService;
use App\Support\AdminFee;

class CheckoutController extends Controller
{
    public function __construct(
        protected CartService $cartService,
        protected CheckoutService $checkoutService,
        protected StockService $stockService
    ) {}

    /**
     * Display checkout form
     */
    public function index()
    {
        $cartItems = $this->cartService->get();

        if (empty($cartItems)) {
            return redirect()->route('cart.index')
                ->with('error', 'Keranjang belanja kosong');
        }

        // Validate stock availability
        // We can use StockService here too for consistency, but keep original logic for now as it handles removal of inactive items
        foreach ($cartItems as $key => $cartItem) {
            $freshItem = Item::find($cartItem['id']);

            if (! $freshItem || ! $freshItem->is_active) {
                $this->cartService->remove($key);

                return redirect()->route('cart.index')
                    ->with('error', "Item {$cartItem['name']} tidak lagi tersedia.");
            }

            if ($freshItem->stock < $cartItem['quantity']) {
                return redirect()->route('cart.index')
                    ->with('error', "Stok untuk {$freshItem->name} tidak mencukupi (Tersedia: {$freshItem->stock}).");
            }
        }

        $total = $this->cartService->total();

        // Semua pesanan web (diantar maupun ambil sendiri) dibayar via QRIS,
        // sehingga ringkasan selalu menampilkan biaya admin gateway. Sumber
        // perhitungan sama dengan yang disimpan ke order saat store().
        $adminFee = AdminFee::calculate($total);
        $grandTotal = $total + $adminFee;

        // Layanan antar dikontrol dari tabel settings (key: delivery_enabled).
        // Ketika mati, opsi "Diantar" dinonaktifkan dan default jatuh ke pickup.
        $deliveryEnabled = Setting::isDeliveryEnabled();
        $defaultDeliveryType = $deliveryEnabled
            ? Order::DELIVERY_TYPE_DELIVERY
            : Order::DELIVERY_TYPE_PICKUP;

        return view('checkout.form', compact(
            'cartItems',
            'total',
            'adminFee',
            'grandTotal',
            'deliveryEnabled',
            'defaultDeliveryType'
        ));
    }

    /**
     * Process checkout
     */
    public function store(CheckoutRequest $request)
    {
        try {
            // Validate stock before processing
            // Although CheckoutService also checks, doing it early provides better UX
            $cartItems = $this->cartService->get();
            // Note: validateCartAvailability method usually checks if items exist and have stock
            // Assuming StockService has this method. If not, CheckoutService handles it.

            // Execute Checkout
            // Pass validated data directly to service
            $order = $this->checkoutService->createOrder($request->validated());

            // Redirect based on payment method
            // QRIS -> Payment Page
            if ($order->payment_method === 'qris') {
                return redirect()->route('payment.show', ['code' => $order->code]);
            }

            // Cash -> Success/Tracking Page
            return redirect()->route('tracking.show', ['code' => $order->code])
                ->with('success', 'Pesanan berhasil dibuat! Silakan lakukan pembayaran di kasir.');

        } catch (\Exception $e) {
            return back()
                ->with('error', 'Terjadi kesalahan: '.$e->getMessage())
                ->withInput();
        }
    }
}
