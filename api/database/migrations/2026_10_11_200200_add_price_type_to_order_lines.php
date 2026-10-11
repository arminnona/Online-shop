<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * اسنپ‌شات نوع قیمت ردیف سفارش، کنار `unit_price_rial` و `price_source`.
 *
 * `cash` یا `cheque`. سفارش‌های فعلی همه با قیمت نقدی ثبت شده‌اند
 * (پیش‌فرض ستون). ثبت سفارش چکی کار فاز ۳ است.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $table): void {
            $table->string('price_type', 16)->default('cash')->after('price_source');
        });

        DB::statement(
            "ALTER TABLE order_lines ADD CONSTRAINT order_lines_price_type_valid
             CHECK (price_type IN ('cash', 'cheque'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_lines DROP CONSTRAINT order_lines_price_type_valid');

        Schema::table('order_lines', function (Blueprint $table): void {
            $table->dropColumn('price_type');
        });
    }
};
