<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Loyalty\ChequeEligibilityResult;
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
     * حساب سبدی که هر ردیفش نقدی یا چکیِ خودش است (`CartContents::chosenLines`).
     *
     *   • **مبلغ چکی** = جمع ردیف‌های چکی (+ ارسال، اگر ردیف نقدی نباشد).
     *   • اگر از سقف اعتبار بیشتر شود، بخش اضافه **به یک نسبت از همهٔ ردیف‌های
     *     چکی** کم و نقد می‌شود و آن بخش با قیمت نقد حساب می‌شود: سهم پوشش
     *     `f = سقف ÷ مبلغ چکی`، هر ردیف «نقد + f × سود». بخش چکی دقیقاً سقف
     *     می‌شود، بخش نقدی سود ندارد، و چون نسبت همه یکی است رأس عوض نمی‌شود.
     *   • **رأس** میانگین وزنیِ روز ردیف‌های چکی (`ChequeTerms::chosenTerm`).
     *
     * مهمان سقفی ندارد (`null`): فقط برای نمایش، بدون کم شدن.
     *
     * @param  list<CartLine>  $lines  ردیف‌ها در سهم پوشش ۱
     * @param  array<string, mixed>  $totals
     * @return array{lines: list<CartLine>, totals: array<string, mixed>, has_cheque: bool, coverage: float, full_rial: int, portion: int, cash_portion: int, term_days: int|null, single_max_days: int|null, interest_waived_rial: int, eligibility: ChequeEligibilityResult|null}
     */
    public function settle(Cart $cart, ?Customer $customer, array $lines, array $totals): array
    {
        $buyable = array_values(array_filter($lines, fn (CartLine $l): bool => $l->isBuyable()));
        $cheque = array_values(array_filter($buyable, fn (CartLine $l): bool => $l->isCheque()));
        $hasCash = count($cheque) !== count($buyable);
        $shipping = (int) $totals['shipping_rial'];
        $eligibility = $customer === null || $cheque === [] ? null : $this->eligibility->for($customer);

        $sum = fn (array $rows): int => array_sum(array_map(
            fn (CartLine $l): int => $l->isBuyable() && $l->isCheque() ? $l->grossRial : 0,
            $rows,
        )) + ($hasCash ? 0 : $shipping);

        $full = $cheque === [] ? 0 : $sum($lines);
        $coverage = $eligibility === null ? 1.0 : ChequeTerms::coverage($eligibility->availableLimitRial, $full);

        if ($coverage < 1.0) {
            $lines = $this->contents->chosenLines($cart, $customer, $coverage);
            $totals = $this->contents->totals($lines);
        }

        $base = $cheque === [] ? 0 : $sum($lines);
        $portion = $eligibility === null ? $base : min($base, $eligibility->availableLimitRial);
        $term = $cheque === [] ? null : ChequeTerms::chosenTerm($lines);

        return [
            'lines' => $lines,
            'totals' => $totals,
            'has_cheque' => $cheque !== [],
            'coverage' => $coverage,
            'full_rial' => $full,
            'portion' => $portion,
            'cash_portion' => (int) $totals['total_rial'] - $portion,
            'term_days' => $term,
            'single_max_days' => $term === null ? null : $this->singleMaxDays($cheque, $term),
            // سودی که از بخشِ نقدشده گرفته نشد
            'interest_waived_rial' => $full - $base,
            'eligibility' => $eligibility,
        ];
    }

    /**
     * پیش‌فاکتور سبدِ «هر ردیف حالت خودش» برای سبد و صفحهٔ پرداخت.
     *
     * عددهای ردیف‌ها (قیمت و تاریخ هر کالا) در سهم پوشش ۱ می‌مانند؛ کم شدنِ
     * بخش بالای سقف فقط در جمع‌ها دیده می‌شود. داده‌ی نمودار هر ردیف چکی هم
     * می‌آید تا کشیدن تاریخ، بی‌درخواست قیمت و رأس را نشان بدهد.
     *
     * @param  list<CartLine>  $lines  ردیف‌ها در سهم پوشش ۱
     * @param  array<string, mixed>  $totals
     * @return array<string, mixed>
     */
    public function chosen(?Cart $cart, ?Customer $customer, array $lines, array $totals): array
    {
        $settled = $cart === null
            ? null
            : $this->settle($cart, $customer, $lines, $totals);
        $eligibility = $settled['eligibility'] ?? ($customer === null ? null : $this->eligibility->for($customer));

        return [
            'has_cheque' => $settled['has_cheque'] ?? false,
            'total_rial' => (int) ($settled['totals']['total_rial'] ?? $totals['total_rial']),
            'full_cheque_rial' => $settled['full_rial'] ?? 0,
            'cheque_portion_rial' => $settled['portion'] ?? 0,
            'cash_portion_rial' => $settled['cash_portion'] ?? (int) $totals['total_rial'],
            'interest_waived_rial' => $settled['interest_waived_rial'] ?? 0,
            'coverage' => $settled['coverage'] ?? 1.0,
            'term_days' => $settled['term_days'] ?? null,
            'single_max_days' => $settled['single_max_days'] ?? null,
            'max_count' => $this->settings->int('cheque.max_count'),
            'min_amount_rial' => $this->settings->int('cheque.min_amount_rial'),
            'shipping_rial' => (int) $totals['shipping_rial'],

            'signed_in' => $customer !== null,
            'eligible' => $eligibility?->eligible,
            'reason' => $eligibility?->reason?->value,
            'reason_label' => $eligibility?->reason?->label(),
            // null یعنی مهمان: سقفی معلوم نیست
            'available_limit_rial' => $eligibility?->availableLimitRial,
            'limit_rial' => $eligibility?->limitRial,
            'used_rial' => $eligibility?->usedRial,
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
