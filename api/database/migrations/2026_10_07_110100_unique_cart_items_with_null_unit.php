<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * یکتایی ردیف سبد وقتی واحد خالی است.
 *
 * در PostgreSQL مقدار NULL با NULL برابر نیست و ایندکس یکتای قبلی دو ردیف
 * با `unit_id` خالی را مجاز می‌دانست. ایندکس عبارتی `COALESCE(unit_id, 0)`
 * خالی را یک مقدار حساب می‌کند. ردیف‌های تکراری موجود قبلش ادغام می‌شوند.
 */
return new class extends Migration
{
    public function up(): void
    {
        $group = 'cart_id, item_type, item_id, COALESCE(unit_id, 0)';

        DB::statement(
            "UPDATE cart_items c SET qty = LEAST(s.total, 999999)
             FROM (
                 SELECT MIN(id) AS keep_id, SUM(qty) AS total
                 FROM cart_items GROUP BY {$group} HAVING COUNT(*) > 1
             ) s
             WHERE c.id = s.keep_id"
        );

        DB::statement(
            "DELETE FROM cart_items WHERE id NOT IN (
                 SELECT MIN(id) FROM cart_items GROUP BY {$group}
             )"
        );

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS cart_items_one_row_per_item_coalesced
             ON cart_items (cart_id, item_type, item_id, (COALESCE(unit_id, 0)))'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cart_items_one_row_per_item_coalesced');
    }
};
