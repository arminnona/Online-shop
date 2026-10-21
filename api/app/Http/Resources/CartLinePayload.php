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
            'cheque_available' => app(ResolvePrice::class)->chequePlan($line->item) !== null,

            'gross_rial' => $line->grossRial,
            'net_rial' => $line->netRial,
            'vat_rial' => $line->vatRial,

            'available' => $line->available,
            'problem' => $line->problem,
        ];
    }
}
