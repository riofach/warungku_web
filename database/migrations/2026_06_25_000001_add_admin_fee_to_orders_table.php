<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Additive only — menambah kolom admin_fee dengan default 0. Order lama
     * (termasuk pesanan tunai dan order pending yang sudah punya payment_url)
     * tetap admin_fee=0 sehingga grand_total = total dan tidak ada mismatch
     * dengan amount yang sudah terlanjur dibuat di gateway.
     */
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'admin_fee')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->integer('admin_fee')->default(0)->after('total');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('orders', 'admin_fee')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('admin_fee');
        });
    }
};
