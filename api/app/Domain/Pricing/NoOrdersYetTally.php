<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Support\JalaliMonth;
use Illuminate\Database\Eloquent\Model;

/**
 * پیاده‌سازی موقت: هنوز سفارشی وجود ندارد، پس هیچ‌کس چیزی نخریده.
 *
 * در بخش «سفارش» با پیاده‌سازی واقعی جایگزین می‌شود، که جمع ردیف‌های
 * سفارش‌های **لغونشده** مشتری در بازه ماه را می‌خواند. تا آن وقت، سقف
 * ماهانه تنظیم و ذخیره و نمایش می‌شود ولی هیچ خریدی را رد نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۸
 */
final class NoOrdersYetTally implements MonthlyPurchaseTally
{
    public function quantityFor(Model $item, int $customerId, JalaliMonth $month): int
    {
        return 0;
    }
}
