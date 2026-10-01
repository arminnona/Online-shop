<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * یک ردیف از نتیجه رزرو: از کدام دسته، چند عدد، با چه قیمت خریدی.
 *
 * `unitCostRial` اینجا کپی می‌شود و بعداً از دسته خوانده نمی‌شود: سود
 * هر ردیف سفارش بر پایه قیمت خرید **همان لحظه** حساب می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۱ — docs/ACCOUNTING.md بخش ۵
 */
final readonly class ReservedStock
{
    public function __construct(
        public int $stockLotId,
        public int $ownerId,
        public int $qty,
        public int $unitCostRial,
    ) {}
}
