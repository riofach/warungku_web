<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Implementasi Duitku untuk PaymentGateway.
 *
 * Note: Pasca migrasi ke Pakasir, class ini diarsipkan di git history
 * (tag legacy/duitku-pre-pakasir) untuk referensi pembahasan Skripsi.
 * Lihat docs/plans/2026-06-07-002-feat-pakasir-payment-gateway-migration-plan.md U2/U6.
 */
class DuitkuGateway implements PaymentGateway
{
    public function __construct(protected PaymentService $paymentService) {}

    public function checkStatus(Order $order): bool
    {
        $merchantCode = config('services.duitku.merchant_code');
        $apiKey = config('services.duitku.api_key');
        $sandboxMode = config('services.duitku.sandbox_mode', true);

        $timestamp = round(microtime(true) * 1000);
        $signature = hash('sha256', $merchantCode . $timestamp . $apiKey);

        $url = $sandboxMode
            ? 'https://api-sandbox.duitku.com/api/merchant/transactionStatus'
            : 'https://api-prod.duitku.com/api/merchant/transactionStatus';

        try {
            $bodySignature = md5($merchantCode . $order->code . $apiKey);

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-duitku-signature' => $signature,
                'x-duitku-timestamp' => $timestamp,
                'x-duitku-merchantcode' => $merchantCode,
            ])->post($url, [
                'merchantCode' => $merchantCode,
                'merchantOrderId' => $order->code,
                'signature' => $bodySignature,
            ]);

            if ($response->successful()) {
                $result = $response->json();
                Log::info('Duitku API Status Check:', ['code' => $order->code, 'result' => $result]);

                $statusCode = $result['statusCode'] ?? $result['resultCode'] ?? null;
                if ($statusCode === '00') {
                    return true;
                }
            } else {
                Log::warning('Duitku API Status Check Failed', [
                    'code' => $order->code,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Duitku Status Check Exception: ' . $e->getMessage(), ['code' => $order->code]);
        }

        return false;
    }

    public function createPayment(Order $order): bool
    {
        $merchantCode = config('services.duitku.merchant_code');
        $apiKey = config('services.duitku.api_key');
        $sandboxMode = config('services.duitku.sandbox_mode', true);

        $paymentAmount = $order->total;
        $merchantOrderId = $order->code;
        $productDetails = 'Pembayaran Pesanan #' . $order->code;
        $email = 'customer@example.com';
        $phoneNumber = $order->whatsapp_number;

        $timestamp = round(microtime(true) * 1000);
        $signature = hash('sha256', $merchantCode . $timestamp . $apiKey);

        $params = [
            'paymentAmount' => $paymentAmount,
            'merchantOrderId' => $merchantOrderId,
            'productDetails' => $productDetails,
            'email' => $email,
            'phoneNumber' => $phoneNumber,
            'merchantUserInfo' => $order->customer_name,
            'customerVaName' => $order->customer_name,
            'customerDetail' => [
                'firstName' => $order->customer_name,
                'lastName' => $order->block_address ?? '',
                'email' => $email,
                'phoneNumber' => $phoneNumber,
            ],
            'callbackUrl' => route('webhook.payment'),
            'returnUrl' => route('payment.show', $order->code),
            'expiryPeriod' => 60,
        ];

        $url = $sandboxMode
            ? 'https://api-sandbox.duitku.com/api/merchant/createInvoice'
            : 'https://api-prod.duitku.com/api/merchant/createInvoice';

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-duitku-signature' => $signature,
                'x-duitku-timestamp' => $timestamp,
                'x-duitku-merchantcode' => $merchantCode,
            ])->post($url, $params);

            if ($response->successful()) {
                $result = $response->json();

                if (isset($result['paymentUrl'])) {
                    $order->payment_url = $result['paymentUrl'];
                    $order->payment_token = $result['reference'] ?? null;
                    $order->payment_expires_at = Carbon::now()->addMinutes(60);
                    $order->save();
                    return true;
                } else {
                    $errorMsg = $result['Message'] ?? $result['message'] ?? json_encode($result);
                    Log::error('Duitku API Error (No URL): ' . $errorMsg);
                }
            } else {
                $body = $response->json();
                $errorMsg = $body['Message'] ?? $body['message'] ?? $response->body();
                Log::error('Duitku API Request Failed: ' . $errorMsg);
            }
        } catch (\Exception $e) {
            Log::error('Duitku Exception: ' . $e->getMessage());
        }

        return false;
    }

    public function verifyWebhook(Request $request): bool
    {
        $merchantCode = config('services.duitku.merchant_code');
        $apiKey = config('services.duitku.api_key');

        $incomingMerchantCode = $request->input('merchantCode');
        $amount = $request->input('amount');
        $merchantOrderId = $request->input('merchantOrderId');
        $signature = $request->input('signature');

        if ($incomingMerchantCode !== $merchantCode) {
            return false;
        }

        $params = $merchantCode . $amount . $merchantOrderId . $apiKey;
        $calcSignature = md5($params);

        return $signature === $calcSignature;
    }

    public function handleWebhook(Request $request): void
    {
        $merchantOrderId = $request->input('merchantOrderId');
        $resultCode = $request->input('resultCode');

        Log::info('Duitku Webhook Processing:', ['merchantOrderId' => $merchantOrderId, 'resultCode' => $resultCode]);

        $order = Order::where('code', $merchantOrderId)->firstOrFail();

        if ($resultCode === '00') {
            $this->paymentService->processPaymentSuccess($order);
        } elseif ($resultCode === '02') {
            $order->update(['status' => 'failed']);
        }
    }
}
