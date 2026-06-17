<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Carbon;

class OrderService
{
    /**
     * Generate a unique order code.
     * Format: WRG-YYYYMMDD-XXXX
     *
     * Query by code prefix (today's date), not by id. The orders table
     * has a mix of UUIDv4 ids (gen_random_uuid() default, used by Flutter
     * POS and seeders) and UUIDv7 ids (Laravel HasUuids, used by web
     * checkout). ORDER BY id DESC sorts lexicographically and would return
     * an unrelated UUIDv4 record whose code does not match today's prefix,
     * collapsing the sequence to 0001 and colliding with the actual first
     * order of the day.
     *
     * NOTE: This method should be called within a database transaction so
     * the lockForUpdate is held until the new order is inserted.
     */
    public function generateUniqueCode(): string
    {
        $dateStr = Carbon::now()->format('Ymd');
        $prefix = "WRG-{$dateStr}-";

        // Restrict to today's orders by code prefix and take the highest
        // sequence. Code format WRG-YYYYMMDD-XXXX means lexicographic DESC
        // on `code` gives the highest XXXX within the prefix group.
        $query = Order::where('code', 'like', $prefix . '%')
            ->orderByDesc('code');

        // Skip locking in tests to prevent SQLite/driver deadlocks.
        if (!app()->runningUnitTests()) {
            $query->lockForUpdate();
        }

        $lastTodayOrder = $query->first();

        if (!$lastTodayOrder) {
            return $prefix . '0001';
        }

        $parts = explode('-', $lastTodayOrder->code);
        if (count($parts) === 3 && $parts[1] === $dateStr) {
            $sequence = (int) $parts[2];
            return $prefix . str_pad($sequence + 1, 4, '0', STR_PAD_LEFT);
        }

        // Defensive fallback: a row matched the LIKE filter but did not
        // parse cleanly. Treat as first order of the day rather than
        // propagating a malformed sequence.
        return $prefix . '0001';
    }
}
