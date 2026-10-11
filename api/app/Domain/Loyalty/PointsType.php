<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

/**
 * نوع ردیف دفتر امتیاز.
 *
 * علامت هر نوع در دیتابیس هم CHECK می‌شود: خرید مثبت، مرجوعی و جریمه
 * منفی، و فقط «دستی» هر دو سو را می‌تواند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
enum PointsType: string
{
    /** امتیاز خرید، بعد از تسویه سفارش (فاز ۴). */
    case Purchase = 'purchase';

    /** برگشت امتیاز یک خرید مرجوعی‌شده. */
    case Return = 'return';

    /** جریمه‌ی روزانه‌ی چک برگشتی (فاز ۴). */
    case Penalty = 'penalty';

    /** تغییر دستی ادمین، همراه دلیل و نام او. */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'خرید',
            self::Return => 'مرجوعی',
            self::Penalty => 'جریمه',
            self::Manual => 'دستی',
        };
    }
}
