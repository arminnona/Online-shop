<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Catalog\PackageCapacity;
use App\Domain\Catalog\ShopCards;
use App\Domain\Inventory\FreeStock;
use App\Domain\Pricing\ResolvePrice;
use App\Http\Controllers\Controller;
use App\Models\Festival;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * بخش «محصولات جشنواره» صفحه اصلی.
 *
 * SPEC: این بخش **فقط وقتی** نمایش داده می‌شود که حداقل یک کالای فعال،
 * قابل مشاهده و **موجود** در جشنواره باشد. پس شرط موجودی هم اینجا
 * اعمال می‌شود، نه فقط در صفحه محصول — وگرنه صفحه اصلی بخشی را نشان
 * می‌داد که همه کالاهایش ناموجود بودند.
 *
 * «نزدیک‌ترین پایان» هم برمی‌گردد تا فرانت شمارش معکوس را نشان دهد.
 *
 * @see docs/SPEC.md بخش ۷ و ۱۸
 */
class FestivalController extends Controller
{
    public function __construct(
        private readonly ResolvePrice $resolver,
        private readonly FreeStock $freeStock,
        private readonly PackageCapacity $capacity,
        private readonly ShopCards $cards,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $groupId = $this->groupIdFor($request);

        $items = [
            ...$this->festivalProducts($groupId),
            ...$this->festivalPackages($groupId),
        ];

        // ارزان‌ترها اول: بخش جشنواره جای تخفیف است.
        usort($items, static fn (array $a, array $b): int => $b['discount_rial'] <=> $a['discount_rial']);

        return ApiResponse::ok([
            // فرانت با همین یک پرچم تصمیم می‌گیرد بخش را بسازد یا نه.
            'is_visible' => $items !== [],
            'items' => $items,
            'ends_at' => $this->soonestEnd($items),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function festivalProducts(?int $groupId): array
    {
        $products = Product::query()
            ->visibleInShop()
            ->whereHas('festival', fn ($query) => $query->running())
            ->with(['festival', 'priceRows', 'media', 'primaryImage', 'unit'])
            ->get();

        if ($products->isEmpty()) {
            return [];
        }

        $stock = $this->freeStock->forSingleSale($products->modelKeys());

        return $this->present(
            $products->filter(
                fn (Product $product): bool => $product->isVisibleToGroup($groupId)
                    && ($stock[$product->id] ?? 0) > 0,
            )->values(),
            $groupId,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function festivalPackages(?int $groupId): array
    {
        $packages = Package::query()
            ->visibleInShop()
            ->whereHas('festival', fn ($query) => $query->running())
            ->with(['festival', 'priceRows', 'media', 'primaryImage', 'items.product'])
            ->get();

        if ($packages->isEmpty()) {
            return [];
        }

        /*
         | موجودی پکیج، ظرفیت آن است و از اجزا حساب می‌شود؛ ذخیره نمی‌شود
         | و با پرسش ساده روی دسته‌های موجودی درنمی‌آید.
         |
         | @see docs/DECISIONS.md تصمیم ۵۰
         */
        $capacity = $this->capacity->forMany($packages);

        return $this->present(
            $packages->filter(
                fn (Package $package): bool => $package->isVisibleToGroup($groupId)
                    && ($capacity[$package->id] ?? 0) > 0,
            )->values(),
            $groupId,
        );
    }

    /**
     * @template TModel of Product|Package
     *
     * @param  Collection<int, TModel>  $items
     * @return list<array<string, mixed>>
     */
    private function present(Collection $items, ?int $groupId): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $prices = $this->resolver->forMany($items, $groupId, 1);

        // تصویر و نشان «چک» همان کارت فروشگاه است؛ یک منبع، تا دو شکل از یک چیز نباشد.
        $cards = [];

        foreach ($this->cards->forMany(new Collection($items->all()), $groupId) as $card) {
            $cards[$card['type'].':'.$card['id']] = $card;
        }

        $presented = [];

        foreach ($items as $item) {
            /** @var int $id */
            $id = $item->getKey();
            $price = $prices[$id];

            /** @var Festival|null $festival */
            $festival = $item->getRelation('festival');

            $presented[] = [
                'id' => $id,
                'type' => $item->getMorphClass(),
                'name' => $item->getAttribute('name'),
                'slug' => $item->getAttribute('slug'),
                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'discount_rial' => ($price->compareAtRial() ?? $price->unitPriceRial) - $price->unitPriceRial,
                'ends_at' => $festival?->ends_at?->toIso8601String(),
                'image' => $cards[$item->getMorphClass().':'.$id]['image'] ?? null,
                'cheque_available' => $cards[$item->getMorphClass().':'.$id]['cheque_available'] ?? false,
            ];
        }

        return $presented;
    }

    /**
     * نزدیک‌ترین تاریخ پایان بین کالاهای جشنواره.
     *
     * شمارش معکوس صفحه اصلی یکی است، پس زودترین پایان ملاک است. کالایی
     * که پایان ندارد شمارش معکوس نمی‌سازد.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function soonestEnd(array $items): ?string
    {
        $ends = array_filter(array_column($items, 'ends_at'));

        if ($ends === []) {
            return null;
        }

        sort($ends);

        return (string) $ends[0];
    }

    /**
     * گروه مشتری وارد‌شده، یا null برای مهمان.
     *
     * مهمان در گروه پیش‌فرض است و قیمت‌گذار خودش این را می‌داند؛ پس
     * null کافی است و لازم نیست اینجا گروه پیش‌فرض خوانده شود.
     */
    private function groupIdFor(Request $request): ?int
    {
        $user = $request->user();

        return $user?->customer?->group_id;
    }
}
