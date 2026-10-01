<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

/**
 * اینکه قیمت نهایی از کجا آمد.
 *
 * این را نگه می‌داریم چون «چرا این عدد؟» سؤال همیشگی پشتیبانی است و
 * بدون آن باید هر بار جدول قیمت‌ها دستی بازخوانی می‌شد. در پاسخ API
 * هم می‌آید تا فروشگاه بتواند برچسب «قیمت جشنواره» را درست نشان دهد.
 *
 * @see docs/SPEC.md بخش ۶
 */
enum PriceSource: string
{
    /** قیمت پایه خود کالا؛ هیچ پله و جشنواره‌ای بهتر نبود. */
    case Base = 'base';

    /** پله‌ای از ردیف‌های قیمتی گروه خود مشتری. */
    case GroupTier = 'group_tier';

    /** پله‌ای از ردیف‌های گروه پیش‌فرض، چون گروه مشتری ردیفی نداشت. */
    case DefaultTier = 'default_tier';

    /** قیمت جشنواره، که از قیمت پایه حساب شده. */
    case Festival = 'festival';

    public function label(): string
    {
        return match ($this) {
            self::Base => 'قیمت پایه',
            self::GroupTier => 'قیمت گروه',
            self::DefaultTier => 'قیمت پایه گروه عمومی',
            self::Festival => 'قیمت جشنواره',
        };
    }
}
