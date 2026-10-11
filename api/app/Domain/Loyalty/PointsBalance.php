<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Models\PointsEntry;

/**
 * مانده امتیاز مشتری.
 *
 * ذخیره نمی‌شود: جمع ردیف‌های دفتر است (همان قاعده‌ی دفتر اعتبار).
 * مانده می‌تواند منفی شود — جریمه از امتیاز کسب‌شده بیشتر باشد — و
 * منفی هم همان سطح پایه را می‌دهد.
 *
 * @see docs/LOYALTY_PLAN.md
 */
final class PointsBalance
{
    public static function of(Customer $customer): int
    {
        return (int) PointsEntry::query()
            ->where('customer_id', $customer->id)
            ->sum('points');
    }
}
