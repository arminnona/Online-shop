<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * وضعیت محصول یا پکیج.
 *
 * @see docs/SPEC.md بخش ۴
 */
enum ProductStatus: string
{
    /** ناقص؛ در فروشگاه دیده نمی‌شود و اعتبارسنجی کامل ندارد. */
    case Draft = 'draft';

    /** در فروشگاه دیده می‌شود و قابل خرید است. */
    case Active = 'active';

    /** در فروشگاه دیده نمی‌شود ولی داده‌اش سالم است. */
    case Hidden = 'hidden';

    /** از رده خارج؛ نه دیده می‌شود و نه در فهرست‌های کاری می‌آید. */
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'پیش‌نویس',
            self::Active => 'فعال',
            self::Hidden => 'مخفی',
            self::Archived => 'بایگانی',
        };
    }

    /** در فروشگاه دیده می‌شود. */
    public function isVisibleInShop(): bool
    {
        return $this === self::Active;
    }

    /**
     * وضعیتی که داده کامل می‌خواهد. پیش‌نویس عمداً ناقص می‌ماند تا
     * ادمین بتواند کار نیمه‌تمام را ذخیره کند.
     */
    public function requiresCompleteData(): bool
    {
        return $this !== self::Draft;
    }
}
