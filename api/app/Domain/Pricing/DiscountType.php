<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

/**
 * نوع تخفیف جشنواره.
 *
 * @see docs/SPEC.md بخش ۷
 */
enum DiscountType: string
{
    /** درصدی از قیمت پایه، به واحد صدم درصد. */
    case Percent = 'percent';

    /** مبلغ ثابت ریالی که از قیمت پایه کم می‌شود. */
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'درصدی',
            self::Fixed => 'مبلغ ثابت',
        };
    }
}
