<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

/**
 * دلیل اینکه مشتری نمی‌تواند خرید چکی کند.
 *
 * مقدارها برای API و فرانت ثابت‌اند (machine-readable)؛ ترتیب بررسی
 * در `ChequeEligibility` همین ترتیب تعریف است.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴ و ۵
 */
enum ChequeBlockReason: string
{
    /** گروه مشتری `allow_cheque` ندارد. */
    case GroupNotAllowed = 'group_not_allowed';

    /** چک برگشتیِ تسویه‌نشده دارد. */
    case BouncedUnsettled = 'bounced_unsettled';

    /** سقف باقی‌مانده صفر (یا منفی) است. */
    case NoLimit = 'no_limit';

    public function label(): string
    {
        return match ($this) {
            self::GroupNotAllowed => 'گروه شما اجازه خرید چکی ندارد.',
            self::BouncedUnsettled => 'به‌دلیل چک برگشتیِ تسویه‌نشده، خرید چکی برای شما بسته است.',
            self::NoLimit => 'سقف چک شما پر است یا صفر است.',
        };
    }
}
