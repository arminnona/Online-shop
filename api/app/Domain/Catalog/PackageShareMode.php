<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * روش تعیین سهم اجزای پکیج از قیمت.
 *
 * @see docs/ACCOUNTING.md بخش ۳ — docs/DECISIONS.md تصمیم ۱۳
 */
enum PackageShareMode: string
{
    /** به نسبت قیمت پایه هر جزء × تعداد آن. */
    case Auto = 'auto';

    /** درصد تعیین‌شده برای هر جزء. */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'خودکار (به نسبت قیمت پایه)',
            self::Manual => 'دستی (درصد هر جزء)',
        };
    }
}
