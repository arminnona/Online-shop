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

    /** خرج شدن اعتبار در یک سفارش. */
    case Spend = 'spend';

    /**
     * بخشیدن مانده مصرف‌نشده هنگام انقضا.
     *
     * ردیف **جدید و منفی** است، نه تغییر وضعیت ردیف اصلی: اگر ردیف
     * اصلی بخشی خرج شده باشد، عوض کردن وضعیتش کل مبلغ (حتی بخش
     * خرج‌شده) را از مانده قابل‌خرج کم می‌کرد، چون ردیف‌های خرج جداگانه‌
     * و بدون اشاره به این ردیف‌اند. جزئیاتش در `CreditExpiry`.
     */
    case Expire = 'expire';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'از خرید',
            self::Manual => 'دستی',
            self::Spend => 'مصرف',
            self::Expire => 'انقضا',
        };
    }
}
