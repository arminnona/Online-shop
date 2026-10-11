<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * درصد اعتبار و انقضای پیش‌فرض هر گروه مشتری.
 *
 * تا اینجا `credit_rate_bp` فقط روی خود مشتری بود — یعنی برای هر
 * مشتری تازه، ادمین باید دستی تنظیمش می‌کرد. حالا هر گروه یک پیش‌فرض
 * دارد و روی مشتری‌های همان گروه قابل اعمال دسته‌جمعی است (مشتری هنوز
 * می‌تواند override شخصی داشته باشد چون `credit_rate_bp` خودش هنوز
 * روی مدل Customer می‌ماند).
 *
 * انقضای پیش‌فرض یک «تعداد روز» است، نه تاریخ ثابت، چون هر اعتبار
 * خرید لحظه کسب‌شدنش فرق دارد: `expires_at = امروز + این عدد روز`.
 * `NULL` یعنی بدون انقضا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->unsignedInteger('default_credit_rate_bp')->default(0)->after('payment_deadline_hours');
            $table->unsignedInteger('default_credit_expiry_days')->nullable()->after('default_credit_rate_bp');
        });

        DB::statement(
            'ALTER TABLE customer_groups ADD CONSTRAINT customer_groups_credit_rate_bp_max
             CHECK (default_credit_rate_bp <= 10000)'
        );
    }

    public function down(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->dropColumn(['default_credit_rate_bp', 'default_credit_expiry_days']);
        });
    }
};
