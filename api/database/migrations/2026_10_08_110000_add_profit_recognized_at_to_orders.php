<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سود شرکا و اعتبار مشتری تا پرداخت کامل سفارش «شناخته» نمی‌شود.
 *
 * `profit_recognized_at` زمانی است که سفارش کامل پرداخت شد (پرداخت
 * تأییدشده >= مبلغ سفارش). خالی یعنی سود/اعتبار این سفارش هنوز
 * به‌حساب نیامده.
 *
 * Backfill: سفارش‌های غیرلغوشده که کامل پرداخت شده‌اند شناخته‌شده
 * علامت می‌خورند. برای بقیه، اعتبار «در انتظار»ی که زودتر ساخته شده بود
 * `reversed` می‌شود تا با قاعده جدید هم‌خوان بماند (با پرداخت کامل،
 * دوباره از `earned_credit_rial` ردیف‌ها ساخته می‌شود).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function ($table): void {
            $table->timestampTz('profit_recognized_at')->nullable();
        });

        DB::statement("UPDATE orders SET profit_recognized_at = COALESCE(updated_at, now())
            WHERE stage <> 'cancelled' AND paid_rial >= total_rial");

        DB::statement("UPDATE credit_entries SET status = 'reversed'
            WHERE source = 'purchase' AND status = 'pending'
            AND order_id IN (SELECT id FROM orders WHERE profit_recognized_at IS NULL)");
    }

    public function down(): void
    {
        Schema::table('orders', function ($table): void {
            $table->dropColumn('profit_recognized_at');
        });
    }
};
