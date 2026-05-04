<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DDL already applied via Supabase MCP on 2026-05-04.
     * This file is kept as a local documentation record only.
     * Do NOT run `php artisan migrate` for this file in production.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('items', 'description')) {
            Schema::table('items', function (Blueprint $table) {
                $table->text('description')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('items', 'description')) {
            Schema::table('items', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
