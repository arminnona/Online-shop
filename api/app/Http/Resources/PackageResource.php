<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Pricing\ChequePlan;
use App\Models\Package;
use App\Models\PackageItem;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * پکیج برای پنل ادمین.
 *
 * ظرفیت ستون دیتابیس نیست و هر بار حساب می‌شود، پس کنترلر آن را به
 * `additional()` می‌دهد و اینجا از همان خوانده می‌شود.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۲
 *
 * @mixin Package
 */
class PackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Package $package */
        $package = $this->resource;

        return [
            'id' => $package->id,
            'sku' => $package->sku,
            'name' => $package->name,
            'slug' => $package->slug,
            'description' => $package->description,

            // یادداشت‌های آزاد، مثل محصول.
            'notes' => $package->notes,

            'status' => $package->status->value,
            'status_label' => $package->status->label(),
            'out_of_stock_behavior' => $package->out_of_stock_behavior->value,

            'base_price_rial' => $package->base_price_rial,
            'base_cheque_price_rial' => $package->base_cheque_price_rial,
            'base_cheque_max_days' => $package->base_cheque_max_days,
            'cheque_mode' => $package->cheque_mode ?? ($package->base_cheque_price_rial === null ? 'off' : 'manual'),
            'cheque_step' => $package->cheque_step,
            'cheque_points' => ChequePlan::for($package, app(Settings::class))->points ?? $package->cheque_points ?? [],
            'credit_cap_per_unit_rial' => $package->credit_cap_per_unit_rial,

            'share_mode' => $package->share_mode->value,
            'share_mode_label' => $package->share_mode->label(),

            'items' => $this->whenLoaded('items', fn (): array => $package->items
                ->map(fn (PackageItem $item): array => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name,
                    'product_sku' => $item->product->sku,
                    'base_price_rial' => $item->product->base_price_rial,
                    'is_tax_exempt' => $item->product->is_tax_exempt,
                    'qty' => $item->qty,
                    'manual_share_bp' => $item->manual_share_bp,
                ])
                ->all()),

            'visible_group_ids' => $this->whenLoaded(
                'visibilityRules',
                fn (): array => $package->visibilityRules->pluck('group_id')->all(),
            ),

            'media' => MediaResource::collection($this->whenLoaded('media')),

            // فهرست‌ها فقط همین را لازم دارند، نه گالری کامل.
            'primary_image' => $this->whenLoaded(
                'primaryImage',
                fn (): ?array => $package->primaryImage === null
                    ? null
                    : (new MediaResource($package->primaryImage))->resolve(),
            ),

            'created_at' => $package->created_at?->toIso8601String(),
            'updated_at' => $package->updated_at?->toIso8601String(),
        ];
    }
}
