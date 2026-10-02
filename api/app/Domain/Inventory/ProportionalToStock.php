<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Support\Money;

/**
 * تقسیم «به نسبت موجودی» — یکی از چهار روش کسر موجودی (SPEC بخش ۱۰).
 *
 * مالکی که موجودی آزاد بیشتری دارد، سهم بیشتری از این فروش می‌گیرد؛
 * نسبت‌ها دقیقاً همان نسبت موجودی‌هاست.
 *
 * تقسیم با `Money::split` انجام می‌شود — همان «بزرگ‌ترین باقیمانده»ای
 * که برای تقسیم سود و مالیات به کار می‌رود. اینجا **وزن‌ها خودِ
 * ظرفیت‌اند**، پس تضمینی هست که اثبات‌کردنی است: تا وقتی نیاز از جمع
 * ظرفیت‌ها بیشتر نباشد، سهم گردشده‌ی هیچ مالکی از ظرفیتش رد نمی‌شود
 * (و واحد باقیمانده هم فقط به مالکی می‌رود که دست‌کم یک واحد جا دارد).
 * برای همین نیاز به سقف جداگانه‌ای در این کلاس نیست.
 *
 * برخلاف «مساوی با چرخش»، این روش **نوبت** ندارد: نسبت هر بار از صفر
 * حساب می‌شود و حافظه‌ای بین فروش‌ها لازم نیست.
 *
 * @see docs/SPEC.md بخش ۱۰
 */
final class ProportionalToStock
{
    /**
     * @param  array<int, int>  $freeByOwner  شناسه مالک ← موجودی آزاد
     */
    public function split(int $needed, array $freeByOwner): Allocation
    {
        if ($needed <= 0) {
            return new Allocation([], 0, null);
        }

        $capacity = array_filter($freeByOwner, fn (int $free): bool => $free > 0);
        $totalFree = array_sum($capacity);

        if ($totalFree === 0) {
            return new Allocation([], $needed, null);
        }

        // نیاز بیشتر از کل ظرفیت: تا همان‌جا که هست پخش می‌شود، نه
        // بیشتر — وگرنه تقسیم‌کننده به هر مالک بیش از آنچه دارد سهم
        // می‌داد (که خودِ `Money::split` برای این کاربرد طراحی نشده).
        $toAllocate = min($needed, $totalFree);

        $ownerIds = array_keys($capacity);
        $shares = Money::split($toAllocate, array_values($capacity));

        $given = [];

        foreach ($ownerIds as $index => $ownerId) {
            if ($shares[$index] > 0) {
                $given[$ownerId] = $shares[$index];
            }
        }

        return new Allocation($given, $needed - $toAllocate, null);
    }
}
