<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Pricing\PaymentType;
use App\Models\Cart;
use App\Models\Customer;

/**
 * پیش‌فاکتور چکیِ سبد برای مشتری وارد‌شده: جمع نقدی و چکی کنار هم،
 * اهلیت، سقف باقی‌مانده و مدت چک.
 *
 * فقط می‌خواند. قیمت چکی فقط برای مشتریِ گروه مجاز و بدون چک برگشتی
 * محاسبه می‌شود؛ در غیر این‌صورت `cheque_total_rial` و قیمت ردیف‌ها
 * `null` است. جمع چکی هم `null` است اگر **هر** ردیف قابل‌خرید قیمت
 * چکی نداشته باشد (سفارش چکی با قیمت مخلوط ممکن نیست).
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
final class ChequeQuote
{
    public function __construct(
        private readonly CartContents $contents,
        private readonly ChequeEligibility $eligibility,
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
        $maxDays = null;
        $perLine = [];

        if ($cart !== null && $visible && $cashLines !== []) {
            $chequeLines = $this->contents->lines($cart, $customer, PaymentType::Cheque);
            $buyable = array_values(array_filter($chequeLines, fn (CartLine $l): bool => $l->isBuyable()));

            foreach ($chequeLines as $line) {
                $has = $line->price->paymentType === PaymentType::Cheque;
                $perLine[] = [
                    'id' => $line->cartItemId,
                    'name' => $line->item->getAttribute('name'),
                    'cheque_available' => $has,
                    'max_cheque_days' => $has ? $line->price->maxChequeDays : null,
                ];
            }

            $allHave = $buyable !== [] && array_reduce(
                $buyable,
                fn (bool $carry, CartLine $l): bool => $carry && $l->price->paymentType === PaymentType::Cheque,
                true,
            );

            if ($allHave) {
                $chequeTotal = (int) $this->contents->totals($chequeLines)['total_rial'];

                $days = array_filter(
                    array_map(fn (CartLine $l): ?int => $l->price->maxChequeDays, $buyable),
                    fn (?int $d): bool => $d !== null,
                );
                $maxDays = min(365, $days === [] ? 365 : min($days));
            }
        }

        // سهم چکی را سیستم تعیین می‌کند: min(جمع چکی، سقف باقی‌مانده)؛ بقیه نقد.
        // اگر کل سفارش در سقف بجا شود، سفارش «فقط‌چکی» است.
        $portion = $chequeTotal !== null && $eligibility->eligible
            ? min($chequeTotal, $eligibility->availableLimitRial)
            : 0;

        return [
            'cash_total_rial' => (int) $cashTotals['total_rial'],
            'cheque_total_rial' => $chequeTotal,
            'eligible' => $eligibility->eligible,
            'reason' => $eligibility->reason?->value,
            'reason_label' => $eligibility->reason?->label(),
            'available_limit_rial' => $eligibility->availableLimitRial,
            'limit_rial' => $eligibility->limitRial,
            'used_rial' => $eligibility->usedRial,
            'max_cheque_days' => $maxDays,
            'max_portion_rial' => $chequeTotal === null ? 0 : min($chequeTotal, $eligibility->availableLimitRial),
            'cheque_portion_rial' => $portion,
            'cash_portion_rial' => $portion > 0 ? (int) $chequeTotal - $portion : 0,
            'cheque_only' => $portion > 0 && $portion === $chequeTotal,
            'lines' => $perLine,
        ];
    }
}
