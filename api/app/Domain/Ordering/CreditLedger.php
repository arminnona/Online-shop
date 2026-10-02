<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * مانده واقعیِ هر ردیف کسب‌شده از دفتر اعتبار یک مشتری.
 *
 * دفتر فقط-درج است و مصرف به یک ردیف خاص اشاره نمی‌کند (`SpendCredit`):
 * یک عدد منفیِ تک برای کل مبلغ خرج‌شده. پس «چقدر از این ردیف خاص هنوز
 * نمانده» جایی ذخیره نشده و باید از تاریخچه بازسازی شود — درست مثل
 * موجودی انبار که از جمع حرکت‌ها درمی‌آید.
 *
 * بازسازی به همان **ترتیب مصرف واقعی** انجام می‌شود (زودتر منقضی، بعد
 * قدیمی‌تر — ACCOUNTING §۶): کل مبلغ خرج‌شده را روی ردیف‌های کسب‌شده،
 * به همین ترتیب، یکی‌یکی می‌ریزد.
 *
 * هیچ چیزی نمی‌خواند و نمی‌نویسد؛ ورودی و خروجی و بس — همان دلیلی که
 * `EqualRoundRobin` بدون دیتابیس تست می‌شود.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class CreditLedger
{
    /**
     * @param  list<array{id: int, amount_rial: int}>  $earnEntriesInConsumeOrder  ردیف‌های کسب‌شده، به ترتیب مصرف
     * @param  int  $totalSpentRial  جمع قدرمطلق همه ردیف‌های «مصرف» (عدد نامنفی)
     * @return array<int, int> شناسه ردیف ← مانده‌اش (صفر یا بیشتر)
     */
    public function remainingByEntry(array $earnEntriesInConsumeOrder, int $totalSpentRial): array
    {
        $toConsume = max(0, $totalSpentRial);
        $remaining = [];

        foreach ($earnEntriesInConsumeOrder as $entry) {
            $take = min($toConsume, $entry['amount_rial']);
            $remaining[$entry['id']] = $entry['amount_rial'] - $take;
            $toConsume -= $take;
        }

        return $remaining;
    }
}
