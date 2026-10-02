<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Catalog\PackageCapacity;
use App\Domain\Catalog\ShopCards;
use App\Domain\Inventory\FreeStock;
use App\Domain\Pricing\CheckPurchaseLimits;
use App\Domain\Pricing\ResolvePrice;
use App\Http\Controllers\Controller;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\Media;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ApiResponse;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * کاتالوگ عمومی فروشگاه: صفحه اصلی، دسته، محصول، پکیج و جستجو.
 *
 * **سه قاعده که در هر مسیر این فایل اعمال می‌شوند:**
 *
 *   ۱. **وضعیت.** فقط کالای «فعال» دیده می‌شود. «مخفی» یعنی در فروشگاه
 *      نیست — حتی با لینک مستقیم، وگرنه «مخفی» فقط «پیدا نشدنی» بود و
 *      ادمینی که کالا را مخفی کرد، لینکش را هنوز در دست مشتری می‌دید.
 *
 *   ۲. **گروه مجاز.** کالایی که گروه بیننده را در فهرست مجازش ندارد،
 *      وجود ندارد: ۴۰۴ می‌گیرد و نه ۴۰۳. پاسخ «اجازه نداری» خودش
 *      افشای اطلاعات است؛ مشتری گروه معمولی نباید بفهمد کالای ویژه
 *      گروه دیگری وجود دارد.
 *
 *   ۳. **قیمت گروه بیننده.** مهمان `null` می‌دهد و قیمت‌گذار گروه
 *      پیش‌فرض را خودش اعمال می‌کند (تصمیم ۳۱).
 *
 * شمارش موجودی در فهرست‌ها فقط «هست یا نیست» است و عدد دقیق نمی‌آید؛
 * در صفحه محصول عدد می‌آید چون مشتری باید بداند چند تا می‌تواند بخرد.
 *
 * @see docs/SPEC.md بخش ۴ و ۵ و ۱۸
 */
class CatalogController extends Controller
{
    /** تعداد کالای هر بخش صفحه اصلی. */
    private const HOME_SECTION_SIZE = 12;

    /**
     * بیشترین تعداد کالایی که برای مرتب‌سازی قیمتی یکجا قیمت‌گذاری می‌شود.
     *
     * مرتب‌سازی بر اساس قیمت، قیمتِ **همه** کالاهای فیلترشده را لازم
     * دارد و نه فقط یک صفحه (توضیحش در `pageSortedByPrice`). این سقف
     * جلوی قیمت‌گذاری چندهزار ردیف در یک درخواست را می‌گیرد؛ دسته‌ای
     * بزرگ‌تر از این، گزینه قیمت را اصلاً پیشنهاد نمی‌دهد و پاسخ هم
     * همین را می‌گوید، پس فرانت دکمه‌ای نشان نمی‌دهد که کار نکند.
     */
    private const PRICE_SORT_CEILING = 1000;

    /** @var list<string> */
    private const SORTS = ['newest', 'name', 'price_asc', 'price_desc'];

    /** @var list<string> */
    private const SORTS_WITHOUT_PRICE = ['newest', 'name'];

    public function __construct(
        private readonly ShopCards $cards,
        private readonly ResolvePrice $resolver,
        private readonly FreeStock $freeStock,
        private readonly PackageCapacity $capacity,
        private readonly CheckPurchaseLimits $limits,
        private readonly Settings $settings,
    ) {}

    /**
     * برند: نام و شعار و رنگ، از تنظیم‌ها.
     *
     * جدا از صفحه اصلی است چون هدر و منو در **همه** صفحه‌ها به آن نیاز
     * دارند و نباید کل صفحه اصلی را برای یک نام بگیرند (SPEC بخش ۲۰).
     */
    public function brand(): JsonResponse
    {
        return ApiResponse::ok([
            'brand' => [
                'name' => $this->settings->get('brand.name') ?: 'فروشگاه',
                'tagline' => $this->settings->get('brand.tagline'),
                'phone' => $this->settings->get('brand.phone'),
                'address' => $this->settings->get('brand.address'),
                'primary_color' => $this->settings->get('brand.primary_color'),
            ],
        ]);
    }

    /**
     * صفحه اصلی: دسته‌ها، جدیدترین‌ها و پکیج‌ها.
     *
     * جشنواره مسیر خودش را دارد (`shop/festival`) چون شرط نمایشش
     * پیچیده‌تر است و فرانت باید بتواند بخش را کامل نسازد.
     */
    public function home(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);

        return ApiResponse::ok([
            'categories' => $this->rootCategories(),

            // جدیدترین‌ها: ترتیب شناسه، نه `created_at`. دو کالای یک
            // دقیقه، ترتیب پایداری لازم دارند تا صفحه با هر بار باز
            // شدن جابجا نشود.
            'newest' => $this->cards->forMany(
                $this->shopProducts($groupId)->orderByDesc('id')->limit(self::HOME_SECTION_SIZE)->get(),
                $groupId,
            ),

            'packages' => $this->cards->forMany(
                $this->shopPackages($groupId)->orderByDesc('id')->limit(self::HOME_SECTION_SIZE)->get(),
                $groupId,
            ),
        ]);
    }

    /** درخت دسته‌های فعال، برای منو. */
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->active()
            ->with('primaryImage')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok([
            'categories' => $categories
                ->map(fn (Category $category): array => $this->categoryPayload($category))
                ->all(),
        ]);
    }

    /**
     * فهرست یک دسته، با فیلتر مشخصات.
     *
     * فهرست، محصولات **زیرمجموعه‌ها** را هم می‌آورد: مشتری که روی
     * «مصرفی» می‌زند انتظار دارد «سرنگ» را هم ببیند و نه دسته‌ای خالی.
     */
    public function category(Request $request, string $slug): JsonResponse
    {
        $groupId = $this->groupId($request);

        $category = Category::query()
            ->active()
            ->where('slug', $slug)
            ->with('primaryImage')
            ->firstOr(fn () => throw new NotFoundHttpException('این دسته پیدا نشد.'));

        $query = $this->shopProducts($groupId)
            ->whereIn('category_id', $category->descendantIds());

        $this->applyAttributeFilters($query, $request);

        $perPage = min(48, max(6, $request->integer('per_page', 24)));
        $page = max(1, $request->integer('page', 1));

        /*
         | مرتب‌سازی بر اساس قیمت فقط تا یک سقف پیشنهاد می‌شود، و خودِ
         | سقف در پاسخ می‌آید تا فرانت گزینه‌ای را نشان ندهد که کار
         | نمی‌کند.
         */
        $matches = (clone $query)->count();
        $byPrice = $matches <= self::PRICE_SORT_CEILING;

        $sort = $this->sortKey($request, $byPrice);

        $payload = [
            'category' => $this->categoryPayload($category),
            'filters' => $this->filterOptions($category),
            'sorts' => $byPrice ? self::SORTS : self::SORTS_WITHOUT_PRICE,
            'sort' => $sort,
        ];

        if ($sort === 'price_asc' || $sort === 'price_desc') {
            return $this->pageSortedByPrice($query, $groupId, $sort, $page, $perPage, $payload);
        }

        match ($sort) {
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->orderByDesc('id'),
        };

        $products = $query->paginate($perPage, ['*'], 'page', $page);

        /** @var EloquentCollection<int, Product> $collection */
        $collection = $products->getCollection();

        return ApiResponse::ok(
            [...$payload, 'items' => $this->cards->forMany($collection, $groupId)],
            [
                'page' => $products->currentPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'last_page' => $products->lastPage(),
            ],
        );
    }

    /**
     * مرتب‌سازی قیمتی: **کل** مجموعه فیلترشده قیمت‌گذاری و بعد صفحه‌بندی
     * می‌شود.
     *
     * قیمت ستون دیتابیس نیست. قیمت گروه مشتری، پله تعداد و جشنواره هر
     * کدام می‌توانند عددی بدهند که با `base_price_rial` فرق دارد، پس
     * `ORDER BY base_price_rial` فهرستی می‌ساخت که ترتیبش با عددهای روی
     * همان صفحه نمی‌خواند — بدترین نوع اشتباه، چون به چشم می‌آید.
     *
     * جنبی ولی مهم: این مسیر شمارش را هم **درست** می‌کند. در مسیر
     * معمولی، کالای ناموجودی که تنظیمش «مخفی شود» است پس از صفحه‌بندی
     * کنار گذاشته می‌شود و صفحه ۲۴تایی می‌تواند ۲۱ ردیف نشان بدهد؛
     * اینجا چون کارت‌ها پیش از برش ساخته می‌شوند، `total` همان تعداد
     * واقعیِ دیدنی است.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $payload
     */
    private function pageSortedByPrice(
        Builder $query,
        ?int $groupId,
        string $sort,
        int $page,
        int $perPage,
        array $payload,
    ): JsonResponse {
        /** @var EloquentCollection<int, Product> $all */
        $all = $query->orderByDesc('id')->get();

        $cards = $this->cards->forMany($all, $groupId);

        usort($cards, function (array $a, array $b) use ($sort): int {
            /** @var int $left */
            $left = $a['unit_price_rial'];
            /** @var int $right */
            $right = $b['unit_price_rial'];

            return $sort === 'price_asc' ? $left <=> $right : $right <=> $left;
        });

        $total = count($cards);
        $lastPage = max(1, (int) ceil($total / $perPage));

        return ApiResponse::ok(
            [...$payload, 'items' => array_slice($cards, ($page - 1) * $perPage, $perPage)],
            [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        );
    }

    /** مرتب‌سازی خواسته‌شده، یا «تازه‌ترین» اگر ناشناخته یا در دسترس نباشد. */
    private function sortKey(Request $request, bool $priceAllowed): string
    {
        $asked = $request->string('sort')->toString();
        $allowed = $priceAllowed ? self::SORTS : self::SORTS_WITHOUT_PRICE;

        return in_array($asked, $allowed, true) ? $asked : 'newest';
    }

    /** صفحه محصول. */
    public function product(Request $request, string $slug): JsonResponse
    {
        $groupId = $this->groupId($request);

        $product = $this->shopProducts($groupId)
            ->where('slug', $slug)
            ->with(['category', 'unit', 'media', 'productUnits.unit', 'festival'])
            ->firstOr(fn () => throw new NotFoundHttpException('این محصول پیدا نشد.'));

        $price = $this->resolver->for($product, $groupId, 1);
        $available = $this->freeStock->forSingleSale([$product->id])[$product->id] ?? 0;

        return ApiResponse::ok([
            'product' => [
                'id' => $product->id,
                'type' => 'product',
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'brand' => $product->brand,

                'category' => $product->category === null ? null : [
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                ],

                'unit_name' => $product->unit?->name,
                'sales_units' => $this->salesUnits($product),

                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'price_source' => $price->source->value,
                'is_tax_exempt' => $product->is_tax_exempt,

                'is_available' => $available > 0,
                // عدد دقیق فقط در صفحه محصول: مشتری باید بداند چند تا
                // می‌تواند بخرد و پیام «فقط ۳ عدد مانده» بی آن ساخته
                // نمی‌شود.
                'available_qty' => $available,

                'credit_per_unit_rial' => $this->creditPerUnit($product, $price->unitPriceRial, $request),
                'limits' => $this->limitPayload($product, $groupId, $request),

                'gallery' => $this->gallery($product->media),
                'attributes' => $this->attributePayload($product),
                'notes' => $product->notes,

                'festival_ends_at' => $product->festival?->ends_at?->toIso8601String(),
            ],
        ]);
    }

    /** صفحه پکیج: اجزا و ظرفیت. */
    public function package(Request $request, string $slug): JsonResponse
    {
        $groupId = $this->groupId($request);

        $package = $this->shopPackages($groupId)
            ->where('slug', $slug)
            ->with(['media', 'items.product.unit', 'festival'])
            ->firstOr(fn () => throw new NotFoundHttpException('این پکیج پیدا نشد.'));

        $price = $this->resolver->for($package, $groupId, 1);
        $capacity = $this->capacity->for($package);

        return ApiResponse::ok([
            'package' => [
                'id' => $package->id,
                'type' => 'package',
                'name' => $package->name,
                'slug' => $package->slug,
                'description' => $package->description,

                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'price_source' => $price->source->value,

                'is_available' => $capacity > 0,
                /*
                 | ظرفیت پکیج ستون دیتابیس نیست و از کمترین جزء درمی‌آید
                 | (تصمیم ۵۰). SPEC بخش ۱۸ همین را «فقط N عدد باقی
                 | مانده» می‌خواهد.
                 */
                'available_qty' => $capacity,

                'credit_per_unit_rial' => $this->creditPerUnit($package, $price->unitPriceRial, $request),
                'limits' => $this->limitPayload($package, $groupId, $request),

                'gallery' => $this->gallery($package->media),

                // اجزا با نام و تعداد؛ قیمت جزء نمی‌آید چون قیمت پکیج
                // مستقل از اجزاست و نشان دادنش گمراه‌کننده است.
                'items' => $package->items
                    ->map(function (PackageItem $row): array {
                        // جزء همیشه محصولی دارد (کلید خارجی اجباری است)،
                        // ولی واحدش می‌تواند خالی باشد.
                        $product = $row->product;

                        return [
                            'product_name' => $product->name,
                            'product_slug' => $product->slug,
                            'unit_name' => $product->unit?->name,
                            'qty' => $row->qty,
                        ];
                    })
                    ->all(),

                'festival_ends_at' => $package->festival?->ends_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * جستجو در محصول و پکیج.
     *
     * یکسان‌سازی «ی/ي» و «ک/ك» و ارقام در scope مدل انجام می‌شود، پس
     * همان قاعده روی داده ذخیره‌شده هم اعمال است (SPEC بخش ۱۸).
     */
    public function search(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);
        $term = $request->string('q')->toString();

        if (trim($term) === '') {
            return ApiResponse::ok(['items' => [], 'term' => $term]);
        }

        $products = $this->shopProducts($groupId)->search($term)->limit(40)->get();
        $packages = $this->shopPackages($groupId)->search($term)->limit(20)->get();

        return ApiResponse::ok([
            'term' => $term,
            'items' => [
                ...$this->cards->forMany($products, $groupId),
                ...$this->cards->forMany($packages, $groupId),
            ],
        ]);
    }

    /* ─── پرسش‌های پایه ───────────────────────────────────────────── */

    /**
     * محصولاتی که این گروه اجازه دیدنشان را دارد.
     *
     * فیلتر گروه در **SQL** انجام می‌شود و نه با `isVisibleToGroup` در
     * PHP: دومی برای فهرست صفحه‌بندی‌شده غلط است، چون صفحه‌بندی پیش از
     * فیلتر اتفاق می‌افتد و صفحه ۲۴تایی می‌توانست ۱۹ ردیف نشان بدهد.
     *
     * @return Builder<Product>
     */
    private function shopProducts(?int $groupId): Builder
    {
        return Product::query()
            ->visibleInShop()
            ->with(['primaryImage', 'unit', 'priceRows', 'festival'])
            ->where(fn (Builder $query) => $this->visibleTo($query, $groupId));
    }

    /**
     * @return Builder<Package>
     */
    private function shopPackages(?int $groupId): Builder
    {
        return Package::query()
            ->visibleInShop()
            ->with(['primaryImage', 'priceRows', 'festival', 'items.product'])
            ->where(fn (Builder $query) => $this->visibleTo($query, $groupId));
    }

    /**
     * «هیچ قاعده‌ای ندارد» یا «قاعده‌اش این گروه را دارد».
     *
     * نبودن قاعده یعنی همه گروه‌ها، نه هیچ گروه — وگرنه هر کالای تازه
     * تا تنظیم دستی قاعده، از فروشگاه ناپدید می‌شد.
     *
     * @param  Builder<Product>|Builder<Package>  $query
     */
    private function visibleTo(Builder $query, ?int $groupId): void
    {
        $query->whereDoesntHave('visibilityRules');

        if ($groupId !== null) {
            $query->orWhereHas(
                'visibilityRules',
                fn (Builder $rules) => $rules->where('group_id', $groupId),
            );
        }
    }

    /* ─── تکه‌های پاسخ ─────────────────────────────────────────────── */

    /**
     * @return list<array<string, mixed>>
     */
    private function rootCategories(): array
    {
        return Category::query()
            ->active()
            ->roots()
            ->with('primaryImage')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (Category $category): array => $this->categoryPayload($category))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryPayload(Category $category): array
    {
        /** @var Media|null $image */
        $image = $category->relationLoaded('primaryImage')
            ? $category->getRelation('primaryImage')
            : null;

        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image' => $image === null ? null : [
                'url' => $image->url(),
                'thumb_url' => $image->thumbUrl(),
                'alt' => $image->alt ?? $category->name,
            ],
        ];
    }

    /**
     * گزینه‌های فیلتر یک دسته: مشخصه‌های «قابل فیلتر».
     *
     * فهرست مقدارها از خود تعریف مشخصه می‌آید و نه از محصولات موجود.
     * شمردن مقدارهای واقعی یک پرسش سنگین روی jsonb می‌خواست، و فایده‌اش
     * فقط حذف گزینه‌های بی‌نتیجه بود.
     *
     * @return list<array<string, mixed>>
     */
    private function filterOptions(Category $category): array
    {
        return $category->inheritedAttributeDefinitions()
            ->filter(fn (AttributeDefinition $one): bool => $one->is_filterable)
            ->map(fn (AttributeDefinition $one): array => [
                'key' => $one->key,
                'name' => $one->name,
                'type' => $one->type->value,
                'options' => $one->options,
                'unit_label' => $one->unit_label,
            ])
            ->values()
            ->all();
    }

    /**
     * فیلتر مشخصات: `?attr[voltage]=۲۲۰`.
     *
     * مقدارها در ستون jsonb می‌نشینند و با `->>` مقایسه می‌شوند. فقط
     * کلیدهایی اعمال می‌شوند که دسته واقعاً «قابل فیلتر» تعریف کرده —
     * وگرنه هر پارامتر دلخواهی به پرسش راه پیدا می‌کرد.
     *
     * @param  Builder<Product>  $query
     */
    private function applyAttributeFilters(Builder $query, Request $request): void
    {
        $wanted = $request->input('attr');

        if (! is_array($wanted) || $wanted === []) {
            return;
        }

        // فقط کلیدهایی که دسته‌ای آن‌ها را «قابل فیلتر» تعریف کرده؛
        // وگرنه هر پارامتر دلخواهی به پرسش راه پیدا می‌کرد.
        $filterable = AttributeDefinition::query()
            ->where('is_filterable', true)
            ->pluck('key')
            ->all();

        foreach ($wanted as $key => $value) {
            if (! is_string($key) || ! in_array($key, $filterable, true)) {
                continue;
            }

            $values = array_values(array_filter(
                array_map(
                    static fn (mixed $one): string => trim((string) $one),
                    is_array($value) ? $value : [$value],
                ),
                static fn (string $one): bool => $one !== '',
            ));

            if ($values === []) {
                continue;
            }

            /*
             | چند مقدار برای یک مشخصه با «یا» ترکیب می‌شوند و
             | مشخصه‌های مختلف با «و»: «۲۲۰ ولت یا ۱۱۰ ولت، **و** برند
             | فلان». این همان کاری است که مشتری از فیلتر انتظار دارد.
             |
             | مقایسه با `@>` انجام می‌شود و نه با `->>`: ستون `attributes`
             | ایندکس GIN از نوع `jsonb_path_ops` دارد و آن ایندکس فقط
             | عملگر دربرگیری را می‌شناسد. `->>` درست جواب می‌داد ولی کل
             | جدول را می‌خواند.
             |
             | دو شکل بررسی می‌شود چون مشخصه چندانتخابی مقدارش آرایه است:
             | `{"voltage":"۲۲۰"}` و `{"tags":["استریل"]}`.
             */
            $query->where(function (Builder $group) use ($key, $values): void {
                foreach ($values as $one) {
                    $group
                        ->orWhereRaw('attributes @> ?::jsonb', [
                            json_encode([$key => $one], JSON_UNESCAPED_UNICODE),
                        ])
                        ->orWhereRaw('attributes @> ?::jsonb', [
                            json_encode([$key => [$one]], JSON_UNESCAPED_UNICODE),
                        ]);
                }
            });
        }
    }

    /**
     * @param  EloquentCollection<int, Media>  $media
     * @return list<array<string, mixed>>
     */
    private function gallery(EloquentCollection $media): array
    {
        return $media
            ->sortByDesc('is_primary')
            ->map(fn (Media $image): array => [
                'url' => $image->url(),
                'thumb_url' => $image->thumbUrl(),
                'alt' => $image->alt,
                'width' => $image->width,
                'height' => $image->height,
                'is_primary' => $image->is_primary,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function salesUnits(Product $product): array
    {
        $units = [[
            'unit_id' => $product->unit_id,
            'name' => $product->unit?->name,
            'factor' => 1,
        ]];

        foreach ($product->productUnits as $row) {
            /** @var ProductUnit $row */
            $units[] = [
                'unit_id' => $row->unit_id,
                'name' => $row->unit?->name,
                'factor' => $row->factor,
            ];
        }

        return $units;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributePayload(Product $product): array
    {
        $values = $product->attributeValues();

        if ($values === [] || $product->category === null) {
            return [];
        }

        $shown = [];

        foreach ($product->category->inheritedAttributeDefinitions() as $definition) {
            if (! array_key_exists($definition->key, $values)) {
                continue;
            }

            $shown[] = [
                'name' => $definition->name,
                'value' => $values[$definition->key],
                'unit_label' => $definition->unit_label,
            ];
        }

        return ['rows' => $shown];
    }

    /**
     * اعتباری که خرید یک واحد به **این** مشتری می‌دهد.
     *
     * نرخ اعتبار ستون خود مشتری است و نه یک تنظیم سراسری، پس مهمان
     * عددی نمی‌گیرد: وعده دادن اعتبار به کسی که نرخش معلوم نیست، وعده
     * الکی است. مشتری با نرخ صفر هم همین‌طور.
     *
     * عدد **تقریبی** است. تخصیص واقعی لحظه ثبت سفارش انجام می‌شود و
     * ممکن است کمتر دربیاید: اعتبار از سود شرکای اصلی بریده می‌شود و
     * نمی‌تواند از آن بیشتر شود (ACCOUNTING بخش ۶).
     *
     * بریدن با **کف** انجام می‌شود و نه گرد کردن — همان قاعده‌ای که
     * `LineAccounting` دارد (تصمیم ۸۲)، وگرنه صفحه محصول یک ریال بیشتر
     * از آنچه واقعاً داده می‌شود وعده می‌داد.
     */
    private function creditPerUnit(Product|Package $item, int $unitPriceRial, Request $request): ?int
    {
        $cap = $item->credit_cap_per_unit_rial;

        if ($cap === null || $cap <= 0) {
            // خالی یعنی این کالا اعتبار نمی‌دهد (SPEC بخش ۴).
            return null;
        }

        // `??` خودش خواندنِ null را می‌پوشاند، پس `?->` روی آخرین حلقه
        // اضافه است و PHPStan حق دارد. مشتری را جدا می‌گیریم.
        $customer = $request->user()?->customer;
        $rate = $customer === null ? 0 : $customer->credit_rate_bp;

        if ($rate <= 0) {
            return null;
        }

        return min(Money::percentFloor($unitPriceRial, $rate), $cap);
    }

    /**
     * سقف‌های خرید این کالا برای این مشتری.
     *
     * @return array<string, mixed>
     */
    private function limitPayload(Product|Package $item, ?int $groupId, Request $request): array
    {
        $customerId = $request->user()?->customer?->id;

        return [
            'remaining_this_month' => $groupId === null
                ? null
                : $this->limits->remainingFor($item, $groupId, $customerId),
        ];
    }

    /**
     * گروه مشتری وارد‌شده، یا null برای مهمان.
     *
     * مهمان در گروه پیش‌فرض است و قیمت‌گذار خودش این را می‌داند.
     */
    private function groupId(Request $request): ?int
    {
        return $request->user()?->customer?->group_id;
    }
}
