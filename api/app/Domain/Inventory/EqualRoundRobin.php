<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * تقسیم «مساوی با چرخش» — تنها روش کسر موجودی در فاز ۱.
 *
 * تعداد به طور مساوی بین مالک‌هایی که موجودی دارند پخش می‌شود. سه نکته
 * که ساده‌سازی‌شان الگوریتم را غلط می‌کند:
 *
 *   ۱. **باقیمانده بخش‌پذیر نیست.** ۷ واحد بین ۳ مالک یعنی ۲ و ۲ و ۳.
 *      آن یک واحد اضافه از بعد از `lastOwnerId` داده می‌شود، نه همیشه
 *      به اولی، وگرنه یک مالک در درازمدت همیشه بیشتر می‌فروشد.
 *
 *   ۲. **کمبود یک مالک از بقیه جبران می‌شود.** اگر سهم مساوی ۵ باشد و
 *      مالکی فقط ۲ تا داشته باشد، ۳ واحد باقی‌مانده دوباره بین بقیه
 *      پخش می‌شود. برای همین حلقه است، نه یک تقسیم.
 *
 *   ۳. **ترتیب ورودی مهم است.** `$freeByOwner` باید به همان ترتیبی
 *      باشد که نوبت روی آن معنا دارد (ترتیب `sort` و `id` مالک‌ها)،
 *      چون چرخش روی همین ترتیب می‌گردد.
 *
 * این کلاس هیچ چیزی را نمی‌خواند و نمی‌نویسد؛ ورودی و خروجی و بس. برای
 * همین تستش بدون دیتابیس ممکن است.
 *
 * @see docs/SPEC.md بخش ۱۰ — docs/DECISIONS.md تصمیم ۷۱
 */
final class EqualRoundRobin
{
    /**
     * @param  array<int, int>  $freeByOwner  شناسه مالک ← موجودی آزاد، به ترتیب نوبت
     * @param  int|null  $lastOwnerId  آخرین مالکی که در تقسیم قبلی باقیمانده گرفت
     */
    public function split(int $needed, array $freeByOwner, ?int $lastOwnerId = null): Allocation
    {
        if ($needed <= 0) {
            return new Allocation([], 0, $lastOwnerId);
        }

        // مالک بدون موجودی در تقسیم شرکت نمی‌کند، ولی جایش در ترتیب
        // نوبت محفوظ است: ترتیب از همین آرایه می‌آید.
        $capacity = array_filter($freeByOwner, fn (int $free): bool => $free > 0);

        $given = [];
        $remaining = $needed;
        $turn = $lastOwnerId;

        while ($remaining > 0) {
            $active = array_keys(array_filter($capacity, fn (int $free): bool => $free > 0));

            if ($active === []) {
                break;
            }

            $share = intdiv($remaining, count($active));

            if ($share === 0) {
                // کمتر از یک واحد برای هر مالک مانده: نوبتی، یکی‌یکی.
                foreach ($this->startingAfter($active, $turn) as $ownerId) {
                    if ($remaining === 0) {
                        break;
                    }

                    $given[$ownerId] = ($given[$ownerId] ?? 0) + 1;
                    $capacity[$ownerId]--;
                    $remaining--;
                    $turn = $ownerId;
                }

                continue;
            }

            foreach ($active as $ownerId) {
                // مالکی که سهم مساوی را ندارد، همان‌قدر که دارد می‌دهد و
                // بقیه در دور بعد بین دیگران پخش می‌شود.
                $take = min($share, $capacity[$ownerId]);

                $given[$ownerId] = ($given[$ownerId] ?? 0) + $take;
                $capacity[$ownerId] -= $take;
                $remaining -= $take;
            }
        }

        return new Allocation($given, $remaining, $turn);
    }

    /**
     * ترتیب مالک‌ها، شروع از **بعد از** مالک نوبت.
     *
     * اگر مالک نوبت در این تقسیم شرکت نداشته باشد (موجودی‌اش تمام شده
     * یا اولین تقسیم است)، از اول فهرست شروع می‌شود.
     *
     * @param  list<int>  $owners
     * @return list<int>
     */
    private function startingAfter(array $owners, ?int $after): array
    {
        if ($after === null) {
            return $owners;
        }

        $at = array_search($after, $owners, true);

        if ($at === false) {
            return $owners;
        }

        return array_merge(
            array_slice($owners, $at + 1),
            array_slice($owners, 0, $at + 1),
        );
    }
}
