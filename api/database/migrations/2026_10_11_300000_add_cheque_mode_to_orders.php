<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نوع پرداخت سفارش و سهم چکی آن.
 *
 *   • `payment_mode`: `cash` یا `cheque`. سفارشی که **هر** سهم چکی دارد،
 *     کلش با قیمت چکی حساب می‌شود (LOYALTY_PLAN تصمیم ۷).
 *   • `cheque_portion_rial`: بخشی از مبلغ سفارش که مشتری با چک می‌دهد؛
 *     این مبلغ از سقف چک مشتری **رزرو** می‌شود.
 *   • `cheque_max_days`: کمترین «حداکثر مدت چک» ردیف‌های سفارش، در لحظه
 *     ثبت (اسنپ‌شات)؛ سررسید هر چک باید از تاریخ ثبت سفارش بیشتر از این
 *     روز نباشد. سقف ۳۶۵ روز، مثل خود قیمت چکی.
 *
 * قاعده‌ها در دیتابیس هم CHECK می‌شوند: سفارش نقدی سهم و مدت ندارد و
 * سفارش چکی هر دو را دارد. `total_rial` بعد از ثبت عوض نمی‌شود، پس
 * «سهم ≤ مبلغ» همیشه برقرار می‌ماند.
 *
 * ایندکس جزئی برای جمع کردن رزرو سقف است: فقط سفارش‌های چکی یک مشتری.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_mode', 16)->default('cash')->after('stage');
            $table->unsignedBigInteger('cheque_portion_rial')->default(0)->after('payment_mode');
            $table->unsignedSmallInteger('cheque_max_days')->nullable()->after('cheque_portion_rial');
        });

        DB::statement(
            "ALTER TABLE orders ADD CONSTRAINT orders_cheque_mode_valid
             CHECK (
                 (payment_mode = 'cash' AND cheque_portion_rial = 0 AND cheque_max_days IS NULL)
                 OR (
                     payment_mode = 'cheque'
                     AND cheque_portion_rial >= 1
                     AND cheque_portion_rial <= total_rial
                     AND cheque_max_days IS NOT NULL
                     AND cheque_max_days BETWEEN 1 AND 365
                 )
             )"
        );

        DB::statement(
            "CREATE INDEX orders_cheque_exposure_idx ON orders (customer_id) WHERE payment_mode = 'cheque'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_cheque_exposure_idx');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_cheque_mode_valid');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['payment_mode', 'cheque_portion_rial', 'cheque_max_days']);
        });
    }
};
