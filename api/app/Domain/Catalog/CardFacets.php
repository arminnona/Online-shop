<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Models\Category;
use Illuminate\Http\Request;

/**
 * فیلتر و «فست»‌های فهرست‌های فروشگاه (جستجو، خرید اعتباری).
 *
 * روی **کارت‌های قیمت‌خورده** کار می‌کند و نه روی پرسش دیتابیس: قیمت ستون
 * دیتابیس نیست (گروه، پله و جشنواره در آن دخیل‌اند)، پس فیلتر قیمت و
 * هیستوگرام قیمت فقط بعد از قیمت‌گذاری معنا دارد. فهرست‌ها کوچک‌اند (سقف
 * نامزدها از قبل در کنترلرها هست)، پس این کار در حافظه ارزان است.
 *
 * **فست‌ها «جدا از خودشان» شمرده می‌شوند** (disjunctive): تعداد هر دسته با
 * همهٔ فیلترهای دیگر حساب می‌شود ولی نه با فیلتر دسته، وگرنه با انتخاب یک دسته
 * بقیه صفر می‌شدند و مشتری نمی‌توانست عوضش کند. هیستوگرام قیمت هم بدون فیلتر
 * قیمت ساخته می‌شود تا نوار انتخاب روی کل پخش قیمت بنشیند.
 *
 * هر کارت دو کلید داخلی دارد که کنترلر پیش از این کلاس می‌گذارد و بعدش
 * برمی‌دارد (`strip`): `_cat` (شناسهٔ دسته، یا null برای پکیج) و `_brand`.
 */
final class CardFacets
{
    /** تعداد ستون‌های هیستوگرام قیمت. */
    public const BUCKETS = 28;

    /** سقف برندهای فهرست‌شده در فست. */
    private const MAX_BRANDS = 100;

    /** @var array<int, int|null>|null شناسهٔ دسته ← پدر */
    private ?array $parents = null;

    /**
     * @param  list<int>|null  $categoryIds  دسته و زیرمجموعه‌هایش؛ null یعنی بدون فیلتر دسته.
     * @param  list<string>  $brands
     */
    public function __construct(
        public readonly ?array $categoryIds = null,
        public readonly array $brands = [],
        public readonly bool $inStock = false,
        public readonly bool $discounted = false,
        public readonly bool $cheque = false,
        public readonly int $minPrice = 0,
        public readonly int $maxPrice = 0,
        public readonly int $minDays = 0,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $slug = $request->string('category')->toString();
        $categoryIds = null;

        if ($slug !== '') {
            $category = Category::query()->active()->where('slug', $slug)->first();
            $categoryIds = $category === null ? [] : $category->descendantIds();
        }

        $brands = array_values(array_filter(
            array_map('trim', explode(',', mb_substr($request->string('brands')->toString(), 0, 500))),
            static fn (string $brand): bool => $brand !== '',
        ));

        return new self(
            categoryIds: $categoryIds,
            brands: array_slice($brands, 0, 20),
            inStock: $request->boolean('in_stock'),
            discounted: $request->boolean('discounted'),
            cheque: $request->boolean('cheque'),
            minPrice: max(0, $request->integer('min_price', 0)),
            maxPrice: max(0, $request->integer('max_price', 0)),
            minDays: max(0, $request->integer('min_days', 0)),
        );
    }

    /**
     * کارت‌هایی که از همهٔ فیلترها می‌گذرند، جز آن‌هایی که در `$skip` آمده‌اند.
     *
     * @param  list<array<string, mixed>>  $cards
     * @param  list<string>  $skip  از: category, brand, in_stock, discounted, cheque, price, days
     * @return list<array<string, mixed>>
     */
    public function filter(array $cards, array $skip = []): array
    {
        $skip = array_flip($skip);

        return array_values(array_filter($cards, function (array $card) use ($skip): bool {
            $price = (int) $card['unit_price_rial'];

            return (isset($skip['category']) || $this->categoryIds === null || in_array($card['_cat'] ?? null, $this->categoryIds, true))
                && (isset($skip['brand']) || $this->brands === [] || in_array($card['_brand'] ?? null, $this->brands, true))
                && (isset($skip['in_stock']) || ! $this->inStock || $card['is_available'] === true)
                && (isset($skip['discounted']) || ! $this->discounted || self::isDiscounted($card))
                && (isset($skip['cheque']) || ! $this->cheque || ($card['cheque_available'] ?? false) === true)
                && (isset($skip['price']) || (($this->minPrice <= 0 || $price >= $this->minPrice) && ($this->maxPrice <= 0 || $price <= $this->maxPrice)))
                && (isset($skip['days']) || $this->minDays <= 0 || self::chequeDays($card) >= $this->minDays);
        }));
    }

    /**
     * فست‌ها: پخش قیمت، دسته‌های ریشه، برندها، تعداد کلیدها و مدت‌های چک.
     *
     * @param  list<array<string, mixed>>  $cards  همهٔ کارت‌ها، پیش از فیلتر.
     * @param  bool  $withPrice  false برای فهرستی که قیمت همه‌اش حساب نشده (لیست قیمت).
     * @return array<string, mixed>
     */
    public function facets(array $cards, bool $withPrice = true): array
    {
        return [
            'price' => $withPrice ? $this->priceFacet($this->filter($cards, ['price'])) : null,
            'categories' => $this->categoryFacet($this->filter($cards, ['category'])),
            'brands' => $this->brandFacet($this->filter($cards, ['brand'])),
            'counts' => [
                'in_stock' => count(array_filter($this->filter($cards, ['in_stock']), static fn (array $c): bool => $c['is_available'] === true)),
                'discounted' => count(array_filter($this->filter($cards, ['discounted']), self::isDiscounted(...))),
                'cheque' => count(array_filter($this->filter($cards, ['cheque']), static fn (array $c): bool => ($c['cheque_available'] ?? false) === true)),
            ],
            'days' => $this->daysFacet($this->filter($cards, ['days'])),
        ];
    }

    /**
     * کلیدهای داخلی را برمی‌دارد تا به پاسخ نرسند.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    public static function strip(array $cards): array
    {
        return array_map(static function (array $card): array {
            unset($card['_cat'], $card['_brand']);

            return $card;
        }, $cards);
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private static function isDiscounted(array $card): bool
    {
        $compare = $card['compare_at_rial'] ?? null;

        return $compare !== null && (int) $compare > (int) $card['unit_price_rial'];
    }

    /**
     * سقف مدت چکِ کارت به روز؛ ۰ اگر چکی نیست یا قیمت چکی برای بیننده نیامده.
     *
     * @param  array<string, mixed>  $card
     */
    private static function chequeDays(array $card): int
    {
        /** @var array<string, mixed>|null $cheque */
        $cheque = $card['cheque_price'] ?? null;

        return (int) ($cheque['max_cheque_days'] ?? 0);
    }

    /**
     * هیستوگرام قیمت با ستون‌های هم‌عرض، روی بازهٔ کمترین تا بیشترین.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return array{min: int, max: int, buckets: list<int>}|null
     */
    private function priceFacet(array $cards): ?array
    {
        if ($cards === []) {
            return null;
        }

        $prices = array_map(static fn (array $card): int => (int) $card['unit_price_rial'], $cards);
        $min = min($prices);
        $max = max($prices);

        $buckets = array_fill(0, self::BUCKETS, 0);
        $span = max(1, $max - $min);

        foreach ($prices as $price) {
            $index = (int) floor(($price - $min) / $span * self::BUCKETS);
            $buckets[min(self::BUCKETS - 1, $index)]++;
        }

        return ['min' => $min, 'max' => $max, 'buckets' => $buckets];
    }

    /**
     * تعداد کارت‌ها به تفکیک **دستهٔ ریشه**؛ پکیج (بی‌دسته) شمرده نمی‌شود.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{slug: string, name: string, count: int}>
     */
    private function categoryFacet(array $cards): array
    {
        $counts = [];

        foreach ($cards as $card) {
            $root = $this->rootOf($card['_cat'] ?? null);

            if ($root !== null) {
                $counts[$root] = ($counts[$root] ?? 0) + 1;
            }
        }

        if ($counts === []) {
            return [];
        }

        return Category::query()
            ->active()
            ->whereIn('id', array_keys($counts))
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'slug'])
            ->map(static fn (Category $category): array => [
                'slug' => $category->slug,
                'name' => $category->name,
                'count' => $counts[$category->id],
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{name: string, count: int}>
     */
    private function brandFacet(array $cards): array
    {
        $counts = [];

        foreach ($cards as $card) {
            $brand = $card['_brand'] ?? null;

            if (is_string($brand) && trim($brand) !== '') {
                $counts[$brand] = ($counts[$brand] ?? 0) + 1;
            }
        }

        arsort($counts);

        $out = [];

        foreach (array_slice($counts, 0, self::MAX_BRANDS, true) as $name => $count) {
            $out[] = ['name' => (string) $name, 'count' => $count];
        }

        return $out;
    }

    /**
     * مدت‌های چک: برای هر ماه (۱ تا سقف)، تعداد کالاهایی که دست‌کم آن مدت را دارند.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{days: int, count: int}>
     */
    private function daysFacet(array $cards): array
    {
        $days = array_values(array_filter(array_map(self::chequeDays(...), $cards), static fn (int $d): bool => $d > 0));

        if ($days === []) {
            return [];
        }

        $months = min(12, intdiv(max($days), 30));
        $out = [];

        for ($month = 1; $month <= $months; $month++) {
            $out[] = [
                'days' => $month * 30,
                'count' => count(array_filter($days, static fn (int $d): bool => $d >= $month * 30)),
            ];
        }

        return $out;
    }

    /** دستهٔ ریشهٔ یک دسته؛ null برای بی‌دسته. */
    private function rootOf(?int $categoryId): ?int
    {
        if ($categoryId === null) {
            return null;
        }

        $this->parents ??= Category::query()->pluck('parent_id', 'id')->map(
            static fn (mixed $parent): ?int => $parent === null ? null : (int) $parent,
        )->all();

        $current = $categoryId;

        // سقف عمق: دادهٔ خراب (دور در درخت) حلقهٔ بی‌پایان نسازد.
        for ($depth = 0; $depth < 20; $depth++) {
            $parent = $this->parents[$current] ?? null;

            if ($parent === null) {
                return $current;
            }

            $current = $parent;
        }

        return $current;
    }
}
