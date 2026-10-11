<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * مایگریشن داده: سفارش‌های قدیمیِ دارای چک، «سفارش چکی» می‌شوند.
 *
 * تا اینجا هر سفارشی می‌توانست چک بگیرد. از فاز ۳ فقط سفارش چکی چک
 * می‌پذیرد، پس هر سفارشی که **چک غیررد‌شده** دارد:
 *
 *   • `payment_mode = cheque`
 *   • `cheque_portion_rial` = جمع همان چک‌ها (حداکثر تا مبلغ سفارش)
 *   • `cheque_max_days` = **۳۶۵، مقدار جانشین**: مدت واقعی این سفارش‌ها
 *     هیچ‌جا ثبت نشده بود. فقط برای پر کردن CHECK است و روی چک‌های
 *     موجود اثری ندارد (سررسیدشان قبلاً ثبت شده).
 *
 * ردیف‌های این سفارش‌ها `price_type = cash` می‌مانند: واقعاً با قیمت
 * نقدی حساب شده‌اند و بازنویسی قیمت فاکتور صادرشده درست نیست.
 *
 * بارها اجرا شدنش بی‌خطر است (فقط سفارش‌های هنوز `cash`) و روی دیتابیس
 * خالی کاری نمی‌کند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "UPDATE orders AS o
             SET payment_mode = 'cheque',
                 cheque_portion_rial = LEAST(o.total_rial, c.cheque_sum),
                 cheque_max_days = 365
             FROM (
                 SELECT order_id, SUM(amount_rial) AS cheque_sum
                 FROM payments
                 WHERE method = 'cheque' AND status <> 'rejected'
                 GROUP BY order_id
             ) AS c
             WHERE c.order_id = o.id
               AND o.payment_mode = 'cash'
               AND o.total_rial > 0"
        );
    }

    public function down(): void
    {
        // برگشت‌دادنی نیست: نمی‌دانیم کدام سفارش‌ها از اول چکی بودند.
    }
};
