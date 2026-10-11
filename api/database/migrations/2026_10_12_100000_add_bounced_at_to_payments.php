<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تاریخ برگشت چک — مبنای جریمه‌ی روزانه‌ی امتیاز.
 *
 * `bounced_at` را `UpdateChequeStatus` هنگام ثبت برگشت می‌گذارد (پیش‌فرض
 * همان لحظه، یا مقداری که ادمین می‌دهد) و ادمین بعداً می‌تواند اصلاحش
 * کند: چک ممکن است روز قبل در بانک برگشته باشد و دیر ثبت شده باشد.
 *
 * CHECK: فقط چک برگشتی تاریخ برگشت دارد. برعکسش (برگشتی بدون تاریخ)
 * عمداً CHECK نشده؛ ردیف‌های قدیمی با `updated_at` پر می‌شوند، ولی تست‌ها
 * و ابزارهای قدیمی ممکن است وضعیت را مستقیم بنویسند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->timestampTz('bounced_at')->nullable()->after('cheque_status');
        });

        // چک‌های برگشتیِ پیش از این فاز: آخرین تغییر ردیف، نزدیک‌ترین تاریخ معلوم.
        DB::statement("UPDATE payments SET bounced_at = updated_at WHERE cheque_status = 'bounced'");

        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT payments_bounced_at_only_when_bounced
             CHECK (bounced_at IS NULL OR cheque_status = 'bounced')"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_bounced_at_only_when_bounced');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('bounced_at');
        });
    }
};
