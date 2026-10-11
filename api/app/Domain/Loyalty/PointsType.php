<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

/**
 * نوع ردیف دفتر امتیاز.
 *
 * علامت هر نوع در دیتابیس هم CHECK می‌شود: خرید و جبران جریمه مثبت،
 * مرجوعی و جریمه منفی، و فقط «دستی» هر دو سو را می‌تواند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
enum PointsType: string
{
    /** امتیاز خرید، بعد از تسویه سفارش (`OrderPoints`). */
    case Purchase = 'purchase';

    /** برگشت امتیاز خرید: مرجوعی ردیف، یا لغو سفارشی که امتیازش داده شده بود. */
    case Return = 'return';

    /** جریمه‌ی روزانه‌ی چک برگشتی (`SyncBouncePenalties`). */
    case Penalty = 'penalty';

    /** جبران جریمه‌ای که با جلو رفتن تاریخ برگشت بی‌مورد شد (مثبت). */
    case PenaltyReversal = 'penalty_reversal';

    /** تغییر دستی ادمین، همراه دلیل و نام او. */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'خرید',
            self::Return => 'مرجوعی',
            self::Penalty => 'جریمه',
            self::PenaltyReversal => 'جبران جریمه',
            self::Manual => 'دستی',
        };
    }
}
