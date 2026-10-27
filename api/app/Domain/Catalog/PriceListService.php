<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Media\ImageStore;
use App\Domain\Pricing\ChequePlan;
use App\Domain\Pricing\ResolvedPrice;
use App\Domain\Pricing\ResolvePrice;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Package;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * داده‌ی «لیست کالا» — هم برای صفحهٔ فروشگاه (`PriceListController`) و هم برای
 * خروجی PDF (`PriceListPdf`)، تا یک حساب قیمت و موجودی بیشتر نباشد.
 *
 * دو مرحله‌ای است تا فهرست بلند سنگین نشود: اول فهرست سبک (شناسه، نام، ستون‌های
 * طرح چک) برای فیلتر و ترتیب، بعد فقط ردیف‌های همان صفحه قیمت‌گذاری می‌شوند.
 */
final class PriceListService
{
    /** بیشترین ستون ماه؛ بیشتر از این در یک جدول جا نمی‌شود. */
    public const MAX_MONTHS = 12;

    /** ستون‌هایی که طرح چک و رفتار ناموجودی از آن‌ها خوانده می‌شود. */
    private const LIGHT_COLUMNS = [
        'id', 'name', 'status', 'out_of_stock_behavior', 'base_price_rial',
        'base_cheque_price_rial', 'base_cheque_max_days', 'cheque_mode', 'cheque_points', 'cheque_step',
    ];

    public function __construct(
        private readonly ShopCards $cards,
        private readonly ResolvePrice $resolver,
    ) {}

    /**
     * تعداد ستون‌های ماه برای این فهرست.
     *
     * @param  list<array{type: string, id: int, name: string, cheque_days: int|null}>  $light
     */
    public function maxMonths(array $light): int
    {
        $months = 0;

        foreach ($light as $row) {
            if ($row['cheque_days'] !== null) {
                $months = max($months, intdiv($row['cheque_days'], 30));
            }
        }

        return min($months, self::MAX_MONTHS);
    }

    /**
     * فهرست سبک: دیدنی، فیلترشده و مرتب. فقط همین‌جا موجودیِ همه خوانده می‌شود تا
     * کالای «مخفی در ناموجودی» به فهرست نیاید.
     *
     * `category_id`، `brand`، `in_stock` و قیمت نقدی برای فیلترها و فست‌های صفحه‌اند
     * (پکیج دسته و برند ندارد).
     *
     * @return list<array{type: string, id: int, name: string, cheque_days: int|null, category_id: int|null, brand: string|null, brand_id: int|null, brand_sort: int|null, in_stock: bool, cash_rial: int, compare_at_rial: int|null}>
     */
    public function lightList(?int $groupId, string $term, bool $onlyCheque): array
    {
        $products = Product::query()
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->search($term)
            ->with('brand:id,name,sort')
            ->get([...self::LIGHT_COLUMNS, 'category_id', 'brand_id']);

        $packages = Package::query()
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->search($term)
            ->with('items')
            ->get(self::LIGHT_COLUMNS);

        /** @var EloquentCollection<int, Product|Package> $all */
        $all = new EloquentCollection([...$products->all(), ...$packages->all()]);
        $stock = $this->cards->availabilityFor($all);
        $prices = $this->pricesFor($products, $packages, $groupId);

        $rows = [];

        foreach ($all as $item) {
            $key = $item->getMorphClass().':'.$item->getKey();

            if (($stock[$key] ?? 0) <= 0 && $item->out_of_stock_behavior === OutOfStockBehavior::Hide) {
                continue;
            }

            $plan = $this->resolver->chequePlan($item);

            if ($onlyCheque && $plan === null) {
                continue;
            }

            $rows[] = [
                'type' => $item->getMorphClass(),
                'id' => (int) $item->getKey(),
                'name' => (string) $item->name,
                'cheque_days' => $plan?->maxDays(),
                'category_id' => $item instanceof Product ? $item->category_id : null,
                'brand' => $item instanceof Product ? $item->brand?->name : null,
                'brand_id' => $item instanceof Product ? $item->brand_id : null,
                'brand_sort' => $item instanceof Product ? $item->brand?->sort : null,
                'in_stock' => ($stock[$key] ?? 0) > 0,
                'cash_rial' => $prices[$key]->unitPriceRial,
                'compare_at_rial' => $prices[$key]->compareAtRial(),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * @param  list<array{type: string, id: int, name: string, cheque_days: int|null}>  $slice
     * @param  bool  $withPaths  مسیر تصویر روی دیسک هم بیاید (PDF)
     * @return list<array<string, mixed>>
     */
    public function present(array $slice, ?int $groupId, bool $canView, bool $withPaths = false): array
    {
        if ($slice === []) {
            return [];
        }

        $productIds = array_column(array_filter($slice, static fn (array $r): bool => $r['type'] === 'product'), 'id');
        $packageIds = array_column(array_filter($slice, static fn (array $r): bool => $r['type'] === 'package'), 'id');

        $products = Product::query()->whereIn('id', $productIds)->with(['unit', 'priceRows', 'festival', 'primaryImage'])->get()->keyBy('id');
        $packages = Package::query()->whereIn('id', $packageIds)->with(['priceRows', 'festival', 'items.product', 'primaryImage'])->get()->keyBy('id');

        /** @var EloquentCollection<int, Product|Package> $loaded */
        $loaded = new EloquentCollection([...$products->all(), ...$packages->all()]);

        $prices = $this->pricesFor($products, $packages, $groupId);
        $stock = $this->cards->availabilityFor($loaded);

        $out = [];

        foreach ($slice as $row) {
            $item = $row['type'] === 'package' ? $packages->get($row['id']) : $products->get($row['id']);

            if ($item === null) {
                continue;
            }

            $price = $prices[$row['type'].':'.$row['id']];

            $out[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                'name' => $item->name,
                'slug' => $item->slug,
                'sku' => $item instanceof Product ? $item->sku : null,
                // «توضیحات» زیر نام در لیست کالا؛ پکیج ندارد.
                'note' => $item instanceof Product ? ($item->price_list_note ?: null) : null,
                // بندانگشتی تصویر اصلی؛ null یعنی تصویری نیست.
                'image' => $item->primaryImage?->thumbUrl(),
                // مسیر بندانگشتی روی دیسک `media`، فقط برای PDF
                ...($withPaths ? ['image_path' => $item->primaryImage === null ? null : ImageStore::thumbPathFor($item->primaryImage->path)] : []),
                'unit_name' => $item instanceof Product ? $item->unit?->name : null,
                'stock' => $stock[$row['type'].':'.$row['id']] ?? 0,
                'cash_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'cheque_available' => $row['cheque_days'] !== null,
                'cheque' => $canView ? $this->ladder($item, $groupId) : null,
                // اجزای پکیج (نام و تعداد)، برای نوشتن زیر نام در جدول؛ کالای تکی null.
                'contents' => $item instanceof Package ? $this->contents($item) : null,
            ];
        }

        return $out;
    }

    /**
     * قیمت نقدی یک‌عددی، با کلید «نوع:شناسه» — کالا و پکیج شناسهٔ مشترک دارند.
     *
     * @param  EloquentCollection<int, Product>  $products
     * @param  EloquentCollection<int, Package>  $packages
     * @return array<string, ResolvedPrice>
     */
    private function pricesFor(EloquentCollection $products, EloquentCollection $packages, ?int $groupId): array
    {
        $out = [];

        foreach ($this->resolver->forMany($products, $groupId, 1) as $id => $price) {
            $out['product:'.$id] = $price;
        }

        foreach ($this->resolver->forMany($packages, $groupId, 1) as $id => $price) {
            $out['package:'.$id] = $price;
        }

        return $out;
    }

    /**
     * @return list<array{name: string, qty: int}>
     */
    private function contents(Package $package): array
    {
        $lines = [];

        // هر جزء پکیج کالایی دارد (کلید خارجی restrictOnDelete).
        foreach ($package->items as $line) {
            $lines[] = ['name' => $line->product->name, 'qty' => $line->qty];
        }

        return $lines;
    }

    /**
     * قیمت چکی در ۱، ۲، ۳، … ماه (هر ۳۰ روز) و در سقف مدت کالا.
     *
     * قیمت هر روز: قیمت نقدِ پایه‌ی همین گروه ضرب در درصد طرح در آن روز
     * (`ChequePlan::percentAt`)، همان فرمولی که سبد و ثبت سفارش دارند.
     *
     * @return array{max_days: int, months: list<array{days: int, price_rial: int}>, max_price_rial: int}|null
     */
    private function ladder(Product|Package $item, ?int $groupId): ?array
    {
        $plan = $this->resolver->chequePlan($item);

        if ($plan === null) {
            return null;
        }

        $cash = $this->resolver->chequeBase($item, $groupId, 1)->unitPriceRial;
        $max = $plan->maxDays();

        $months = [];

        for ($days = 30; $days <= $max && count($months) < self::MAX_MONTHS; $days += 30) {
            $months[] = ['days' => $days, 'price_rial' => ChequePlan::unitPrice($cash, $plan->percentAt($days))];
        }

        return [
            'max_days' => $max,
            'months' => $months,
            'max_price_rial' => ChequePlan::unitPrice($cash, $plan->percentAt($max)),
        ];
    }

    /**
     * گروه‌گروه بر اساس برند: اول برندها (ترتیب برند، بعد نام برند، بعد نام کالا)،
     * بعد کالاهای بی‌برند و آخر پکیج‌ها؛ تا گروه یک برند در صفحه‌ها پشت هم بماند.
     *
     * @param  list<array<string, mixed>>  $light
     * @return list<array<string, mixed>>
     */
    public function groupByBrand(array $light): array
    {
        $rank = static fn (array $row): int => match (true) {
            $row['type'] === 'package' => 2,
            $row['brand_id'] === null => 1,
            default => 0,
        };

        usort($light, static fn (array $a, array $b): int => [$rank($a), $a['brand_sort'] ?? 0, (string) $a['brand'], $a['name']]
            <=> [$rank($b), $b['brand_sort'] ?? 0, (string) $b['brand'], $b['name']]);

        return $light;
    }

    /**
     * گروه‌گروه بر اساس دسته (ترتیب دسته، بعد نامش)، و درون هر دسته برند به برند؛
     * کالای بی‌دسته بعد از دسته‌ها و پکیج‌ها آخر. هر ردیف `category` (شناسه و نام)
     * می‌گیرد تا صفحه سرِ هر دسته عنوانش را بنویسد.
     *
     * @param  list<array<string, mixed>>  $light
     * @return list<array<string, mixed>>
     */
    public function groupByCategory(array $light): array
    {
        $ids = array_values(array_unique(array_filter(array_column($light, 'category_id'), 'is_int')));
        $categories = Category::query()->whereIn('id', $ids)->get(['id', 'name', 'sort'])->keyBy('id');

        $light = array_map(static function (array $row) use ($categories): array {
            $category = $categories->get($row['category_id'] ?? 0);

            return [...$row, 'category' => $category === null ? null : ['id' => $category->id, 'name' => $category->name, 'sort' => $category->sort]];
        }, $light);

        $rank = static fn (array $row): int => match (true) {
            $row['type'] === 'package' => 2,
            $row['category'] === null => 1,
            default => 0,
        };
        $key = static fn (array $row): array => [
            $rank($row),
            $row['category']['sort'] ?? 0,
            (string) ($row['category']['name'] ?? ''),
            $row['brand_id'] === null ? 1 : 0,
            $row['brand_sort'] ?? 0,
            (string) $row['brand'],
            $row['name'],
        ];

        usort($light, static fn (array $a, array $b): int => $key($a) <=> $key($b));

        return $light;
    }

    /**
     * برندهای نوار بالای «لیست کالا»: نام، نامک، لوگو و تعداد، به ترتیب برند.
     *
     * @param  list<array{name: string, count: int}>  $facet  فست برند (بی‌فیلتر برند)
     * @return list<array{name: string, slug: string|null, logo: array{url: string, thumb_url: string}|null, count: int}>
     */
    public function brandStrip(array $facet): array
    {
        $counts = array_column($facet, 'count', 'name');

        return Brand::query()
            ->whereIn('name', array_keys($counts))
            ->with('primaryImage')
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(static fn (Brand $brand): array => [
                'name' => $brand->name,
                'slug' => $brand->is_active ? $brand->slug : null,
                'logo' => $brand->logoPayload(),
                'count' => (int) ($counts[$brand->name] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * برند هر ردیف (نام، نامک، لوگو و تعداد کالایش در کل فهرست) برای گروه‌بندی؛
     * کالای بی‌برند و پکیج `brand` خالی دارند. با `$withPaths` مسیر لوگو روی دیسک
     * هم می‌آید (PDF).
     *
     * @param  list<array<string, mixed>>  $items  خروجی `present`
     * @param  list<array<string, mixed>>  $slice  ردیف‌های سبکِ همین صفحه
     * @param  list<array<string, mixed>>  $all  کل فهرست فیلترشده، برای شمردن
     * @return list<array<string, mixed>>
     */
    public function withBrands(array $items, array $slice, array $all, bool $withPaths = false): array
    {
        $counts = [];

        foreach ($all as $row) {
            if ($row['brand_id'] !== null) {
                $counts[$row['brand_id']] = ($counts[$row['brand_id']] ?? 0) + 1;
            }
        }

        $brandOf = [];

        foreach ($slice as $row) {
            $brandOf[$row['type'].':'.$row['id']] = $row['brand_id'];
        }

        $brands = Brand::query()
            ->whereIn('id', array_values(array_unique(array_filter($brandOf, 'is_int'))))
            ->with('primaryImage')
            ->get()
            ->keyBy('id');

        return array_map(static function (array $item) use ($brandOf, $brands, $counts, $withPaths): array {
            $brand = $brands->get($brandOf[$item['type'].':'.$item['id']] ?? 0);

            return [...$item, 'brand' => $brand === null ? null : [
                'name' => $brand->name,
                'slug' => $brand->is_active ? $brand->slug : null,
                'logo' => $brand->logoPayload(),
                'count' => $counts[$brand->id] ?? 0,
                ...($withPaths ? ['logo_path' => $brand->primaryImage?->path] : []),
            ]];
        }, $items);
    }
}
