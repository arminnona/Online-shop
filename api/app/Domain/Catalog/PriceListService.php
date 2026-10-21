<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Pricing\ChequePlan;
use App\Domain\Pricing\ResolvePrice;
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
     * `category_id`، `brand` و `in_stock` برای فیلترها و فست‌های صفحه‌اند (پکیج
     * دسته و برند ندارد).
     *
     * @return list<array{type: string, id: int, name: string, cheque_days: int|null, category_id: int|null, brand: string|null, in_stock: bool}>
     */
    public function lightList(?int $groupId, string $term, bool $onlyCheque): array
    {
        $products = Product::query()
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->search($term)
            ->get([...self::LIGHT_COLUMNS, 'category_id', 'brand']);

        $packages = Package::query()
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->search($term)
            ->with('items')
            ->get(self::LIGHT_COLUMNS);

        /** @var EloquentCollection<int, Product|Package> $all */
        $all = new EloquentCollection([...$products->all(), ...$packages->all()]);
        $stock = $this->cards->availabilityFor($all);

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
                'brand' => $item instanceof Product ? $item->brand : null,
                'in_stock' => ($stock[$key] ?? 0) > 0,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * @param  list<array{type: string, id: int, name: string, cheque_days: int|null}>  $slice
     * @return list<array<string, mixed>>
     */
    public function present(array $slice, ?int $groupId, bool $canView): array
    {
        if ($slice === []) {
            return [];
        }

        $productIds = array_column(array_filter($slice, static fn (array $r): bool => $r['type'] === 'product'), 'id');
        $packageIds = array_column(array_filter($slice, static fn (array $r): bool => $r['type'] === 'package'), 'id');

        $products = Product::query()->whereIn('id', $productIds)->with(['unit', 'priceRows', 'festival'])->get()->keyBy('id');
        $packages = Package::query()->whereIn('id', $packageIds)->with(['priceRows', 'festival', 'items.product'])->get()->keyBy('id');

        /** @var EloquentCollection<int, Product|Package> $loaded */
        $loaded = new EloquentCollection([...$products->all(), ...$packages->all()]);

        $prices = $this->resolver->forMany($loaded, $groupId, 1);
        $stock = $this->cards->availabilityFor($loaded);

        $out = [];

        foreach ($slice as $row) {
            $item = $row['type'] === 'package' ? $packages->get($row['id']) : $products->get($row['id']);

            if ($item === null) {
                continue;
            }

            $price = $prices[$item->getKey()];

            $out[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                'name' => $item->name,
                'slug' => $item->slug,
                'sku' => $item instanceof Product ? $item->sku : null,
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
}
