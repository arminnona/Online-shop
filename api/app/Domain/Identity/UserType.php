<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * نوع کاربر. تعیین می‌کند کدام پنل را می‌بیند.
 *
 * مهمان نوع کاربر نیست: مهمان یعنی کاربر وارد‌نشده.
 *
 * @see docs/SPEC.md بخش ۱
 */
enum UserType: string
{
    /** مشتری: پنل شخصی دارد و قیمت گروه خودش را می‌بیند. */
    case Customer = 'customer';

    /** کارمند: بر اساس نقش، به بخش‌هایی از پنل ادمین دسترسی دارد. */
    case Staff = 'staff';

    /** شریک: پنل شریک دارد و فقط اطلاعات خودش را می‌بیند. */
    case Partner = 'partner';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'مشتری',
            self::Staff => 'کارمند',
            self::Partner => 'شریک',
        };
    }
}
