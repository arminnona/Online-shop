<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Inventory\FreeStock;
use App\Domain\Pricing\ResolvePrice;
use App\Models\Media;
use App\Models\Package;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * «کارت کالا» — همان چیزی که هر فهرست فروشگاه نشان می‌دهد.
 *
 * صفحه اصلی، فهرست دسته، جستجو و بخش جشنواره همه یک کارت دارند. ساختن
 * آن در هر کنترلر یعنی چهار جا که باید هم‌زمان عوض شوند، و چهار جا که
 * می‌توانند فراموش کنند قیمت گروه مشتری را اعمال کنند.
 *
 * سه کاری که اینجا یکجا انجام می‌شود:
 *
 *   ۱. **قیمت برای گروه بیننده.** مهمان `null` است و قیمت‌گذار خودش
 *      گروه پیش‌فرض را می‌فهمد.
 *
 *   ۲. **موجودی.** محصول از دسته‌های آزاد، و پکیج از ظرفیتش که از
 *      اجزا حساب می‌شود (تصمیم ۵۰). هر دو در یک پرسش برای کل فهرست،
 *      نه یکی برای هر ردیف.
 *
 *   ۳. **رفتار در ناموجودی.** کالایی که تنظیمش «مخفی شود» است و موجودی
 *      ندارد، از فهرست بیرون می‌رود؛ کالایی که «با برچسب ناموجود» است
 *      می‌ماند و برچسبش را می‌گیرد (SPEC بخش ۴).
 *
 * دیدنی‌بودن برای گروه **اینجا** فیلتر نمی‌شود چون پرسش‌های بالادست
 * خودشان آن را با `isVisibleToGroup` انجام می‌دهند؛ اینجا فقط نمایش
 * است.
 *
 * @see docs/SPEC.md بخش ۴ و ۱۸
 */
final class ShopCards
{
    public function __construct(
        private readonly ResolvePrice $resolver,
        private readonly FreeStock $freeStock,
        private readonly PackageCapacity $capacity,
    ) {}

    /**
     * @template TModel of Product|Package
     *
     * @param  EloquentCollection<int, TModel>  $items
     * @return list<array<string, mixed>>
     */
    public function forMany(EloquentCollection $items, ?int $groupId): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $available = $this->availability($items);
        $prices = $this->resolver->forMany($items, $groupId, 1);

        $cards = [];

        foreach ($items as $item) {
            /** @var int $id */
            $id = $item->getKey();
            $stock = $available[$this->key($item)] ?? 0;

            if ($stock <= 0 && $item->out_of_stock_behavior === OutOfStockBehavior::Hide) {
                continue;
            }

            $price = $prices[$id];

            $cards[] = [
                'id' => $id,
                'type' => $item->getMorphClass(),
                'name' => $item->name,
                'slug' => $item->slug,

                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'price_source' => $price->source->value,

                // عدد دقیق موجودی در فهرست نمی‌آید: رقیب لازم نیست
                // بداند انبار چقدر است. فقط «هست یا نیست».
                'is_available' => $stock > 0,

                'image' => $this->image($item),
                'unit_name' => $item instanceof Product ? $item->unit?->name : null,
            ];
        }

        return $cards;
    }

    /**
     * موجودی قابل فروش هر ردیف، در کمترین تعداد پرسش.
     *
     * کلید «نوع:شناسه» است و نه شناسه خالی: شناسه محصول و شناسه پکیج دو
     * شمارنده مستقل‌اند و محصول ۵ و پکیج ۵ هر دو وجود دارند. فهرستی که
     * هر دو را با هم نشان می‌دهد (صفحه اصلی، جستجو) با کلید عددی،
     * موجودی یکی را به دیگری نسبت می‌داد.
     *
     * @param  EloquentCollection<int, Product|Package>  $items
     * @return array<string, int>
     */
    private function availability(EloquentCollection $items): array
    {
        $products = $items->filter(fn (Model $item): bool => $item instanceof Product);
        $packages = $items->filter(fn (Model $item): bool => $item instanceof Package);

        $available = [];

        if ($products->isNotEmpty()) {
            foreach ($this->freeStock->forSingleSale($products->modelKeys()) as $id => $free) {
                $available['product:'.$id] = $free;
            }
        }

        if ($packages->isNotEmpty()) {
            /** @var EloquentCollection<int, Package> $onlyPackages */
            $onlyPackages = $packages;

            foreach ($this->capacity->forMany($onlyPackages) as $id => $free) {
                $available['package:'.$id] = $free;
            }
        }

        return $available;
    }

    private function key(Product|Package $item): string
    {
        return $item->getMorphClass().':'.$item->getKey();
    }

    /**
     * تصویر اصلی، اگر بار شده باشد.
     *
     * رابطه `primaryImage` را فراخوان بار می‌کند و اینجا خوانده می‌شود؛
     * خواندن تنبل در حلقه، همان N+1 است که در سبد خرید یک بار گرفتیم.
     *
     * @return array<string, mixed>|null
     */
    private function image(Product|Package $item): ?array
    {
        if (! $item->relationLoaded('primaryImage')) {
            return null;
        }

        /** @var Media|null $image */
        $image = $item->getRelation('primaryImage');

        if ($image === null) {
            return null;
        }

        return [
            'url' => $image->url(),
            'thumb_url' => $image->thumbUrl(),
            'alt' => $image->alt ?? $item->name,
            'width' => $image->width,
            'height' => $image->height,
        ];
    }
}
