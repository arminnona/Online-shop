<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Pricing\PaymentType;

/**
 * حساب «رأس»: سقف روز سبد، روز هر ردیف، و پنجرهٔ چک بعدی.
 *
 * **سقف سبد** میانگین وزنیِ سقف مدت کالاها بر اساس مبلغ نقدشان است:
 * کالای ۱۰ میلیونی با سقف ۳۰ روز و کالای ۲۰ میلیونی با سقف ۶۰ روز،
 * سقف (۱۰×۳۰ + ۲۰×۶۰) ÷ ۳۰ = ۵۰ روز می‌دهند.
 *
 * **روز هر ردیف** به همان نسبتی کم می‌شود که مشتری از سقف کم کرده:
 * در روز ۵۰ (سقف)، هر کالا با سقف خودش حساب می‌شود (۳۰ و ۶۰)؛ در روز ۲۵
 * با نصفش (۱۵ و ۳۰). «پول × روز» همیشه تراز است: پولِ کالای کوتاه‌مدت
 * دیرتر می‌رسد، ولی پولِ کالای بلندمدت به همان اندازه زودتر.
 *
 * **چک‌ها** هر تعداد و هر مبلغی باشند، جمعشان مبلغ سفارش است و رأسشان
 * (میانگین روزها، وزنی بر اساس مبلغ) از تاریخ تسویه دیرتر نمی‌شود.
 *
 * فرانت (`web/src/lib/cheque-math.ts`) همین حساب‌ها را دارد تا نمودار و
 * پیشنهاد چک بعدی بی‌درخواست جابه‌جا شوند؛ ثبت سفارش دوباره همین‌جا
 * می‌سنجد.
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class ChequeTerms
{
    /**
     * سقف روز سبد؛ فقط ردیف‌های قابل خریدِ دارای قیمت چکی.
     *
     * رو به پایین گرد می‌شود: یک روز کمتر، به ضرر مشتری نیست ولی یک روز
     * بیشتر، چک را از سقف کالاها رد می‌کند.
     *
     * @param  list<CartLine>  $lines  ردیف‌هایی که با قیمت چکی حساب شده‌اند
     */
    public static function ceiling(array $lines): int
    {
        $weight = 0;
        $weighted = 0;

        foreach ($lines as $line) {
            $price = $line->price;

            if (! $line->isBuyable() || $price->paymentType !== PaymentType::Cheque || $price->maxChequeDays === null) {
                continue;
            }

            $amount = (int) $price->cashUnitRial * $line->baseQty;
            $weight += $amount;
            $weighted += $amount * $price->maxChequeDays;
        }

        return $weight <= 0 ? 0 : intdiv($weighted, $weight);
    }

    /**
     * رأس سبدی که هر ردیفش مدت خودش را دارد: میانگین وزنیِ روزِ ردیف‌های
     * چکی، وزن = مبلغ چکیِ هر ردیف.
     *
     * رو به پایین گرد می‌شود تا رأس چک‌ها از تاریخی که مشتری برای کالاها
     * انتخاب کرده دیرتر نشود.
     *
     * @param  list<CartLine>  $lines
     */
    public static function chosenTerm(array $lines): int
    {
        $weight = 0;
        $weighted = 0;

        foreach ($lines as $line) {
            if (! $line->isBuyable() || ! $line->isCheque()) {
                continue;
            }

            $weight += $line->grossRial;
            $weighted += $line->grossRial * (int) $line->price->chequeDays;
        }

        return $weight <= 0 ? 0 : intdiv($weighted, $weight);
    }

    /**
     * درصد افزودهٔ چک روی کل سبد: میانگین وزنیِ درصد هر ردیف، وزن = مبلغ نقدشان.
     *
     * @param  list<CartLine>  $lines  ردیف‌هایی که با قیمت چکی حساب شده‌اند
     */
    public static function weightedPercent(array $lines): float
    {
        $weight = 0;
        $weighted = 0.0;

        foreach ($lines as $line) {
            $price = $line->price;

            if (! $line->isBuyable() || $price->paymentType !== PaymentType::Cheque || $price->cashUnitRial === null) {
                continue;
            }

            $cash = (int) $price->cashUnitRial * $line->baseQty;
            $weight += $cash;
            $weighted += $cash * (float) $price->chequePercent;
        }

        return $weight <= 0 ? 0.0 : round($weighted / $weight, 4);
    }

    /**
     * درصد افزودهٔ پیشنهادی برای مدتی بیشتر از سقف سبد.
     *
     * طرح چک از (روز ۰، ۰٪) شروع می‌شود و خطی بالا می‌رود؛ پس درصد روز سقف
     * را به نسبت مدت به سقف بزرگ می‌کنیم: روز ۹۰ با سقف ۶۰ یعنی ۱٫۵ برابر
     * درصدِ سقف. فقط یک پیشنهاد است و کارمند عددش را عوض می‌کند.
     *
     * @param  list<CartLine>  $atCeiling  ردیف‌ها با قیمت چکی در سقف
     */
    public static function suggestedMarkup(array $atCeiling, int $day): float
    {
        $ceiling = self::ceiling($atCeiling);
        $cash = 0;
        $cheque = 0;

        foreach ($atCeiling as $line) {
            if (! $line->isBuyable() || $line->price->paymentType !== PaymentType::Cheque || $line->price->cashUnitRial === null) {
                continue;
            }

            $cash += (int) $line->price->cashUnitRial * $line->baseQty;
            $cheque += $line->grossRial;
        }

        if ($cash <= 0 || $ceiling <= 0) {
            return 0.0;
        }

        $atCeilingPercent = max(0.0, ($cheque / $cash - 1) * 100);

        return round($atCeilingPercent * $day / $ceiling, 4);
    }

    /**
     * گام سبد: **بزرگ‌ترینِ** گام کالاها.
     *
     * کالای ماهانه نباید با مدت ۴۵ روزه فروخته شود؛ پس اگر یکی ماهانه و
     * دیگری ۱۰ روزه باشد، سبد ماهانه انتخاب می‌شود.
     *
     * @param  list<CartLine>  $lines
     */
    public static function step(array $lines): int
    {
        $step = 1;

        foreach ($lines as $line) {
            if ($line->isBuyable() && $line->price->paymentType === PaymentType::Cheque) {
                $step = max($step, (int) ($line->price->chequeStep ?? 1));
            }
        }

        return $step;
    }

    /** روزی که یک ردیف با سقف `$cap` در تاریخ تسویه `$day` حساب می‌شود. */
    public static function lineDays(int $cap, int $day, int $ceiling): int
    {
        if ($ceiling <= 0 || $day <= 0) {
            return 0;
        }

        return max(0, min($cap, (int) round($cap * $day / $ceiling)));
    }

    /**
     * سهمی از سود چک که گرفته می‌شود.
     *
     * اگر سقف اعتبار چکی مشتری کل سفارش را نپوشاند، بقیه نقد گرفته می‌شود
     * و سود فقط روی بخش چکی است: با سهم `f`، مبلغ سفارش «نقد + f × سود» و
     * سهم چک «f × مبلغ کامل چکی» می‌شود؛ پس f = سقف ÷ مبلغ کامل چکی.
     */
    public static function coverage(int $availableLimitRial, int $fullChequeTotalRial): float
    {
        if ($fullChequeTotalRial <= 0 || $availableLimitRial >= $fullChequeTotalRial) {
            return 1.0;
        }

        return max(0.0, $availableLimitRial / $fullChequeTotalRial);
    }

    /**
     * رأس چند چک (روز، اعشاری).
     *
     * @param  list<array{amount: int, day: int}>  $cheques
     */
    public static function weightedDay(array $cheques): float
    {
        $amount = 0;
        $weighted = 0;

        foreach ($cheques as $cheque) {
            $amount += $cheque['amount'];
            $weighted += $cheque['amount'] * $cheque['day'];
        }

        return $amount <= 0 ? 0.0 : $weighted / $amount;
    }

    /**
     * پنجرهٔ چک بعدی: مبلغ باقی‌مانده و دیرترین روزی که اگر **همهٔ**
     * باقی‌مانده در یک چک بیاید، رأس از تاریخ تسویه رد نشود.
     *
     * رو به پایین گرد می‌شود و به سقف تک‌چک می‌چسبد. `null` یعنی دیگر
     * مبلغی نمانده.
     *
     * @param  list<array{amount: int, day: int}>  $cheques  چک‌های ثبت‌شده
     * @return array{remaining: int, latest_day: int}|null
     */
    public static function nextWindow(int $portionRial, int $termDays, array $cheques, int $singleMaxDays): ?array
    {
        $used = 0;
        $usedMoneyDays = 0;

        foreach ($cheques as $cheque) {
            $used += $cheque['amount'];
            $usedMoneyDays += $cheque['amount'] * $cheque['day'];
        }

        $remaining = $portionRial - $used;

        if ($remaining <= 0) {
            return null;
        }

        $latest = (int) floor(($portionRial * $termDays - $usedMoneyDays) / $remaining);

        return ['remaining' => $remaining, 'latest_day' => min($singleMaxDays, $latest)];
    }
}
