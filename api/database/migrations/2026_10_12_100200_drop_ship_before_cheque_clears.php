<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حذف `ship_before_cheque_clears` از گروه مشتری و سطح.
 *
 * تصمیم بعد از فاز ۳: ارسال سفارش چکی با چک پاس‌نشده برای **همه** مجاز
 * است و تأیید جدا نمی‌خواهد؛ ریسکش را سقف چک و جریمه‌ی چک برگشتی
 * می‌پوشانند. تنها قید ارسال بدهی صفر است، و بستن سفارش هنوز پاس شدن
 * چک را می‌خواهد.
 *
 * @see docs/LOYALTY_PLAN.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->dropColumn('ship_before_cheque_clears');
        });

        Schema::table('loyalty_levels', function (Blueprint $table): void {
            $table->dropColumn('ship_before_cheque_clears');
        });
    }

    public function down(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->boolean('ship_before_cheque_clears')->default(false);
        });

        Schema::table('loyalty_levels', function (Blueprint $table): void {
            $table->boolean('ship_before_cheque_clears')->default(false);
        });
    }
};
