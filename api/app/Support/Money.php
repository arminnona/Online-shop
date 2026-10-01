<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * تقسیم مبلغ به چند سهم، با روش **بزرگ‌ترین باقیمانده**.
 *
 * ۱. سهم هر نفر گرد به پایین حساب می‌شود.
 * ۲. ریال‌های باقیمانده یکی‌یکی به سهم‌هایی می‌روند که بیشترین کسر
 *    گردشده را داشتند.
 * ۳. اگر کسرها برابر باشند، سهمی که زودتر آمده اولویت دارد.
 *
 * نتیجه: **جمع سهم‌ها همیشه دقیقاً برابر کل است.**
 *
 * محاسبه با عدد صحیح انجام می‌شود، نه اعشاری: مقایسه کسرها با ضرب
 * متقاطع انجام می‌شود تا خطای شناور وارد پول نشود.
 *
 * @see docs/ACCOUNTING.md بخش ۰
 */
final class Money
{
    /**
     * `$total` ریال را به نسبت `$weights` تقسیم می‌کند.
     *
     * @param  int  $total  مبلغ کل به ریال (می‌تواند منفی باشد، برای مرجوعی)
     * @param  list<int>  $weights  وزن هر سهم؛ وزن صفر سهمی نمی‌گیرد
     * @return list<int> سهم‌ها، به همان ترتیب وزن‌ها
     *
     * @throws InvalidArgumentException اگر وزنی منفی باشد
     */
    public static function split(int $total, array $weights): array
    {
        if ($weights === []) {
            return [];
        }

        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new InvalidArgumentException('وزن سهم نمی‌تواند منفی باشد.');
            }
        }

        $totalWeight = array_sum($weights);

        // همه وزن‌ها صفر: مبلغ جایی برای رفتن ندارد، پس همه سهم‌ها صفر
        // می‌شوند. این حالت را بی‌صدا رد نمی‌کنیم چون در گزارش باید دیده
        // شود که مبلغ تقسیم نشده است.
        if ($totalWeight === 0) {
            return array_fill(0, count($weights), 0);
        }

        // مبلغ منفی (مرجوعی) با همان قاعده تقسیم می‌شود: علامت را بیرون
        // می‌کشیم تا «گرد به پایین» معنای یکسان داشته باشد.
        $sign = $total < 0 ? -1 : 1;
        $amount = abs($total);

        $shares = [];
        $remainders = [];
        $distributed = 0;

        foreach ($weights as $index => $weight) {
            $exact = $amount * $weight;
            $share = intdiv($exact, $totalWeight);

            $shares[$index] = $share;
            $remainders[$index] = $exact - ($share * $totalWeight);
            $distributed += $share;
        }

        $leftover = $amount - $distributed;

        if ($leftover > 0) {
            // ترتیب: کسر بزرگ‌تر اول؛ در تساوی، اندیس کوچک‌تر اول.
            $order = array_keys($remainders);

            usort($order, static function (int $a, int $b) use ($remainders): int {
                return $remainders[$b] <=> $remainders[$a] ?: $a <=> $b;
            });

            foreach ($order as $index) {
                if ($leftover === 0) {
                    break;
                }

                $shares[$index]++;
                $leftover--;
            }
        }

        return array_map(static fn (int $share): int => $share * $sign, array_values($shares));
    }

    /**
     * مبلغ بدون مالیات و مالیات، از مبلغی که **شامل مالیات** است.
     *
     * ```
     * net = round( gross × 100 / (100 + rate) )
     * vat = gross − net
     * ```
     *
     * @param  int  $grossRial  مبلغ شامل مالیات
     * @param  int  $rateBp  نرخ مالیات به واحد صدم درصد (۹٪ یعنی ۹۰۰)
     * @param  bool  $isExempt  کالای معاف: مالیات صفر و net برابر gross
     * @return array{net: int, vat: int}
     *
     * @see docs/ACCOUNTING.md بخش ۴
     */
    public static function splitVat(int $grossRial, int $rateBp, bool $isExempt = false): array
    {
        if ($isExempt || $rateBp === 0) {
            return ['net' => $grossRial, 'vat' => 0];
        }

        $bpPerPercent = (int) config('shop.basis_points_per_percent');
        $hundredPercent = 100 * $bpPerPercent;

        // گرد کردن به نزدیک‌ترین، با عدد صحیح: افزودن نیمِ مقسوم‌علیه.
        $numerator = $grossRial * $hundredPercent;
        $denominator = $hundredPercent + $rateBp;

        $net = intdiv($numerator + intdiv($denominator, 2), $denominator);

        return ['net' => $net, 'vat' => $grossRial - $net];
    }

    /**
     * درصدی از یک مبلغ، به ریال صحیح.
     *
     * گرد کردن به نزدیک‌ترین ریال است و با عدد صحیح انجام می‌شود (نیمِ
     * مقسوم‌علیه به صورت کسر اضافه می‌شود)، تا تخفیف جشنواره روی دو
     * ماشین مختلف یک عدد بدهد. `round()` شناور چنین تضمینی ندارد.
     *
     * @param  int  $amountRial  مبلغ پایه
     * @param  int  $rateBp  نرخ به واحد صدم درصد (۱۵٪ یعنی ۱۵۰۰)
     *
     * @throws InvalidArgumentException اگر نرخ منفی باشد
     *
     * @see docs/SPEC.md بخش ۷
     */
    public static function percent(int $amountRial, int $rateBp): int
    {
        if ($rateBp < 0) {
            throw new InvalidArgumentException('نرخ درصد نمی‌تواند منفی باشد.');
        }

        $hundredPercent = 100 * (int) config('shop.basis_points_per_percent');

        return intdiv(
            $amountRial * $rateBp + intdiv($hundredPercent, 2),
            $hundredPercent,
        );
    }

    /**
     * درصدی از یک مبلغ، **به سمت پایین** گرد شده.
     *
     * دو تابع داریم و این تکرار نیست؛ دو قاعده مختلف از دو سند است:
     *
     *   • `percent` به نزدیک‌ترین ریال گرد می‌کند — تخفیف جشنواره
     *     (SPEC §۷).
     *   • این یکی کف می‌گیرد — **کارمزد شریک** و **اعتبار مشتری**
     *     (ACCOUNTING §۵ و §۶ که صریحاً `floor` نوشته‌اند).
     *
     * دلیلِ خودِ قاعده: هر دوی این‌ها کسری‌اند که از کسی برداشته
     * می‌شود. گرد کردن به بالا یعنی یک ریال بیشتر از شریک کارمزد
     * بگیریم یا یک ریال بیشتر از سودِ شرکای اصلی اعتبار بدهیم. در هزار
     * ردیف، همان یک ریال‌ها جمع می‌شوند و با سند جور درنمی‌آیند.
     *
     * مبلغ منفی هم کف می‌گیرد، ولی فراخوان‌های ما همیشه `max(0, …)` را
     * اول اعمال می‌کنند، چون کارمزدِ منفی معنا ندارد.
     *
     * @param  int  $rateBp  نرخ به واحد صدم درصد (۲۰٪ یعنی ۲۰۰۰)
     *
     * @throws InvalidArgumentException اگر نرخ منفی باشد
     *
     * @see docs/ACCOUNTING.md بخش ۵ و ۶
     */
    public static function percentFloor(int $amountRial, int $rateBp): int
    {
        if ($rateBp < 0) {
            throw new InvalidArgumentException('نرخ درصد نمی‌تواند منفی باشد.');
        }

        $hundredPercent = 100 * (int) config('shop.basis_points_per_percent');

        // `intdiv` به سمت صفر می‌برد، نه به سمت منهای بی‌نهایت؛ برای
        // مبلغ منفی خودمان یک واحد پایین می‌آییم تا واقعاً کف باشد.
        $product = $amountRial * $rateBp;
        $floored = intdiv($product, $hundredPercent);

        return $product < 0 && $product % $hundredPercent !== 0 ? $floored - 1 : $floored;
    }
}
