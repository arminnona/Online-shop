<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Support\JalaliMonth;
use Illuminate\Database\Eloquent\Model;

/**
 * تعدادی که مشتری از یک کالا در یک ماه شمسی خریده.
 *
 * بررسی سقف ماهانه به سفارش‌ها نیاز دارد و سفارش هنوز ساخته نشده. این
 * واسط همان مرز است: قاعده سقف **الان** کامل نوشته و تست می‌شود، و
 * وقتی جدول سفارش آمد فقط پیاده‌سازی عوض می‌شود.
 *
 * بدون این واسط، دو راه می‌ماند: یا بررسی سقف ماهانه تا بخش سفارش عقب
 * می‌افتاد، یا کد سقف به جدولی که وجود ندارد ارجاع می‌داد.
 *
 * @see docs/SPEC.md بخش ۸
 */
interface MonthlyPurchaseTally
{
    /**
     * @param  Model  $item  محصول یا پکیج
     * @param  int  $customerId  شناسه مشتری (نه کاربر)
     */
    public function quantityFor(Model $item, int $customerId, JalaliMonth $month): int;
}
