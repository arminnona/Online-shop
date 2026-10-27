<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Catalog\AttributeType;
use App\Domain\Catalog\CardFacets;
use App\Domain\Catalog\PackageCapacity;
use App\Domain\Catalog\PackageShares;
use App\Domain\Catalog\ShopCards;
use App\Domain\Inventory\FreeStock;
use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Pricing\CheckPurchaseLimits;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvePrice;
use App\Http\Controllers\Controller;
use App\Models\AttributeDefinition;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Media;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Review;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\Money;
use App\Support\PaymentInfo;
use App\Support\Settings;
use App\Support\ShopPages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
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

    /**
     * سقف عکس‌های گالری پکیج (عکس خودش + عکس اجزا).
     *
     * پکیجِ ده‌جزئی با پنج عکس برای هر جزء، صفحه‌ای می‌سازد که فقط
     * بارگذاری بندانگشتی‌هایش طول می‌کشد.
     */
    private const PACKAGE_GALLERY_CAP = 24;

    private const MAX_FILTER_KEYS = 10;

    private const MAX_FILTER_VALUES = 10;

    /** @var list<string> */
    private const SORTS = ['newest', 'name', 'price_asc', 'price_desc'];

    /** @var list<string> */
    private const SORTS_WITHOUT_PRICE = ['newest', 'name'];

    private bool $defaultGroupResolved = false;

    private ?int $defaultGroup = null;

    /** سقف نامزدهای جستجو که کارت می‌شوند؛ فیلتر و مرتب‌سازی روی همین‌هاست. */
    private const SEARCH_PRODUCTS = 150;

    private const SEARCH_PACKAGES = 60;

    /** سقف کارت‌های «بازدیدهای اخیر» در یک درخواست. */
    private const RECENT_CARDS_MAX = 12;

    /** سقف کالاهای صفحهٔ یک برند (فیلتر و مرتب‌سازی روی کارت‌ها). */
    private const BRAND_PRODUCTS = 300;

    public function __construct(
        private readonly ShopCards $cards,
        private readonly ResolvePrice $resolver,
        private readonly FreeStock $freeStock,
        private readonly PackageCapacity $capacity,
        private readonly CheckPurchaseLimits $limits,
        private readonly Settings $settings,
        private readonly PackageShares $shares,
        private readonly ChequeEligibility $eligibility,
    ) {}

    /**
     * برند: نام و شعار و رنگ و لوگو، از تنظیم‌ها.
     *
     * لوگوی سایت همان لوگوی برچسب پست است (`post.logo_path`)؛ یک لوگو در یک جا
     * آپلود می‌شود و هم روی برچسب و فاکتور و هم در سربرگ سایت می‌نشیند.
     *
     * جدا از صفحه اصلی است چون هدر و منو در **همه** صفحه‌ها به آن نیاز
     * دارند و نباید کل صفحه اصلی را برای یک نام بگیرند (SPEC بخش ۲۰).
     */
    public function brand(): JsonResponse
    {
        return ApiResponse::ok([
            'brand' => [
                'name' => $this->settings->get('brand.name') ?: 'فروشگاه',
                'logo_url' => ($logo = trim((string) $this->settings->get('post.logo_path'))) === ''
                    ? null
                    : Storage::disk('media')->url($logo),
                'tagline' => $this->settings->get('brand.tagline'),
                'phone' => $this->settings->get('brand.phone'),
                'website' => $this->settings->get('brand.website') ?: null,
                'address' => $this->settings->get('brand.address'),
                'primary_color' => $this->settings->get('brand.primary_color'),
                'shop_color' => $this->settings->get('theme.shop_color') ?: ($this->settings->get('brand.primary_color') ?: ''),
                'admin_color' => $this->settings->get('theme.admin_color') ?: '',
                // صفحه‌های اطلاعاتیِ دارای متن، برای لینک‌های پابرگ.
                'pages' => app(ShopPages::class)->available(),
            ],
        ]);
    }

    /** اطلاعات پرداخت (شماره کارت، گیرنده چک، توضیح هر روش) برای مشتری. */
    public function paymentInfo(Request $request): JsonResponse
    {
        // مشتری واردشده: گروه خودش؛ مهمان: گروه پیش‌فرض.
        $groupId = $this->groupId($request);
        $group = $groupId === null ? null : CustomerGroup::query()->find($groupId);

        return ApiResponse::ok([
            'methods' => PaymentInfo::all($this->settings, $group),
            'allowed_methods' => PaymentInfo::allowedMethods($group),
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
            // بنرهای فعال، به ترتیبی که ادمین چیده. خالی یعنی فرانت بنر
            // پیش‌فرض خودش را نشان می‌دهد.
            'banners' => Banner::query()->where('is_active', true)->ordered()->get()
                ->map(fn (Banner $banner): array => $banner->toShop())
                ->all(),

            'categories' => $this->rootCategories(),

            // جدیدترین‌ها: ترتیب شناسه، نه `created_at`. دو کالای یک
            // دقیقه، ترتیب پایداری لازم دارند تا صفحه با هر بار باز
            // شدن جابجا نشود.
            'newest' => $this->cards->forMany(
                $this->shopProducts($groupId)->orderByDesc('id')->limit(self::HOME_SECTION_SIZE)->get(),
                $groupId,
                $this->canSeeCheque($request),
            ),

            'packages' => $this->cards->forMany(
                $this->shopPackages($groupId)->orderByDesc('id')->limit(self::HOME_SECTION_SIZE)->get(),
                $groupId,
                $this->canSeeCheque($request),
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

        $this->applyAttributeFilters($query, $request, $category);

        $perPage = min(48, max(6, $request->integer('per_page', 24)));
        $page = min(1000, max(1, $request->integer('page', 1)));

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

        /*
         | دستهٔ معمولی (تا همان سقف): همان فیلترهای مشترک جستجو و لیست کالا
         | (قیمت، برند، موجود، تخفیف، چک) روی کارت‌های قیمت‌خورده، تا فیلترهای
         | همهٔ صفحه‌ها یکی باشند. دستهٔ خیلی بزرگ همان مسیر صفحه‌بندی دیتابیس
         | را می‌رود و فقط فیلتر مشخصات دارد (`facets` خالی).
         */
        if ($byPrice) {
            return $this->categoryCards($request, $query, $groupId, $sort, $page, $perPage, $payload);
        }

        if ($sort === 'price_asc' || $sort === 'price_desc') {
            return $this->pageSortedByPrice($query, $groupId, $sort, $page, $perPage, $payload, $this->canSeeCheque($request));
        }

        match ($sort) {
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->orderByDesc('id'),
        };

        $products = $query->paginate($perPage, ['*'], 'page', $page);

        /** @var EloquentCollection<int, Product> $collection */
        $collection = $products->getCollection();

        return ApiResponse::ok(
            [...$payload, 'items' => $this->cards->forMany($collection, $groupId, $this->canSeeCheque($request))],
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
        bool $withCheque = false,
    ): JsonResponse {
        /*
         | قیمت‌گذاری کل مجموعه (تا سقف) گران است، پس فقط **فهرست شناسه‌های
         | مرتب‌شده** برای ۶۰ ثانیه نگه داشته می‌شود؛ کلید شامل خود پرس‌وجو
         | (دسته، فیلترها، دید گروه)، گروه مشتری و جهت مرتب‌سازی است. کارت
         | فقط برای همان صفحه ساخته می‌شود و قیمتش همیشه تازه است.
         */
        $key = 'shop:price-sort:'.md5(
            $query->toSql().'|'.json_encode($query->getBindings()).'|'.($groupId ?? 'none').'|'.$sort,
        );

        /** @var list<int> $ids */
        $ids = Cache::remember($key, 60, function () use ($query, $groupId, $sort): array {
            /** @var EloquentCollection<int, Product> $all */
            $all = (clone $query)->orderByDesc('id')->get();

            $cards = $this->cards->forMany($all, $groupId);

            usort($cards, function (array $a, array $b) use ($sort): int {
                /** @var int $left */
                $left = $a['unit_price_rial'];
                /** @var int $right */
                $right = $b['unit_price_rial'];

                return $sort === 'price_asc' ? $left <=> $right : $right <=> $left;
            });

            return array_map(static fn (array $card): int => (int) $card['id'], $cards);
        });

        $total = count($ids);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $slice = array_slice($ids, ($page - 1) * $perPage, $perPage);

        $byId = $slice === []
            ? collect()
            : $this->shopProducts($groupId)->whereIn('id', $slice)->get()->keyBy('id');

        /** @var EloquentCollection<int, Product> $pageItems */
        $pageItems = new EloquentCollection(
            collect($slice)->map(fn (int $id) => $byId->get($id))->filter()->values()->all(),
        );

        $cards = $this->cards->forMany($pageItems, $groupId, $withCheque);

        return ApiResponse::ok(
            [...$payload, 'items' => $cards],
            [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        );
    }

    /**
     * میانگین و تعداد امتیاز با **یک** پرس‌وجو، نه دو.
     *
     * @param  MorphMany<Review, *>  $reviews
     * @return array{average: float, count: int}
     */
    private function ratingPayload($reviews): array
    {
        $row = $reviews->reorder()->selectRaw('AVG(rating) AS average, COUNT(*) AS review_count')->first();

        return [
            'average' => round((float) ($row?->getAttribute('average') ?? 0), 1),
            'count' => (int) ($row?->getAttribute('review_count') ?? 0),
        ];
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
            ->with(['category', 'brand.primaryImage', 'unit', 'media', 'productUnits.unit', 'festival'])
            ->firstOr(fn () => throw new NotFoundHttpException('این محصول پیدا نشد.'));

        $price = $this->resolver->for($product, $groupId, 1);
        $available = $this->freeStock->forSingleSale([$product->id])[$product->id] ?? 0;
        $customerId = $request->user()?->customer?->id;

        return ApiResponse::ok([
            'product' => [
                'id' => $product->id,
                'type' => 'product',
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                // برند با لوگو و پیوند صفحهٔ برند؛ برند غیرفعال پیوند ندارد.
                'brand' => $product->brand === null ? null : [
                    'name' => $product->brand->name,
                    'name_en' => $product->brand->name_en,
                    'slug' => $product->brand->is_active ? $product->brand->slug : null,
                    'country' => $product->brand->country,
                    'logo' => $product->brand->logoPayload(),
                ],

                'category' => $product->category === null ? null : [
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                ],

                'unit_name' => $product->unit?->name,
                'sales_units' => $this->salesUnits($product),

                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'price_source' => $price->source->value,
                'cheque_price' => $this->chequePayload($product, $groupId, $request),
                'cheque_available' => $this->resolver->chequePlan($product) !== null,
                // خرید چکی برای این بیننده فعال است؟ (قیمت را ممکن است همه ببینند، خرید را نه)
                'cheque_can_buy' => $this->chequeCanBuy($request),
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

                'rating' => $this->ratingPayload($product->approvedReviews()),

                // مهمان همیشه false می‌بیند؛ لایک به ورود نیاز دارد.
                'is_wishlisted' => $customerId !== null
                    && $product->wishlistedBy()->where('customer_id', $customerId)->exists(),
            ],
        ]);
    }

    /** صفحه پکیج: اجزا و ظرفیت. */
    public function package(Request $request, string $slug): JsonResponse
    {
        $groupId = $this->groupId($request);

        $package = $this->shopPackages($groupId)
            ->where('slug', $slug)
            ->with(['media', 'items.product.unit', 'items.product.media', 'festival'])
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
                'cheque_price' => $this->chequePayload($package, $groupId, $request),
                'cheque_available' => $this->resolver->chequePlan($package) !== null,
                'cheque_can_buy' => $this->chequeCanBuy($request),

                'is_available' => $capacity > 0,
                /*
                 | ظرفیت پکیج ستون دیتابیس نیست و از کمترین جزء درمی‌آید
                 | (تصمیم ۵۰). SPEC بخش ۱۸ همین را «فقط N عدد باقی
                 | مانده» می‌خواهد.
                 */
                'available_qty' => $capacity,

                'credit_per_unit_rial' => $this->creditPerUnit($package, $price->unitPriceRial, $request),
                'limits' => $this->limitPayload($package, $groupId, $request),

                'gallery' => $this->packageGallery($package),

                // اجزا با نام، تعداد، و قیمتی که در **این** پکیج برای هر
                // واحدش می‌افتد — همان تقسیم واقعی حسابداری
                // (`PackageShares`)، نه یک تخمین جدا، تا عددی که مشتری
                // می‌بیند با چیزی که در فاکتور می‌آید یکی باشد.
                'items' => $this->packageItemsPayload($package, $price->unitPriceRial, $groupId),

                'notes' => $package->notes,

                'festival_ends_at' => $package->festival?->ends_at?->toIso8601String(),

                'rating' => $this->ratingPayload($package->approvedReviews()),
            ],
        ]);
    }

    /**
     * جستجو در محصول و پکیج.
     *
     * یکسان‌سازی «ی/ي» و «ک/ك» و ارقام در scope مدل انجام می‌شود، پس
     * همان قاعده روی داده ذخیره‌شده هم اعمال است (SPEC بخش ۱۸).
     */
    /**
     * کالاهای یک دسته به شکل کارت، با فیلترها و فست‌های مشترک (`CardFacets`).
     *
     * @param  Builder<Product>  $query  کالاهای دسته، با فیلتر مشخصات
     * @param  array<string, mixed>  $payload
     */
    private function categoryCards(
        Request $request,
        Builder $query,
        ?int $groupId,
        string $sort,
        int $page,
        int $perPage,
        array $payload,
    ): JsonResponse {
        $products = (clone $query)->with('brand')->orderByDesc('id')->get();

        $meta = [];

        foreach ($products as $product) {
            $meta[$product->id] = ['_cat' => $product->category_id, '_brand' => $product->brand?->name];
        }

        $cards = array_map(
            static fn (array $card): array => [...$card, ...($meta[$card['id']] ?? ['_cat' => null, '_brand' => null])],
            $this->cards->forMany($products, $groupId, $this->canSeeCheque($request)),
        );

        $facets = CardFacets::fromRequest($request);
        $facetPayload = $facets->facets($cards);
        $cards = CardFacets::strip($facets->filter($cards));

        match ($sort) {
            'price_asc' => usort($cards, static fn (array $x, array $y): int => $x['unit_price_rial'] <=> $y['unit_price_rial']),
            'price_desc' => usort($cards, static fn (array $x, array $y): int => $y['unit_price_rial'] <=> $x['unit_price_rial']),
            'name' => usort($cards, static fn (array $x, array $y): int => strcmp((string) $x['name'], (string) $y['name'])),
            default => null, // تازه‌ترین: همان ترتیب پرسش
        };

        $total = count($cards);

        return ApiResponse::ok([
            ...$payload,
            'items' => array_slice($cards, ($page - 1) * $perPage, $perPage),
            'facets' => $facetPayload,
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * برندهای فعالی که دست‌کم یک کالای قابل‌دیدن برای این گروه دارند، با لوگو.
     */
    public function brands(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);

        $brands = Brand::query()
            ->active()
            ->with('primaryImage')
            ->withCount(['products' => function ($query) use ($groupId): void {
                /** @var Builder<Product> $query */
                $query->visibleInShop()->visibleToGroup($groupId);
            }])
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->filter(fn (Brand $brand): bool => (int) $brand->products_count > 0);

        return ApiResponse::ok([
            'brands' => $brands->map(fn (Brand $brand): array => [
                ...$this->brandPayload($brand),
                'products_count' => (int) $brand->products_count,
            ])->values()->all(),
        ]);
    }

    /**
     * صفحهٔ یک برند: کالاهایش با همان فیلترها و مرتب‌سازی جستجو (`CardFacets`).
     */
    public function brandPage(Request $request, string $slug): JsonResponse
    {
        $groupId = $this->groupId($request);

        $brand = Brand::query()
            ->active()
            ->where('slug', $slug)
            ->with('primaryImage')
            ->firstOr(fn () => throw new NotFoundHttpException('این برند پیدا نشد.'));

        $products = $this->shopProducts($groupId)
            ->where('brand_id', $brand->id)
            ->orderByDesc('id')
            ->limit(self::BRAND_PRODUCTS)
            ->get();

        $cards = array_map(
            static fn (array $card): array => [...$card, '_brand' => $brand->name],
            $this->cards->forMany($products, $groupId, $this->canSeeCheque($request)),
        );

        $categories = $products->pluck('category_id', 'id');
        $cards = array_map(
            static fn (array $card): array => [...$card, '_cat' => $categories[$card['id']] ?? null],
            $cards,
        );

        $facets = CardFacets::fromRequest($request);
        $facetPayload = $facets->facets($cards);
        $cards = CardFacets::strip($facets->filter($cards));

        match ($request->string('sort')->toString()) {
            'price_asc' => usort($cards, static fn (array $x, array $y): int => $x['unit_price_rial'] <=> $y['unit_price_rial']),
            'price_desc' => usort($cards, static fn (array $x, array $y): int => $y['unit_price_rial'] <=> $x['unit_price_rial']),
            'name' => usort($cards, static fn (array $x, array $y): int => strcmp((string) $x['name'], (string) $y['name'])),
            default => null, // تازه‌ترین
        };

        $perPage = min(100, max(6, $request->integer('per_page', 48)));
        $page = min(1000, max(1, $request->integer('page', 1)));
        $total = count($cards);

        return ApiResponse::ok([
            'brand' => [...$this->brandPayload($brand), 'description' => $brand->description],
            'items' => array_slice($cards, ($page - 1) * $perPage, $perPage),
            'facets' => $facetPayload,
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * @return array{name: string, name_en: string|null, slug: string, country: string|null, logo: array{url: string, thumb_url: string}|null}
     */
    private function brandPayload(Brand $brand): array
    {
        return [
            'name' => $brand->name,
            'name_en' => $brand->name_en,
            'slug' => $brand->slug,
            'country' => $brand->country,
            'logo' => $brand->logoPayload(),
        ];
    }

    public function search(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);
        // سقف طول عبارت جستجو: LIKE روی عبارت بلند هزینه بی‌دلیل است.
        $term = mb_substr($request->string('q')->toString(), 0, 100);

        if (trim($term) === '') {
            return ApiResponse::ok(['items' => [], 'term' => $term]);
        }

        $products = $this->shopProducts($groupId)->search($term)->with('brand')->limit(self::SEARCH_PRODUCTS)->get();
        $packages = $this->shopPackages($groupId)->search($term)->limit(self::SEARCH_PACKAGES)->get();

        $canSee = $this->canSeeCheque($request);

        // دسته و برند روی کارت نیستند؛ برای فیلتر و فست موقتاً اضافه می‌شوند.
        $meta = [];

        foreach ($products as $product) {
            $meta['product:'.$product->id] = ['_cat' => $product->category_id, '_brand' => $product->brand?->name];
        }

        $cards = array_map(
            static fn (array $card): array => [...$card, ...($meta[$card['type'].':'.$card['id']] ?? ['_cat' => null, '_brand' => null])],
            [
                ...$this->cards->forMany($products, $groupId, $canSee),
                ...$this->cards->forMany($packages, $groupId, $canSee),
            ],
        );

        // فیلتر دسته و برند و قیمت و … روی کارت‌های قیمت‌خورده: قیمت ستون دیتابیس
        // نیست (همان دلیل مرتب‌سازی قیمتی دسته). پکیج دسته ندارد، پس با فیلتر
        // دسته بیرون می‌ماند.
        $facets = CardFacets::fromRequest($request);
        $facetPayload = $facets->facets($cards);
        $cards = CardFacets::strip($facets->filter($cards));

        match ($request->string('sort')->toString()) {
            'price_asc' => usort($cards, static fn (array $x, array $y): int => $x['unit_price_rial'] <=> $y['unit_price_rial']),
            'price_desc' => usort($cards, static fn (array $x, array $y): int => $y['unit_price_rial'] <=> $x['unit_price_rial']),
            'name' => usort($cards, static fn (array $x, array $y): int => strcmp((string) $x['name'], (string) $y['name'])),
            default => null, // ارتباط: همان ترتیب جستجو
        };

        $perPage = min(100, max(6, $request->integer('per_page', 48)));
        $page = min(1000, max(1, $request->integer('page', 1)));
        $total = count($cards);

        return ApiResponse::ok([
            'term' => $term,
            'items' => array_slice($cards, ($page - 1) * $perPage, $perPage),
            'facets' => $facetPayload,
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * کارت چند کالا و پکیج به همان ترتیبی که خواسته شد (`items=product:3,package:7`)؛
     * برای «بازدیدهای اخیر» که فهرستش در مرورگر است ولی قیمت و موجودی باید تازه
     * باشد. کالای پنهان‌شده یا ناموجود در شناسه‌ها بی‌صدا کنار می‌رود.
     */
    public function cards(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);
        $wanted = [];

        foreach (explode(',', mb_substr($request->string('items')->toString(), 0, 600)) as $part) {
            if (preg_match('/^(product|package):(\d{1,10})$/', trim($part), $match) === 1) {
                $wanted[$match[1].':'.$match[2]] = [$match[1], (int) $match[2]];
            }
        }

        $wanted = array_slice($wanted, 0, self::RECENT_CARDS_MAX, true);
        $ids = fn (string $type): array => array_values(array_map(
            static fn (array $one): int => $one[1],
            array_filter($wanted, static fn (array $one): bool => $one[0] === $type),
        ));

        $canSee = $this->canSeeCheque($request);
        $byKey = [];

        foreach ([
            ...$this->cards->forMany($this->shopProducts($groupId)->whereIn('id', $ids('product'))->get(), $groupId, $canSee),
            ...$this->cards->forMany($this->shopPackages($groupId)->whereIn('id', $ids('package'))->get(), $groupId, $canSee),
        ] as $card) {
            $byKey[$card['type'].':'.$card['id']] = $card;
        }

        return ApiResponse::ok([
            'items' => array_values(array_filter(array_map(
                static fn (string $key): ?array => $byKey[$key] ?? null,
                array_keys($wanted),
            ))),
        ]);
    }

    /**
     * پیشنهاد هنگام تایپ در کادر جستجو.
     *
     * **عمداً سبک است**: فقط پنج محصول، فقط نام و نشانی و تصویر کوچک؛ نه
     * قیمت، نه جشنواره، نه ردیف‌های قیمت. قیمت‌گذاری هر کارت پرسش‌های
     * بیشتری می‌خواهد و پیشنهاد فقط باید مشتری را به کالا برساند.
     * فهرست کامل و قیمت‌دار پس از Enter از `search` می‌آید.
     *
     * دسته‌ها اینجا نیستند: فهرستشان کوچک است و فرانت آن را همین‌طور هم
     * دارد، پس فیلترشان بی‌درخواست انجام می‌شود.
     */
    public function suggest(Request $request): JsonResponse
    {
        $groupId = $this->groupId($request);
        $term = mb_substr($request->string('q')->toString(), 0, 100);

        if (mb_strlen(trim($term)) < 2) {
            return ApiResponse::ok(['products' => []]);
        }

        $products = Product::query()
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->with('primaryImage')
            ->search($term)
            ->limit(5)
            ->get();

        return ApiResponse::ok([
            'products' => $products->map(function (Product $product): array {
                /** @var Media|null $image */
                $image = $product->relationLoaded('primaryImage')
                    ? $product->getRelation('primaryImage')
                    : null;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'thumb_url' => $image?->thumbUrl(),
                    // نشان «چک»: برای همه، فقط می‌گوید کالا طرح چک دارد.
                    'cheque' => $this->resolver->chequePlan($product) !== null,
                ];
            })->all(),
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
            ->visibleToGroup($groupId);
    }

    /**
     * @return Builder<Package>
     */
    private function shopPackages(?int $groupId): Builder
    {
        return Package::query()
            ->visibleInShop()
            ->with(['primaryImage', 'priceRows', 'festival', 'items.product'])
            ->visibleToGroup($groupId);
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
    private function applyAttributeFilters(Builder $query, Request $request, Category $category): void
    {
        $wanted = $request->input('attr');

        if (! is_array($wanted) || $wanted === []) {
            return;
        }

        // فقط کلیدهایی که دسته‌ای آن‌ها را «قابل فیلتر» تعریف کرده؛
        // وگرنه هر پارامتر دلخواهی به پرسش راه پیدا می‌کرد.
        /** @var array<string, AttributeType> $filterable */
        $filterable = [];
        foreach ($category->inheritedAttributeDefinitions() as $definition) {
            if ($definition->is_filterable) {
                $filterable[$definition->key] = $definition->type;
            }
        }

        // سقف تعداد کلید و مقدار: پرس‌وجوی دلخواه بزرگ نباید ممکن باشد.
        $wanted = array_slice($wanted, 0, self::MAX_FILTER_KEYS, true);

        foreach ($wanted as $key => $value) {
            if (! is_string($key) || ! isset($filterable[$key])) {
                continue;
            }

            $type = $filterable[$key];

            // مقدار غیرِ اسکالر (آرایه تو در تو، شیء) نادیده گرفته می‌شود.
            $values = [];
            foreach (array_slice(is_array($value) ? $value : [$value], 0, self::MAX_FILTER_VALUES) as $one) {
                if (! is_scalar($one) || is_bool($one)) {
                    continue;
                }
                // مقدار متن/انتخابی همان‌طور که ذخیره شده (با رقم فارسی) می‌ماند؛
                // فقط عدد و بله/خیر به رقم لاتین برمی‌گردند.
                $one = trim((string) $one);
                if ($type === AttributeType::Number || $type === AttributeType::Boolean) {
                    $one = Digits::toLatin($one);
                }
                if ($one === '' || mb_strlen($one) > 100) {
                    continue;
                }
                $typed = $this->typedFilterValue($type, $one);
                if ($typed !== null) {
                    $values[] = $typed;
                }
            }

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
     * مقدار فیلتر را با نوع مشخصه می‌خواند: عدد و بولی در jsonb عدد و
     * بولی ذخیره شده‌اند، پس مقایسه با رشته هیچ‌وقت جور درنمی‌آمد.
     */
    private function typedFilterValue(AttributeType $type, string $raw): int|float|bool|string|null
    {
        return match ($type) {
            AttributeType::Number => is_numeric($raw) ? $raw + 0 : null,
            AttributeType::Boolean => filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            AttributeType::Text, AttributeType::Select, AttributeType::Multiselect => $raw,
        };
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
     * گالری پکیج: عکس‌های خودش، و بعد عکس‌های **اجزایش**.
     *
     * پکیج معمولاً یک عکس بسته‌بندی دارد و همین؛ مشتری که می‌خواهد
     * بداند داخلش چیست، چاره‌ای جز رفتن به صفحهٔ تک‌تک اجزا نداشت.
     * عکس اجزا همان‌جا در گالری می‌آیند و خریدن یک قدم کوتاه‌تر می‌شود.
     *
     * دو قاعده دارد:
     *
     * ۱. **هیچ عکس جزء، عکس اصلی نیست.** `is_primary` همه‌شان false
     *    می‌شود، وگرنه گالری که بر اساس همین مرتب می‌کند، ممکن بود عکس
     *    یک جزء را به جای عکس خود پکیج بالا بیندازد.
     * ۲. `alt` نام محصول را می‌گیرد (اگر خودش توضیحی نداشته باشد): در
     *    یک گالری بیست‌تایی، «عکس ۷» به کسی نمی‌گوید این کدام جزء است.
     *
     * سقف کل هم هست: پکیجِ ده‌جزئی با پنج عکس برای هر جزء، صفحه‌ای
     * می‌سازد که فقط بارگذاری بندانگشتی‌هایش طول می‌کشد.
     *
     * @return list<array<string, mixed>>
     */
    private function packageGallery(Package $package): array
    {
        $own = $this->gallery($package->media);

        $fromItems = [];

        foreach ($package->items as $item) {
            $product = $item->product;

            if ($product === null) {
                continue;
            }

            foreach ($this->gallery($product->media) as $image) {
                $image['is_primary'] = false;
                $image['alt'] = $image['alt'] ?? $product->name;

                $fromItems[] = $image;
            }
        }

        return array_slice([...$own, ...$fromItems], 0, self::PACKAGE_GALLERY_CAP);
    }

    /**
     * قیمتی که هر جزء پکیج، در همین پکیج، برای هر واحدش می‌افتد — از
     * همان `PackageShares` که حسابداری واقعی سفارش با آن تقسیم می‌شود
     * (برای یک پکیج، `packageQty = 1`).
     *
     * @return list<array<string, mixed>>
     */
    private function packageItemsPayload(Package $package, int $packageUnitPriceRial, ?int $groupId): array
    {
        $vatRateBp = $this->settings->int('tax.vat_rate_bp');
        $shareRows = $this->shares->split($package, $packageUnitPriceRial, 1, $vatRateBp);

        // فقط جزء فعال و قابل‌دیدن برای این گروه نمایش داده می‌شود؛ شاخص
        // ردیف از فهرست کامل می‌آید تا سهم‌ها جابجا نشوند.
        $visibleIds = Product::query()
            ->whereIn('id', $package->items->pluck('product_id')->all())
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->pluck('id')
            ->all();

        return $package->items->values()
            ->map(function (PackageItem $row, int $index) use ($shareRows, $visibleIds): ?array {
                if (! in_array($row->product_id, $visibleIds, true)) {
                    return null;
                }

                // جزء همیشه محصولی دارد (کلید خارجی اجباری است)، ولی
                // واحدش می‌تواند خالی باشد.
                $product = $row->product;
                $share = $shareRows[$index] ?? null;

                return [
                    'product_name' => $product->name,
                    'product_slug' => $product->slug,
                    'unit_name' => $product->unit?->name,
                    'qty' => $row->qty,
                    'catalog_price_rial' => $product->base_price_rial,
                    'price_in_package_rial' => $share === null || $row->qty <= 0
                        ? null
                        : intdiv($share['gross_rial'], $row->qty),
                ];
            })
            ->filter()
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
     * مشتری واردشده‌ای که گروهش `allow_cheque` دارد.
     *
     * مهمان (که در گروه پیش‌فرض حساب می‌شود)، گروه‌های بدون چک و مشتری با
     * چک برگشتیِ تسویه‌نشده قیمت چکی نمی‌بینند، حتی اگر کالا قیمت چکی
     * داشته باشد.
     */
    private function canSeeCheque(Request $request): bool
    {
        return $this->eligibility->canViewChequePrices($request->user()?->customer);
    }

    /**
     * قیمت چکی صفحه کالا برای تعداد ۱، یا null.
     *
     * @return array{unit_price_rial: int, max_cheque_days: int|null, price_source: string}|null
     */
    private function chequePayload(Product|Package $item, ?int $groupId, Request $request): ?array
    {
        if (! $this->canSeeCheque($request)) {
            return null;
        }

        $price = $this->resolver->for($item, $groupId, 1, PaymentType::Cheque);

        // نمودار صفحهٔ کالا: قیمت نقدِ پایه و نقطه‌های طرح؛ قیمت هر روز را
        // خود فرانت با همان فرمول سرور حساب می‌کند (`cheque-math.ts`).
        return $price === null ? null : [
            'unit_price_rial' => $price->unitPriceRial,
            'max_cheque_days' => $price->maxChequeDays,
            'price_source' => $price->source->value,
            'cash_unit_rial' => $price->cashUnitRial,
            'points' => $this->resolver->chequePlan($item)?->toArray()['points'] ?? [],
            'step' => $price->chequeStep ?? 1,
        ];
    }

    /**
     * گروه مشتری وارد‌شده، یا null برای مهمان.
     *
     * مهمان در گروه پیش‌فرض است و قیمت‌گذار خودش این را می‌داند.
     */
    private function groupId(Request $request): ?int
    {
        return $request->user()?->customer?->group_id ?? $this->defaultGroupId();
    }

    /** مهمان در گروه پیش‌فرض است؛ شناسه‌اش یک بار در هر درخواست خوانده می‌شود. */
    private function defaultGroupId(): ?int
    {
        if (! $this->defaultGroupResolved) {
            $this->defaultGroupResolved = true;
            $id = CustomerGroup::query()->where('is_default', true)->value('id');
            $this->defaultGroup = $id === null ? null : (int) $id;
        }

        return $this->defaultGroup;
    }

    /**
     * این بیننده می‌تواند کالا را «چکی» به سبد بیندازد؟
     *
     * مشتری: گروه مجاز و بدون چک برگشتی. مهمان: اگر قیمت چکی را می‌بیند؛
     * انتخابش در سبد می‌ماند و بعد از ورود، سبد دوباره می‌سنجد (ردیف چکیِ
     * کسی که اجازه ندارد با پیام نقدی حساب می‌شود).
     */
    private function chequeCanBuy(Request $request): bool
    {
        $customer = $request->user()?->customer;

        return $customer === null
            ? $this->eligibility->canViewChequePrices(null)
            : $this->eligibility->canSeeChequePrices($customer);
    }
}
