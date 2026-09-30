<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * رفتار کالا وقتی موجودی آزادش صفر است.
 *
 * @see docs/SPEC.md بخش ۴
 */
enum OutOfStockBehavior: string
{
    /** از فهرست فروشگاه حذف می‌شود. */
    case Hide = 'hide';

    /** با برچسب «ناموجود» نمایش داده می‌شود. */
    case ShowLabel = 'show_label';

    public function label(): string
    {
        return match ($this) {
            self::Hide => 'مخفی شود',
            self::ShowLabel => 'با برچسب ناموجود نمایش داده شود',
        };
    }
}
