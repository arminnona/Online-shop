<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * نوع شریک.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۲۰
 */
enum OwnerType: string
{
    /** بدون کارمزد؛ درصد سهم دارد و هزینه اعتبار را می‌دهد. */
    case Core = 'core';

    /** کارمزد درصدی از سود می‌دهد. */
    case Regular = 'regular';

    public function label(): string
    {
        return match ($this) {
            self::Core => 'شریک اصلی',
            self::Regular => 'شریک عادی',
        };
    }
}
