<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Barryvdh\DomPDF\Facade\Pdf;

class TrackingController extends Controller
{
    /**
     * Display tracking search form
     */
    public function index()
    {
        return view('tracking.index');
    }

    /**
     * Search order or transaction by code
     */
    public function search(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $code = strtoupper(trim($request->code));

        if (str_starts_with($code, 'TRX-')) {
            $transaction = Transaction::where('code', $code)->first();

            if (!$transaction) {
                return back()
                    ->with('error', "Transaksi dengan kode {$code} tidak ditemukan")
                    ->with('searched_code', $code)
                    ->withInput();
            }

            return redirect()->route('tracking.show', $transaction->code);
        }

        $order = Order::where('code', $code)->first();

        if (!$order) {
            return back()
                ->with('error', "Pesanan dengan kode {$code} tidak ditemukan")
                ->with('searched_code', $code)
                ->withInput();
        }

        return redirect()->route('tracking.show', $order->code);
    }

    /**
     * Display order or transaction tracking
     */
    public function show(string $code)
    {
        if (str_starts_with($code, 'TRX-')) {
            $transaction = Transaction::where('code', $code)
                ->with(['transactionItems.item', 'transactionItems.unit'])
                ->firstOrFail();

            return view('tracking.show-transaction', [
                'transaction' => $transaction,
            ]);
        }

        $order = Order::where('code', $code)
            ->with(['orderItems.item'])
            ->firstOrFail();

        $terminalStatuses = ['completed', 'cancelled', 'failed'];
        $isTerminal = in_array($order->status, $terminalStatuses);

        return view('tracking.show', [
            'order' => $order,
            'isTerminal' => $isTerminal,
        ]);
    }

    /**
     * Return current order status as JSON (for polling)
     */
    public function status(string $code): JsonResponse
    {
        if (str_starts_with($code, 'TRX-')) {
            $transaction = Transaction::where('code', $code)->first();

            if (!$transaction) {
                return response()->json(['error' => 'not_found'], 404);
            }

            return response()->json([
                'status' => 'completed',
                'status_label' => 'Selesai',
            ]);
        }

        $order = Order::where('code', $code)->first();

        if (!$order) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json([
            'status' => $order->status,
            'status_label' => $order->status_label,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /**
     * Download invoice PDF for an order or transaction
     */
    public function downloadInvoice(string $code)
    {
        $warungName = Setting::getWarungName();

        if (str_starts_with($code, 'TRX-')) {
            $transaction = Transaction::where('code', $code)
                ->with(['transactionItems.item', 'transactionItems.unit'])
                ->first();

            if (!$transaction) {
                abort(404);
            }

            $pdf = Pdf::loadView('invoice.transaction-pdf', compact('transaction', 'warungName'));

            return $pdf->download("Invoice-{$transaction->code}.pdf");
        }

        $order = Order::where('code', $code)
            ->with(['orderItems.item'])
            ->first();

        if (!$order) {
            abort(404);
        }

        $downloadableStatuses = ['paid', 'processing', 'ready', 'delivered', 'completed'];

        if (!in_array($order->status, $downloadableStatuses)) {
            return back()->with('error', 'Invoice belum tersedia. Pesanan belum dibayar.');
        }

        $pdf = Pdf::loadView('invoice.pdf', compact('order', 'warungName'));

        return $pdf->download("Invoice-{$order->code}.pdf");
    }
}
