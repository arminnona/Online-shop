<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * اعتبار از کجا آمد.
 *
 * منبع، **هزینه** اعتبار را تعیین می‌کند و برای همین ذخیره می‌شود:
 * اعتبار خرید از سود شرکای اصلی همان ردیف کم می‌شود، ولی اعتبار دستی
 * به حساب «جذب‌نشده» آن‌ها می‌رود و از فروش‌های بعدی جبران می‌شود
 * (فاز ۲).
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
enum CreditSource: string
{
    case Purchase = 'purchase';

    case Manual = 'manual';

    /** خرج شدن اعتبار در یک سفارش (فاز ۲). */
    case Spend = 'spend';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'از خرید',
            self::Manual => 'دستی',
            self::Spend => 'مصرف',
        };
    }
}
