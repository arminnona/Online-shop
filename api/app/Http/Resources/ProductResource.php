<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Media;
use App\Models\Product;
use App\Models\ProductUnit;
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

            'category_id' => $product->category_id,
            'category_name' => $this->whenLoaded('category', fn (): string => $product->category->name),

            'status' => $product->status->value,
            'status_label' => $product->status->label(),
            'out_of_stock_behavior' => $product->out_of_stock_behavior->value,

            'is_tax_exempt' => $product->is_tax_exempt,

            'unit_id' => $product->unit_id,
            'unit_name' => $this->whenLoaded('unit', fn (): string => $product->unit->name),

            'base_price_rial' => $product->base_price_rial,
            'credit_cap_per_unit_rial' => $product->credit_cap_per_unit_rial,

            'allocation_strategy' => $product->allocation_strategy,
            'reserved_for_packages' => $product->reserved_for_packages,
            'low_stock_threshold' => $product->low_stock_threshold,

            'attributes' => $product->attributeValues(),

            'irc_code' => $product->irc_code,
            'brand' => $product->brand,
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

            'media' => $this->whenLoaded(
                'media',
                fn (): array => $product->media
                    ->map(fn (Media $item): array => [
                        'id' => $item->id,
                        'url' => $item->url(),
                        'alt' => $item->alt,
                        'is_primary' => $item->is_primary,
                        'sort' => $item->sort,
                    ])
                    ->all(),
            ),

            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
