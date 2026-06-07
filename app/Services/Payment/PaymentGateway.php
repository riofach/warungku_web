<?php

namespace App\Services\Payment;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Kontrak payment gateway. Hanya berisi metode yang vendor-spesifik.
 *
 * Logika gateway-agnostic seperti update status order dan pengurangan stok
 * tetap di App\Services\PaymentService (shared layer).
 *
 * Implementasi aktif di-bind di App\Providers\AppServiceProvider.
 */
interface PaymentGateway
{
    /**
     * Buat transaksi pembayaran di provider untuk Order yang sudah ada.
     * Implementasi harus menyimpan informasi pembayaran yang dibutuhkan
     * ke kolom Order (payment_url, payment_token, payment_expires_at).
     *
     * @return bool true bila pembayaran berhasil di-generate, false bila gagal.
     */
    public function createPayment(Order $order): bool;

    /**
     * Verifikasi keabsahan request callback/webhook dari provider.
     *
     * @return bool true bila request valid (signature OK dan data konsisten).
     */
    public function verifyWebhook(Request $request): bool;

    /**
     * Cek status pembayaran langsung ke API provider.
     * Dipakai sebagai polling fallback ketika webhook belum/tidak diterima.
     *
     * @return bool true bila status provider menandakan paid/completed.
     */
    public function checkStatus(Order $order): bool;

    /**
     * Proses payload webhook yang sudah diverifikasi.
     * Implementasi memetakan payload ke Order dan memanggil
     * PaymentService::processPaymentSuccess untuk pembayaran sukses,
     * atau update status ke 'failed' untuk pembayaran gagal.
     */
    public function handleWebhook(Request $request): void;
}
