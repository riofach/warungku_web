<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Creates all Supabase RPC functions in the public schema.
 *
 * These functions were originally created via Supabase migrations
 * (warungku_app/supabase/migrations/). This Laravel migration ensures
 * they survive `php artisan migrate:fresh`.
 *
 * Excluded: trigger_reduce_stock_on_order_processing
 *   → already in 2026_03_04_005518_create_stock_reduction_trigger.php
 *
 * Note: auto_confirm_admin_email trigger on auth.users must be
 * recreated manually from Supabase Dashboard after migrate:fresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. generate_order_code
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.generate_order_code()
            RETURNS text
            LANGUAGE plpgsql
            AS $$
            DECLARE
                today_date TEXT;
                sequence_num INTEGER;
                new_code TEXT;
            BEGIN
                today_date := TO_CHAR(NOW(), 'YYYYMMDD');
                SELECT COUNT(*) + 1 INTO sequence_num
                FROM orders
                WHERE DATE(created_at) = CURRENT_DATE;
                new_code := 'WRG-' || today_date || '-' || LPAD(sequence_num::TEXT, 4, '0');
                RETURN new_code;
            END;
            $$;
        SQL);

        // 2. generate_transaction_code
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.generate_transaction_code()
            RETURNS text
            LANGUAGE plpgsql
            AS $$
            DECLARE
                today_date TEXT;
                sequence_num INTEGER;
                new_code TEXT;
            BEGIN
                today_date := TO_CHAR(NOW(), 'YYYYMMDD');
                SELECT COUNT(*) + 1 INTO sequence_num
                FROM transactions
                WHERE DATE(created_at) = CURRENT_DATE;
                new_code := 'TRX-' || today_date || '-' || LPAD(sequence_num::TEXT, 4, '0');
                RETURN new_code;
            END;
            $$;
        SQL);

        // 3. reduce_stock_for_order
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.reduce_stock_for_order(p_order_id uuid)
            RETURNS boolean
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                r RECORD;
            BEGIN
                FOR r IN
                    SELECT item_id, quantity, COALESCE(quantity_base_used, 1) AS qbu
                    FROM order_items
                    WHERE order_id = p_order_id AND item_id IS NOT NULL
                LOOP
                    UPDATE items
                    SET stock = stock - (r.quantity * r.qbu)
                    WHERE id = r.item_id
                      AND stock >= (r.quantity * r.qbu);

                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'Insufficient stock for item %', r.item_id;
                    END IF;
                END LOOP;

                RETURN TRUE;
            END;
            $$;
        SQL);

        // 4. create_pos_transaction
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.create_pos_transaction(
                p_admin_id uuid,
                p_payment_method text,
                p_total integer,
                p_items jsonb,
                p_cash_received integer DEFAULT NULL,
                p_change_amount integer DEFAULT NULL
            )
            RETURNS jsonb
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                v_transaction_id UUID;
                v_code TEXT;
                v_today TEXT;
                v_seq INTEGER;
                v_item JSONB;
                v_jakarta_timestamp TIMESTAMP;
                v_qty INTEGER;
                v_qty_base_used INTEGER;
            BEGIN
                v_jakarta_timestamp := (NOW() AT TIME ZONE 'Asia/Jakarta')::TIMESTAMP;
                v_today := TO_CHAR(v_jakarta_timestamp, 'YYYYMMDD');

                SELECT COALESCE(MAX(SUBSTRING(code FROM 14 FOR 4)::INTEGER), 0) + 1
                INTO v_seq
                FROM transactions
                WHERE code LIKE 'TRX-' || v_today || '-%';

                v_code := 'TRX-' || v_today || '-' || LPAD(v_seq::TEXT, 4, '0');
                v_transaction_id := gen_random_uuid();

                INSERT INTO transactions (id, code, admin_id, payment_method, cash_received, "change", total, created_at, updated_at)
                VALUES (v_transaction_id, v_code, p_admin_id, p_payment_method, p_cash_received, p_change_amount, p_total, v_jakarta_timestamp, v_jakarta_timestamp);

                FOR v_item IN SELECT * FROM jsonb_array_elements(p_items)
                LOOP
                    v_qty           := (v_item->>'quantity')::INTEGER;
                    v_qty_base_used := COALESCE((v_item->>'quantity_base_used')::INTEGER, 1);

                    INSERT INTO transaction_items (
                        id, transaction_id, item_id, item_unit_id,
                        buy_price, price, quantity, quantity_base_used, subtotal,
                        created_at, updated_at
                    )
                    VALUES (
                        gen_random_uuid(),
                        v_transaction_id,
                        (v_item->>'item_id')::UUID,
                        NULLIF(v_item->>'item_unit_id', '')::UUID,
                        (v_item->>'buy_price')::INTEGER,
                        (v_item->>'sell_price')::INTEGER,
                        v_qty,
                        v_qty_base_used,
                        (v_item->>'subtotal')::INTEGER,
                        v_jakarta_timestamp,
                        v_jakarta_timestamp
                    );

                    UPDATE items
                    SET stock = stock - (v_qty * v_qty_base_used),
                        updated_at = v_jakarta_timestamp
                    WHERE id = (v_item->>'item_id')::UUID;
                END LOOP;

                RETURN jsonb_build_object(
                    'id', v_transaction_id,
                    'code', v_code,
                    'total', p_total,
                    'created_at', v_jakarta_timestamp,
                    'payment_method', p_payment_method,
                    'admin_id', p_admin_id,
                    'cash_received', p_cash_received,
                    'change_amount', p_change_amount
                );
            END;
            $$;
        SQL);

        // 5. create_purchase
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.create_purchase(
                p_item_id uuid,
                p_quantity_base integer,
                p_total_cost integer,
                p_admin_id uuid DEFAULT NULL,
                p_notes text DEFAULT NULL
            )
            RETURNS jsonb
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                v_cost_per_base    NUMERIC(12,4);
                v_item             RECORD;
                v_purchase_id      UUID;
                v_unit             RECORD;
                v_ts               TIMESTAMP;
                v_suggested_prices JSONB;
            BEGIN
                v_ts := (NOW() AT TIME ZONE 'Asia/Jakarta')::TIMESTAMP;

                SELECT id, has_units, base_unit INTO v_item
                FROM items WHERE id = p_item_id;

                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Item not found: %', p_item_id;
                END IF;

                v_cost_per_base := p_total_cost::NUMERIC / p_quantity_base::NUMERIC;

                v_purchase_id := gen_random_uuid();
                INSERT INTO purchases (id, item_id, admin_id, quantity_base, total_cost, cost_per_base, notes, created_at, updated_at)
                VALUES (v_purchase_id, p_item_id, p_admin_id, p_quantity_base, p_total_cost, v_cost_per_base, p_notes, v_ts, v_ts);

                UPDATE items SET stock = stock + p_quantity_base, updated_at = v_ts WHERE id = p_item_id;

                IF NOT v_item.has_units THEN
                    UPDATE items SET buy_price = ROUND(v_cost_per_base) WHERE id = p_item_id;
                    v_suggested_prices := '[]'::JSONB;
                ELSE
                    UPDATE items SET buy_price = ROUND(v_cost_per_base) WHERE id = p_item_id;

                    FOR v_unit IN
                        SELECT id, label, quantity_base FROM item_units
                        WHERE item_id = p_item_id AND is_active = true
                    LOOP
                        UPDATE item_units
                        SET buy_price  = ROUND(v_cost_per_base * v_unit.quantity_base),
                            updated_at = v_ts
                        WHERE id = v_unit.id;
                    END LOOP;

                    SELECT jsonb_agg(jsonb_build_object(
                        'unit_id',            id,
                        'label',              label,
                        'suggested_buy_price', ROUND(v_cost_per_base * quantity_base)
                    ))
                    INTO v_suggested_prices
                    FROM item_units
                    WHERE item_id = p_item_id AND is_active = true;
                END IF;

                RETURN jsonb_build_object(
                    'id',                       v_purchase_id,
                    'item_id',                  p_item_id,
                    'quantity_base',            p_quantity_base,
                    'total_cost',               p_total_cost,
                    'cost_per_base',            v_cost_per_base,
                    'suggested_buy_price',      ROUND(v_cost_per_base),
                    'suggested_prices_per_unit', COALESCE(v_suggested_prices, '[]'::JSONB)
                );
            END;
            $$;
        SQL);

        // 6. get_dashboard_summary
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

                SELECT COUNT(*) INTO v_order_count
                FROM orders
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND status NOT IN ('cancelled', 'failed');

                SELECT COALESCE(SUM(total), 0) INTO v_order_omset
                FROM orders
                WHERE (created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND status NOT IN ('cancelled', 'failed');

                SELECT COALESCE(SUM((oi.price - oi.buy_price) * oi.quantity), 0) INTO v_order_profit
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE (o.created_at AT TIME ZONE 'Asia/Jakarta')::date = v_today_jakarta
                  AND o.status NOT IN ('cancelled', 'failed');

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

        // 7. get_report_summary (includes online orders)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.get_report_summary(start_date TIMESTAMPTZ, end_date TIMESTAMPTZ)
            RETURNS JSON
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            DECLARE
                pos_rev BIGINT;
                pos_count INTEGER;
                pos_profit BIGINT;
                order_rev BIGINT;
                order_count INTEGER;
                order_profit BIGINT;
                total_rev BIGINT;
                total_count INTEGER;
                avg_val BIGINT;
                result JSON;
                v_start TIMESTAMPTZ;
                v_end TIMESTAMPTZ;
            BEGIN
                v_start := start_date + INTERVAL '7 hours';
                v_end := end_date + INTERVAL '7 hours';

                SELECT COALESCE(SUM(total), 0), COUNT(id)
                INTO pos_rev, pos_count
                FROM transactions
                WHERE created_at >= v_start AND created_at <= v_end;

                SELECT COALESCE(SUM((ti.price - ti.buy_price) * ti.quantity), 0)
                INTO pos_profit
                FROM transactions t
                JOIN transaction_items ti ON t.id = ti.transaction_id
                WHERE t.created_at >= v_start AND t.created_at <= v_end;

                SELECT COALESCE(SUM(total), 0), COUNT(id)
                INTO order_rev, order_count
                FROM orders
                WHERE created_at >= v_start AND created_at <= v_end
                  AND status IN ('paid', 'processing', 'ready', 'delivered', 'completed');

                SELECT COALESCE(SUM((oi.price - COALESCE(i.buy_price, 0)) * oi.quantity), 0)
                INTO order_profit
                FROM orders o
                JOIN order_items oi ON o.id = oi.order_id
                JOIN items i ON oi.item_id = i.id
                WHERE o.created_at >= v_start AND o.created_at <= v_end
                  AND o.status IN ('paid', 'processing', 'ready', 'delivered', 'completed');

                total_rev := pos_rev + order_rev;
                total_count := pos_count + order_count;
                avg_val := CASE WHEN total_count > 0 THEN total_rev / total_count ELSE 0 END;

                SELECT json_build_object(
                    'total_revenue', total_rev,
                    'total_profit', pos_profit + order_profit,
                    'transaction_count', total_count,
                    'average_value', avg_val,
                    'pos_count', pos_count,
                    'pos_revenue', pos_rev,
                    'order_count', order_count,
                    'order_revenue', order_rev
                ) INTO result;

                RETURN result;
            END;
            $$;
        SQL);

        // 8. get_top_selling_items (includes online order items)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.get_top_selling_items(
                start_date TIMESTAMPTZ,
                end_date TIMESTAMPTZ,
                limit_count INT DEFAULT 10
            )
            RETURNS JSON
            LANGUAGE plpgsql
            AS $$
            DECLARE
                result JSON;
            BEGIN
                SELECT json_agg(t)
                INTO result
                FROM (
                    SELECT
                        item_id,
                        item_name,
                        SUM(qty) AS total_quantity,
                        SUM(rev) AS total_revenue
                    FROM (
                        SELECT
                            i.id AS item_id,
                            i.name AS item_name,
                            ti.quantity AS qty,
                            ti.subtotal AS rev
                        FROM transaction_items ti
                        JOIN transactions tr ON ti.transaction_id = tr.id
                        JOIN items i ON ti.item_id = i.id
                        WHERE tr.created_at >= start_date AND tr.created_at <= end_date

                        UNION ALL

                        SELECT
                            i.id AS item_id,
                            i.name AS item_name,
                            oi.quantity AS qty,
                            oi.subtotal AS rev
                        FROM order_items oi
                        JOIN orders o ON oi.order_id = o.id
                        JOIN items i ON oi.item_id = i.id
                        WHERE o.created_at >= start_date AND o.created_at <= end_date
                          AND o.status IN ('paid', 'processing', 'ready', 'delivered', 'completed')
                    ) combined
                    GROUP BY item_id, item_name
                    ORDER BY total_quantity DESC
                    LIMIT limit_count
                ) t;

                RETURN COALESCE(result, '[]'::json);
            END;
            $$;
        SQL);

        // 9. auto_confirm_admin_email (function only — trigger on auth.users must be recreated from Supabase Dashboard)
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.auto_confirm_admin_email()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            AS $$
            BEGIN
                IF NEW.raw_user_meta_data->>'role' = 'admin' THEN
                    NEW.email_confirmed_at = NOW();
                END IF;
                RETURN NEW;
            END;
            $$;
        SQL);

        // 10. update_updated_at_column
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.update_updated_at_column()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                NEW.updated_at = NOW();
                RETURN NEW;
            END;
            $$;
        SQL);

        // 11. update_users_updated_at
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.update_users_updated_at()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                NEW.updated_at = NOW();
                RETURN NEW;
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS public.generate_order_code();');
        DB::unprepared('DROP FUNCTION IF EXISTS public.generate_transaction_code();');
        DB::unprepared('DROP FUNCTION IF EXISTS public.reduce_stock_for_order(uuid);');
        DB::unprepared('DROP FUNCTION IF EXISTS public.create_pos_transaction(uuid, text, integer, jsonb, integer, integer);');
        DB::unprepared('DROP FUNCTION IF EXISTS public.create_purchase(uuid, integer, integer, uuid, text);');
        DB::unprepared('DROP FUNCTION IF EXISTS public.get_dashboard_summary();');
        DB::unprepared('DROP FUNCTION IF EXISTS public.get_report_summary(timestamptz, timestamptz);');
        DB::unprepared('DROP FUNCTION IF EXISTS public.get_top_selling_items(timestamptz, timestamptz, integer);');
        DB::unprepared('DROP FUNCTION IF EXISTS public.auto_confirm_admin_email();');
        DB::unprepared('DROP FUNCTION IF EXISTS public.update_updated_at_column();');
        DB::unprepared('DROP FUNCTION IF EXISTS public.update_users_updated_at();');
    }
};
