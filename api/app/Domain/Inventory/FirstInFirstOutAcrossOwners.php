<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * تقسیم «اول‌ورود» — یکی از چهار روش کسر موجودی (SPEC بخش ۱۰).
 *
 * قدیمی‌ترین دسته **در کل محصول** اول خالی می‌شود، بدون توجه به اینکه
 * مالکش کیست. این با قاعده‌ی همیشگی «داخل سهم هر مالک، اول‌ورود» فرق
 * دارد: آن قاعده بعد از تعیین سهم هر مالک اجرا می‌شود، ولی اینجا خودِ
 * سهم هم از همین ترتیب سنی درمی‌آید — دسته قدیمی‌تر مالک دیگری می‌تواند
 * زودتر از دسته تازه‌تر همین مالک مصرف شود.
 *
 * **چرا خروجی‌اش هم `Allocation` (جمع هر مالک) است و نه فهرست دسته:**
 * برای هر مالک، دسته‌هایی که اینجا مصرف می‌شوند همیشه یک **پیشوند** از
 * ترتیب سنی خودِ همان مالک‌اند — چون اگر دسته میانیِ یک مالک مصرف شده
 * باشد، هر دسته قدیمی‌تر از آن (چه مال همین مالک چه مالک دیگر) باید
 * قبلاً تمام شده باشد، و دسته‌های قدیمی‌تر همین مالک هم از این قاعده
 * مستثنا نیستند. پس «جمع هر مالک» به‌علاوه قدم همیشگی ReserveStock
 * («داخل سهم مالک، اول‌ورود») دقیقاً همان دسته‌های واقعی را دوباره
 * می‌سازد — بدون نیاز به مسیر جداگانه‌ای در ReserveStock.
 *
 * این روش هم **نوبت** ندارد: ترتیب از سن دسته‌هاست، نه از حافظه بین
 * فروش‌ها.
 *
 * @see docs/SPEC.md بخش ۱۰
 */
final class FirstInFirstOutAcrossOwners
{
    /**
     * @param  list<LotStock>  $lots  دسته‌های آزاد این محصول؛ ترتیب ورودی اهمیتی ندارد،
     *                                خودِ این متد بر اساس `lotId` مرتب می‌کند
     */
    public function split(int $needed, array $lots): Allocation
    {
        if ($needed <= 0) {
            return new Allocation([], 0, null);
        }

        usort($lots, fn (LotStock $a, LotStock $b): int => $a->lotId <=> $b->lotId);

        $given = [];
        $remaining = $needed;

        foreach ($lots as $lot) {
            if ($remaining === 0) {
                break;
            }

            if ($lot->free <= 0) {
                continue;
            }

            $take = min($remaining, $lot->free);
            $given[$lot->ownerId] = ($given[$lot->ownerId] ?? 0) + $take;
            $remaining -= $take;
        }

        return new Allocation($given, $remaining, null);
    }
}
