<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نقدی یا چکیِ هر ردیف سبد، و مدت چکش.
 *
 * مشتری در صفحهٔ کالا انتخاب می‌کند «نقدی» یا «چکی با این تاریخ» و کالا
 * **با همان حالت** به سبد می‌رود؛ دیگر یک تاریخ برای کل سبد نیست. مدت به
 * «روز از امروز» ذخیره می‌شود، نه تاریخ: سبدی که چند روز باز بماند، همان
 * قیمتی را نشان می‌دهد که مشتری دیده بود. قیمت همچنان ذخیره نمی‌شود.
 *
 * یک کالا با یک واحد می‌تواند دو ردیف داشته باشد، یکی نقدی و یکی چکی؛ پس
 * حالت پرداخت به کلید یکتای ردیف اضافه می‌شود.
 *
 * @see docs/CHEQUE_PLAN.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->string('payment_type', 8)->default('cash')->after('unit_id');
            $table->unsignedSmallInteger('cheque_days')->nullable()->after('payment_type');
        });

        DB::statement(
            "ALTER TABLE cart_items ADD CONSTRAINT cart_items_payment_type_valid
             CHECK (payment_type IN ('cash', 'cheque'))"
        );

        DB::statement('ALTER TABLE cart_items DROP CONSTRAINT IF EXISTS cart_items_one_row_per_item');
        DB::statement('DROP INDEX IF EXISTS cart_items_one_row_per_item');
        DB::statement('DROP INDEX IF EXISTS cart_items_one_row_per_item_coalesced');

        DB::statement(
            'CREATE UNIQUE INDEX cart_items_one_row_per_choice
             ON cart_items (cart_id, item_type, item_id, (COALESCE(unit_id, 0)), payment_type)'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cart_items_one_row_per_choice');

        // ردیف چکیِ کالایی که نقدی هم دارد، با کلید قدیمی جا نمی‌شود.
        DB::statement(
            "DELETE FROM cart_items c USING cart_items o
             WHERE c.payment_type = 'cheque' AND o.payment_type = 'cash'
               AND c.cart_id = o.cart_id AND c.item_type = o.item_type AND c.item_id = o.item_id
               AND COALESCE(c.unit_id, 0) = COALESCE(o.unit_id, 0)"
        );

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS cart_items_one_row_per_item_coalesced
             ON cart_items (cart_id, item_type, item_id, (COALESCE(unit_id, 0)))'
        );

        DB::statement('ALTER TABLE cart_items DROP CONSTRAINT IF EXISTS cart_items_payment_type_valid');

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropColumn(['payment_type', 'cheque_days']);
        });
    }
};
