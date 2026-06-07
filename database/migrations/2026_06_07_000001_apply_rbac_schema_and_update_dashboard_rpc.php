<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Applies RBAC schema + refreshes dashboard RPC so the system survives
 * `php artisan migrate:fresh`.
 *
 * Mirrors these Supabase-side migrations:
 *   - link_users_to_auth_and_role_constraint
 *   - dashboard_only_count_paid_orders_in_omset_profit
 *
 * What this migration does:
 *   1. public.users gets FK to auth.users(id) ON DELETE CASCADE, role
 *      check constraint ('owner' | 'kasir'), and safer defaults.
 *   2. handle_new_user trigger function is (re)created and bound to
 *      auth.users so new signups land in public.users automatically.
 *   3. get_dashboard_summary is replaced with the paid-only variant so
 *      pending QRIS orders no longer pollute Omset/Profit.
 *
 * Idempotent — safe to run on a fresh DB or on top of an existing schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1a. Drop default id (id will now come from auth.users.id)
        DB::statement('ALTER TABLE public.users ALTER COLUMN id DROP DEFAULT');

        // 1b. Safer role default — trigger uses this for new auth signups
        DB::statement("ALTER TABLE public.users ALTER COLUMN role SET DEFAULT 'kasir'");

        // 1c. FK to auth.users — drop first in case schema was partially built
        DB::statement('ALTER TABLE public.users DROP CONSTRAINT IF EXISTS users_id_fkey');
        DB::statement(<<<'SQL'
            ALTER TABLE public.users
            ADD CONSTRAINT users_id_fkey
            FOREIGN KEY (id) REFERENCES auth.users(id) ON DELETE CASCADE
        SQL);

        // 1d. Role check constraint
        DB::statement('ALTER TABLE public.users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement(<<<'SQL'
            ALTER TABLE public.users
            ADD CONSTRAINT users_role_check
            CHECK (role IN ('owner', 'kasir'))
        SQL);

        // 2. handle_new_user trigger function + trigger
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.handle_new_user()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = public
            AS $$
            BEGIN
                INSERT INTO public.users (
                    id, email, name, role, email_verified_at, created_at, updated_at
                ) VALUES (
                    NEW.id,
                    NEW.email,
                    COALESCE(NEW.raw_user_meta_data->>'name', ''),
                    'kasir',
                    NEW.email_confirmed_at,
                    NOW(),
                    NOW()
                )
                ON CONFLICT (id) DO NOTHING;
                RETURN NEW;
            END;
            $$;
        SQL);

        DB::statement('DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER on_auth_user_created
                AFTER INSERT ON auth.users
                FOR EACH ROW
                EXECUTE FUNCTION public.handle_new_user();
        SQL);

        // 3. get_dashboard_summary — only count paid orders in Omset/Profit
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.get_dashboard_summary()
            RETURNS jsonb
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                v_tx_omset      BIGINT;
                v_tx_profit     BIGINT;
                v_tx_count      INTEGER;
                v_order_count   INTEGER;
                v_order_omset   BIGINT;
                v_order_profit  BIGINT;
                v_today_jakarta DATE;
            BEGIN
                v_today_jakarta := (now() AT TIME ZONE 'Asia/Jakarta')::date;

                SELECT COALESCE(SUM(total), 0) INTO v_tx_omset
                FROM transactions
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;

                SELECT COALESCE(SUM((ti.price - ti.buy_price) * ti.quantity), 0) INTO v_tx_profit
                FROM transaction_items ti
                JOIN transactions t ON t.id = ti.transaction_id
                WHERE (t.created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;

                SELECT COUNT(*) INTO v_tx_count
                FROM transactions
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;

                -- Pesanan Online count: include pending so user sees full pipeline.
                SELECT COUNT(*) INTO v_order_count
                FROM orders
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND status NOT IN ('cancelled', 'failed');

                -- Omset/Profit: only count orders that have been paid.
                -- Excludes pending (unpaid QRIS), cancelled, and failed.
                SELECT COALESCE(SUM(total), 0) INTO v_order_omset
                FROM orders
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND status NOT IN ('pending', 'cancelled', 'failed');

                SELECT COALESCE(SUM((oi.price - oi.buy_price) * oi.quantity), 0) INTO v_order_profit
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE (o.created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND o.status NOT IN ('pending', 'cancelled', 'failed');

                RETURN jsonb_build_object(
                    'omset',             v_tx_omset + v_order_omset,
                    'profit',            v_tx_profit + v_order_profit,
                    'transaction_count', v_tx_count,
                    'order_count',       v_order_count,
                    'order_omset',       v_order_omset,
                    'date',              v_today_jakarta
                );
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        // Restore prior get_dashboard_summary (includes pending) so this
        // migration is reversible.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.get_dashboard_summary()
            RETURNS jsonb
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                v_tx_omset BIGINT; v_tx_profit BIGINT; v_tx_count INTEGER;
                v_order_count INTEGER; v_order_omset BIGINT; v_order_profit BIGINT;
                v_today_jakarta DATE;
            BEGIN
                v_today_jakarta := (now() AT TIME ZONE 'Asia/Jakarta')::date;
                SELECT COALESCE(SUM(total), 0) INTO v_tx_omset FROM transactions WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;
                SELECT COALESCE(SUM((ti.price - ti.buy_price) * ti.quantity), 0) INTO v_tx_profit FROM transaction_items ti JOIN transactions t ON t.id = ti.transaction_id WHERE (t.created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;
                SELECT COUNT(*) INTO v_tx_count FROM transactions WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta;
                SELECT COUNT(*) INTO v_order_count FROM orders WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta AND status NOT IN ('cancelled', 'failed');
                SELECT COALESCE(SUM(total), 0) INTO v_order_omset FROM orders WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta AND status NOT IN ('cancelled', 'failed');
                SELECT COALESCE(SUM((oi.price - oi.buy_price) * oi.quantity), 0) INTO v_order_profit FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE (o.created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta AND o.status NOT IN ('cancelled', 'failed');
                RETURN jsonb_build_object('omset', v_tx_omset + v_order_omset, 'profit', v_tx_profit + v_order_profit, 'transaction_count', v_tx_count, 'order_count', v_order_count, 'order_omset', v_order_omset, 'date', v_today_jakarta);
            END;
            $$;
        SQL);

        DB::statement('DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users');
        DB::statement('DROP FUNCTION IF EXISTS public.handle_new_user()');
        DB::statement('ALTER TABLE public.users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement('ALTER TABLE public.users DROP CONSTRAINT IF EXISTS users_id_fkey');
        DB::statement("ALTER TABLE public.users ALTER COLUMN role SET DEFAULT 'admin'");
        DB::statement('ALTER TABLE public.users ALTER COLUMN id SET DEFAULT gen_random_uuid()');
    }
};
