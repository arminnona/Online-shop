<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Pricing\ChequePlan;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * محصول برای پنل ادمین.
 *
 * مبالغ ریال و عدد صحیح‌اند؛ تبدیل به تومان فقط در فرانت.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'price_list_note' => $product->price_list_note,

            'category_id' => $product->category_id,
            'category_name' => $this->whenLoaded('category', fn (): string => $product->category->name),

            'status' => $product->status->value,
            'status_label' => $product->status->label(),
            'out_of_stock_behavior' => $product->out_of_stock_behavior->value,

            'is_tax_exempt' => $product->is_tax_exempt,

            'unit_id' => $product->unit_id,
            'unit_name' => $this->whenLoaded('unit', fn (): string => $product->unit->name),

            'base_price_rial' => $product->base_price_rial,
            'base_cheque_price_rial' => $product->base_cheque_price_rial,
            'base_cheque_max_days' => $product->base_cheque_max_days,
            'cheque_mode' => $product->cheque_mode ?? ($product->base_cheque_price_rial === null ? 'off' : 'manual'),
            'cheque_step' => $product->cheque_step,
            'cheque_points' => ChequePlan::for($product, app(Settings::class))->points ?? $product->cheque_points ?? [],
            'credit_cap_per_unit_rial' => $product->credit_cap_per_unit_rial,

            'allocation_strategy' => $product->allocation_strategy->value,
            'allocation_strategy_label' => $product->allocation_strategy->label(),
            'reserved_for_packages' => $product->reserved_for_packages,
            'low_stock_threshold' => $product->low_stock_threshold,

            'attributes' => $product->attributeValues(),

            'irc_code' => $product->irc_code,
            'brand_id' => $product->brand_id,
            'brand' => $product->brand_id === null || ! $product->relationLoaded('brand') || $product->brand === null
                ? null
                : ['id' => $product->brand->id, 'name' => $product->brand->name],
            'origin_country' => $product->origin_country,

            // یادداشت‌های آزاد: «عنوان + توضیح» که ادمین خودش ساخته.
            'notes' => $product->notes,

            // فهرست خالی یعنی همه گروه‌ها می‌بینند.
            'visible_group_ids' => $this->whenLoaded(
                'visibilityRules',
                fn (): array => $product->visibilityRules->pluck('group_id')->all(),
            ),

            'sales_units' => $this->whenLoaded(
                'productUnits',
                fn (): array => $product->productUnits
                    ->map(fn (ProductUnit $row): array => [
                        'unit_id' => $row->unit_id,
                        'unit_name' => $row->unit->name ?? null,
                        'factor' => $row->factor,
                    ])
                    ->all(),
            ),

            'media' => MediaResource::collection($this->whenLoaded('media')),

            // فهرست‌ها فقط همین را لازم دارند، نه گالری کامل.
            'primary_image' => $this->whenLoaded(
                'primaryImage',
                fn (): ?array => $product->primaryImage === null
                    ? null
                    : (new MediaResource($product->primaryImage))->resolve(),
            ),

            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
