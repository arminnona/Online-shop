<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * درصد اعتبار مشتری در لحظه ثبت سفارش، روی خود ردیف.
 *
 * محاسبه مجدد حساب ردیف (مرجوعی، جابجایی دستی) باید با همان درصدی
 * انجام شود که روز خرید برقرار بود، نه درصد امروزِ مشتری — وگرنه
 * تغییر درصد گروه، اعتبار فروش‌های گذشته را عقب‌افتاده عوض می‌کرد.
 * خالی (ردیف‌های قدیمی) یعنی به درصد فعلی مشتری برگرد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', function (Blueprint $table): void {
            $table->unsignedInteger('credit_rate_bp')->nullable()->after('credit_cap_per_unit_rial');
        });
    }

    public function down(): void
    {
        Schema::table('order_lines', function (Blueprint $table): void {
            $table->dropColumn('credit_rate_bp');
        });
    }
};
