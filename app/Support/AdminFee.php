<?php

namespace App\Support;

/**
 * Kalkulator biaya admin (payment gateway fee) untuk pembayaran QRIS.
 *
 * Single source of truth — dipakai oleh CheckoutController (tampilan ringkasan),
 * CheckoutService (penyimpanan ke order), dan Order::grand_total. Hitung selalu
 * dari subtotal belanja (items only), bukan dari nilai yang sudah termasuk fee.
 *
 * Aturan (boundary 105.000 inklusif ke tier bawah):
 *  - subtotal <= Rp 105.000 : 0.7% + Rp 310
 *  - subtotal >  Rp 105.000 : 1%   + Rp 0
 */
final class AdminFee
{
    /** Batas tarif, dalam rupiah. <= THRESHOLD pakai tier 1, > THRESHOLD pakai tier 2. */
    public const THRESHOLD = 105_000;

    public const TIER1_RATE = 0.007;

    public const TIER1_FLAT = 310;

    public const TIER2_RATE = 0.01;

    public const TIER2_FLAT = 0;

    /**
     * Hitung biaya admin (dibulatkan ke rupiah terdekat) dari subtotal belanja.
     */
    public static function calculate(int $subtotal): int
    {
        if ($subtotal <= 0) {
            return 0;
        }

        if ($subtotal <= self::THRESHOLD) {
            return (int) round($subtotal * self::TIER1_RATE) + self::TIER1_FLAT;
        }

        return (int) round($subtotal * self::TIER2_RATE) + self::TIER2_FLAT;
    }
}
