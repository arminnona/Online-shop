<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Ordering\CartLine;
use App\Domain\Pricing\ResolvePrice;

/**
 * ردیف سبد برای پاسخ API؛ سبد فروشگاه و سبد ادمین یک شکل می‌دهند.
 */
final class CartLinePayload
{
    /**
     * @return array<string, mixed>
     */
    public static function make(CartLine $line): array
    {
        $plan = app(ResolvePrice::class)->chequePlan($line->item);
        // قیمت نقدِ پایهٔ هر واحد پایه، مبنای طرح چک؛ فقط وقتی این بیننده می‌تواند چکی بخرد.
        $cashUnit = ($line->isCheque() ? $line->price : $line->chequePrice)?->cashUnitRial;

        return [
            'id' => $line->cartItemId,
            'item_type' => $line->itemType,
            'item_id' => $line->item->getKey(),
            'name' => $line->item->getAttribute('name'),
            'slug' => $line->item->getAttribute('slug'),
            'qty' => $line->qty,
            'base_qty' => $line->baseQty,
            'factor' => $line->factor,
            'unit_id' => $line->unitId,
            'unit_name' => $line->unitName,

            // قیمت هر واحد انتخابی — همان عددی که مشتری می‌بیند
            'unit_price_rial' => $line->unitPriceRial(),
            'compare_at_rial' => $line->price->compareAtRial(),
            'price_source' => $line->price->source->value,
            'price_source_label' => $line->price->source->label(),

            // فقط برای مشتری مجاز به خرید چکی؛ جمع نقدی/چکی سبد در `cart.cheque`
            'cheque_price' => $line->chequePrice === null ? null : [
                'unit_price_rial' => $line->chequePrice->unitPriceRial * $line->factor,
                'max_cheque_days' => $line->chequePrice->maxChequeDays,
            ],

            // امکان خرید چکی برای همه (نشان «چک»)، جدا از دیدنِ قیمت چکی
            'cheque_available' => $plan !== null,

            // حالتی که مشتری برای این ردیف انتخاب کرده، و حالتی که واقعاً حساب شد
            'payment_type' => $line->choice ?? $line->price->paymentType->value,
            'priced_as' => $line->price->paymentType->value,
            'cheque_days' => $line->isCheque() ? $line->price->chequeDays : null,
            'cheque_percent' => $line->isCheque() ? $line->price->chequePercent : null,
            // چرا ردیفِ چکی نقدی حساب شد
            'cheque_notice' => $line->chequeNotice,
            // دادهٔ نمودار مدت این ردیف؛ null یعنی این بیننده این کالا را چکی نمی‌خرد
            'cheque_plan' => $plan === null || $cashUnit === null ? null : [
                'cash_unit_rial' => $cashUnit,
                'points' => $plan->points,
                'step' => $plan->step,
                'max_days' => $plan->maxDays(),
            ],

            'gross_rial' => $line->grossRial,
            'net_rial' => $line->netRial,
            'vat_rial' => $line->vatRial,

            'available' => $line->available,
            'problem' => $line->problem,
        ];
    }
}
