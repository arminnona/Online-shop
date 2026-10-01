<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * خروجی حساب یک ردیف سفارش.
 *
 * `corePoolRial` هم برمی‌گردد، هرچند در جدولی ذخیره نمی‌شود: سقف سوم
 * اعتبار همین است و بدون دیدنش نمی‌شود فهمید چرا اعتبار از درصد مشتری
 * کمتر درآمد.
 *
 * @see docs/ACCOUNTING.md بخش ۵ و ۶
 */
final readonly class LineAccountingResult
{
    /**
     * @param  list<array<string, mixed>>  $allocations  ردیف‌های دفتر مالکیت، آماده درج
     * @param  list<array<string, mixed>>  $ownerShares  جمع‌بندی هر مالک، آماده درج
     */
    public function __construct(
        public array $allocations,
        public array $ownerShares,
        public int $lineNetRial,
        public int $corePoolRial,
        public int $earnedCreditRial,
    ) {}
}
