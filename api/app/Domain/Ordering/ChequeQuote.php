<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvePrice;
use App\Models\Cart;
use App\Models\Customer;
use App\Support\Settings;

/**
 * پیش‌فاکتور چکیِ سبد برای مشتری وارد‌شده.
 *
 * دو کار دارد:
 *
 *   ۱. **عددهای سقف سبد**: جمع چکی در سقف روز، سهم چک و نقد، اهلیت و
 *      سقف اعتبار باقی‌مانده.
 *   ۲. **داده‌ی نمودار**: برای هر ردیف، قیمت نقدِ پایه، سقف و نقطه‌های طرح
 *      چک. فرانت با همین‌ها (و همان فرمول `ChequeTerms`) جمع هر روز را
 *      بی‌درخواست حساب می‌کند، پس کشیدن دایره روی نمودار به سرور نمی‌رود.
 *
 * فقط می‌خواند. قیمت چکی فقط برای مشتریِ گروه مجاز و بدون چک برگشتی
 * محاسبه می‌شود؛ در غیر این‌صورت `cheque_total_rial` و ردیف‌ها خالی‌اند.
 * جمع چکی هم `null` است اگر **هر** ردیف قابل‌خرید طرح چک نداشته باشد
 * (سفارش چکی با قیمت مخلوط ممکن نیست).
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class ChequeQuote
{
    public function __construct(
        private readonly CartContents $contents,
        private readonly ChequeEligibility $eligibility,
        private readonly ResolvePrice $resolvePrice,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  list<CartLine>  $cashLines  ردیف‌های نقدیِ همین سبد
     * @param  array<string, mixed>  $cashTotals
     * @return array<string, mixed>
     */
    public function __invoke(?Cart $cart, Customer $customer, array $cashLines, array $cashTotals): array
    {
        $eligibility = $this->eligibility->for($customer);
        $visible = $this->eligibility->canSeeChequePrices($customer);

        $chequeTotal = null;
        $ceiling = null;
        $perLine = [];
        $singleMax = null;
        $step = 1;

        if ($cart !== null && $visible && $cashLines !== []) {
            $chequeLines = $this->contents->lines($cart, $customer, PaymentType::Cheque);
            $buyable = array_values(array_filter($chequeLines, fn (CartLine $l): bool => $l->isBuyable()));

            foreach ($chequeLines as $line) {
                $has = $line->price->paymentType === PaymentType::Cheque;
                $plan = $has ? $this->resolvePrice->chequePlan($line->item) : null;

                $perLine[] = [
                    'id' => $line->cartItemId,
                    'name' => $line->item->getAttribute('name'),
                    'buyable' => $line->isBuyable(),
                    'cheque_available' => $has,
                    'max_cheque_days' => $has ? $line->price->maxChequeDays : null,
                    'base_qty' => $line->baseQty,
                    // قیمت نقدِ پایه‌ی هر واحد پایه، بدون جشنواره
                    'cash_unit_rial' => $has ? $line->price->cashUnitRial : null,
                    'points' => $plan?->toArray()['points'],
                    'step' => $plan?->step,
                ];
            }

            $allHave = $buyable !== [] && array_reduce(
                $buyable,
                fn (bool $carry, CartLine $l): bool => $carry && $l->price->paymentType === PaymentType::Cheque,
                true,
            );

            if ($allHave) {
                $chequeTotal = (int) $this->contents->totals($chequeLines)['total_rial'];
                $ceiling = ChequeTerms::ceiling($chequeLines);
                $singleMax = $this->singleMaxDays($buyable);
                $step = ChequeTerms::step($chequeLines);
            }
        }

        // سهم چکی را سیستم تعیین می‌کند: min(جمع چکی، سقف باقی‌مانده)؛ بقیه نقد.
        // اگر سقف کل سفارش را نپوشاند، سود فقط روی بخش چکی است.
        $portion = 0;
        $total = $chequeTotal;

        if ($chequeTotal !== null && $eligibility->eligible) {
            $coverage = ChequeTerms::coverage($eligibility->availableLimitRial, $chequeTotal);

            if ($coverage < 1.0 && $cart !== null) {
                $total = (int) $this->contents->totals(
                    $this->contents->lines($cart, $customer, PaymentType::Cheque, null, $coverage),
                )['total_rial'];
            }

            $portion = min((int) $total, $eligibility->availableLimitRial);
        }

        return [
            'cash_total_rial' => (int) $cashTotals['total_rial'],
            'cheque_total_rial' => $total,
            // جمع چکی اگر سقف اعتبار کل سفارش را می‌پوشاند (برای نمایش «حداکثر»)
            'full_cheque_total_rial' => $chequeTotal,
            'eligible' => $eligibility->eligible,
            'reason' => $eligibility->reason?->value,
            'reason_label' => $eligibility->reason?->label(),
            'available_limit_rial' => $eligibility->availableLimitRial,
            'limit_rial' => $eligibility->limitRial,
            'used_rial' => $eligibility->usedRial,

            // سقف روز سبد (رأس)؛ همان «حداکثر مدت چک» قدیم
            'ceiling_days' => $ceiling,
            'max_cheque_days' => $ceiling,
            // گام انتخاب مدت سبد (بزرگ‌ترین گام کالاها)؛ خود سقف هم همیشه مجاز است
            'step' => $step,
            // دورترین چک (روز از امروز)
            'single_max_days' => $singleMax,
            'max_count' => $this->settings->int('cheque.max_count'),
            'min_amount_rial' => $this->settings->int('cheque.min_amount_rial'),
            'shipping_rial' => (int) $cashTotals['shipping_rial'],

            'max_portion_rial' => $total === null ? 0 : min($total, $eligibility->availableLimitRial),
            'cheque_portion_rial' => $portion,
            'cash_portion_rial' => $portion > 0 ? (int) $total - $portion : 0,
            'cheque_only' => $portion > 0 && $portion === $total,
            'lines' => $perLine,
        ];
    }

    /**
     * دورترین روزی که یک چک می‌تواند داشته باشد.
     *
     * `cart`: بلندترین سقف کالاهای سبد؛ `fixed`: عدد تنظیمات. هیچ‌کدام از
     * سقف سبد کمتر نمی‌شود، وگرنه یک چکِ تنها با تاریخ تسویه هم رد می‌شد.
     *
     * @param  list<CartLine>  $lines
     */
    public function singleMaxDays(array $lines, ?int $ceiling = null): int
    {
        $ceiling ??= ChequeTerms::ceiling($lines);

        if ($this->settings->get('cheque.single_max_mode') === 'fixed') {
            return max($ceiling, $this->settings->int('cheque.single_max_days'));
        }

        $longest = 0;

        foreach ($lines as $line) {
            $longest = max($longest, (int) $line->price->maxChequeDays);
        }

        return max($ceiling, $longest);
    }
}
