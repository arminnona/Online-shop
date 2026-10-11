<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Models\LoyaltyLevel;

/**
 * سقف مؤثر چک مشتری، به ریال.
 *
 * اگر ادمین برای مشتری override گذاشته همان (صفر هم معتبر است و
 * یعنی ممنوع)، وگرنه سقف سطح. مشتری بی‌سطح (ستون nullable است) با
 * سطح پایه حساب می‌شود.
 *
 * **فقط خود عدد.** مقدار مصرف‌شده و رزرو سقف کار فاز ۳ است؛ این کلاس
 * عمداً به سفارش و چک دست نمی‌زند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
final class ChequeLimit
{
    public static function for(Customer $customer): int
    {
        if ($customer->cheque_limit_override_rial !== null) {
            return $customer->cheque_limit_override_rial;
        }

        $level = $customer->level_id !== null ? $customer->level : null;

        return ($level ?? LoyaltyLevel::base())->cheque_limit_rial;
    }
}
