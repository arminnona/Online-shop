<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Models\OrderLineOwnerShare;
use App\Models\UnabsorbedCreditAbsorption;
use App\Models\UnabsorbedCreditCharge;
use Illuminate\Support\Facades\DB;

/**
 * جذب — یک شریک اصلی از سود همین ردیف، بدهی «اعتبار جذب‌نشده»‌اش را
 * پس می‌دهد (ACCOUNTING §۶).
 *
 * **بعد از کسر اعتبار همان فروش اجرا می‌شود:** `final_profit_rial` از
 * قبل هزینه اعتبار همین ردیف را کم کرده؛ جذب روی همان عدد نهایی کار
 * می‌کند، نه روی سود خام.
 *
 * **حداکثر تا صفر:** سود این ردیف هیچ‌وقت منفی نمی‌شود؛ اگر بدهی از
 * سود بیشتر بود، فقط به اندازه سود پس داده می‌شود و باقی بدهی می‌ماند
 * برای فروش بعدی.
 *
 * **عدد ذخیره‌شده این ردیف دست نمی‌خورد.** `final_profit_rial` با یک
 * CHECK به فرمولش قفل است و باید همان بماند — این عدد واقعیت «این
 * فروش چقدر سود ساخت» است. جذب یک رویداد **جدا** است: از سودی که قبلاً
 * ساخته شده، چه‌مقدارش به‌جای رسیدن به مالک، بدهی قدیم را صاف می‌کند.
 * ثبتش هم به همین دلیل در جدول جداست، نه با UPDATE روی این ردیف.
 *
 * **قدیمی‌ترین بدهی باز اول پرداخت می‌شود** — همان فلسفه اول‌ورود
 * مصرف اعتبار مشتری؛ با قفل روی ردیف‌های بدهی تا دو فروش هم‌زمان یک
 * بدهی را دوبار پرداخت نکنند.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class AbsorbCredit
{
    /**
     * @return int مبلغی که واقعاً جذب شد (صفر اگر شریک عادی بود یا سودی نداشت)
     */
    public function __invoke(OrderLineOwnerShare $share): int
    {
        if ($share->owner_type !== OwnerType::Core || $share->final_profit_rial <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($share): int {
            $openCharges = UnabsorbedCreditCharge::query()
                ->where('owner_id', $share->owner_id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $remainingProfit = $share->final_profit_rial;
            $absorbedTotal = 0;

            foreach ($openCharges as $charge) {
                if ($remainingProfit <= 0) {
                    break;
                }

                $paidSoFar = (int) $charge->absorptions()->sum('amount_rial');
                $owed = $charge->amount_rial - $paidSoFar;

                if ($owed <= 0) {
                    continue;
                }

                $take = min($owed, $remainingProfit);

                UnabsorbedCreditAbsorption::query()->create([
                    'charge_id' => $charge->id,
                    'order_line_owner_share_id' => $share->id,
                    'source' => CreditAbsorptionSource::Absorption,
                    'amount_rial' => $take,
                    'created_at' => now(),
                ]);

                $remainingProfit -= $take;
                $absorbedTotal += $take;
            }

            return $absorbedTotal;
        });
    }
}
