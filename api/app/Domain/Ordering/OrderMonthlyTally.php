<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Pricing\MonthlyPurchaseTally;
use App\Models\Product;
use App\Support\JalaliMonth;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * تعدادی که مشتری از یک کالا در یک ماه شمسی خریده — از سفارش‌های واقعی.
 *
 * جایگزین `NoOrdersYetTally` که تا پیش از ساخته شدن جدول سفارش صفر
 * برمی‌گرداند. قاعده سقف ماهانه از همان موقع کامل نوشته و تست شده بود؛
 * این کلاس فقط منبع عدد را عوض می‌کند (تصمیم ۵۹).
 *
 * سه تصمیم که نتیجه را عوض می‌کنند:
 *
 *   ۱. **سفارش لغوشده شمرده نمی‌شود.** مشتری آن کالا را نگرفته است، پس
 *      سهمیه‌اش نباید سوخته باشد. بقیه مرحله‌ها می‌شمارند، حتی سفارشی
 *      که هنوز پرداخت نشده: موجودی برایش رزرو شده و سهمیه هم همان‌جا
 *      مصرف شده است.
 *
 *   ۲. **تعداد به واحد پایه است** (`base_qty`)، نه واحد انتخابی. سقف
 *      ماهانه عددی از جنس «۳۶ عدد» است، نه «۳ جعبه».
 *
 *   ۳. **مرز ماه از `placed_at` خوانده می‌شود** و بازه نیم‌باز است؛
 *      مرزها در `JalaliMonth` حساب شده‌اند و اینجا فقط اعمال می‌شوند.
 *
 * @see docs/SPEC.md بخش ۸ — docs/DECISIONS.md تصمیم ۵۸ و ۵۹
 */
final class OrderMonthlyTally implements MonthlyPurchaseTally
{
    public function __construct(private readonly Settings $settings) {}

    public function quantityFor(Model $item, int $customerId, JalaliMonth $month): int
    {
        $base = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.customer_id', $customerId)
            ->whereNot('orders.stage', OrderStage::Cancelled->value)
            // بازه نیم‌باز [شروع، پایان): سفارش نیمه‌شب در دو ماه
            // شمرده نشود.
            ->where('orders.placed_at', '>=', $month->startsAt)
            ->where('orders.placed_at', '<', $month->endsAt);

        // اجزای پکیج‌ها هم در سقف محصول می‌آیند (تنظیم `limits.count_package_components`):
        // سهم هر جزء از ردیف‌های محصول و پکیج، یک‌جا از `order_line_shares`.
        if ($item instanceof Product && $this->settings->bool('limits.count_package_components')) {
            return (int) $base
                ->join('order_line_shares', 'order_line_shares.order_line_id', '=', 'order_lines.id')
                ->where('order_line_shares.product_id', $item->getKey())
                ->sum(DB::raw(
                    '(order_line_shares.qty * (order_lines.qty - order_lines.returned_qty)) / order_lines.qty'
                ));
        }

        // مرجوعی از شمارش کم می‌شود: کالایی که برگشته، سهمیه را نمی‌سوزاند.
        return (int) $base
            ->where('order_lines.item_type', $item->getMorphClass())
            ->where('order_lines.item_id', $item->getKey())
            ->sum(DB::raw('order_lines.base_qty - (order_lines.returned_qty * order_lines.factor)'));
    }
}
