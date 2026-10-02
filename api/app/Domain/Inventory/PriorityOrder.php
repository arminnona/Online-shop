<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * تقسیم «اولویت‌دار» — یکی از چهار روش کسر موجودی (SPEC بخش ۱۰).
 *
 * **آبشاری است، نه مساوی:** مالک اول تا ته موجودی‌اش خالی می‌شود، بعد
 * نوبت مالک دوم، و همین‌طور — برخلاف «مساوی با چرخش» که سهم را بین
 * همه پخش می‌کند.
 *
 * ترتیب اولویت از **ترتیب آرایه ورودی** می‌آید و ستون جدایی برایش
 * ساخته نشد: همان `owners.sort, owners.id` که برای نوبتِ «مساوی با
 * چرخش» هم به کار می‌رود. ادمین از قبل یک ترتیب ثابت برای مالک‌ها
 * تعیین کرده؛ ساختن یک فیلد «اولویت» جدا یعنی دو ترتیب برای یک واقعیت
 * که روزی از هم جدا می‌افتند.
 *
 * این روش **نوبت** ندارد: ترتیب هر بار ثابت است، پس حافظه‌ای بین
 * فروش‌ها لازم نیست.
 *
 * @see docs/SPEC.md بخش ۱۰
 */
final class PriorityOrder
{
    /**
     * @param  array<int, int>  $freeByOwner  شناسه مالک ← موجودی آزاد، به ترتیب اولویت
     */
    public function split(int $needed, array $freeByOwner): Allocation
    {
        if ($needed <= 0) {
            return new Allocation([], 0, null);
        }

        $given = [];
        $remaining = $needed;

        foreach ($freeByOwner as $ownerId => $free) {
            if ($remaining === 0) {
                break;
            }

            if ($free <= 0) {
                continue;
            }

            $take = min($remaining, $free);
            $given[$ownerId] = $take;
            $remaining -= $take;
        }

        return new Allocation($given, $remaining, null);
    }
}
