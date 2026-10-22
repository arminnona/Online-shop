<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Catalog\CardFacets;
use App\Domain\Catalog\ShopCards;
use App\Domain\Loyalty\ChequeEligibility;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * بخش «خرید چکی» — کالاهایی که می‌شود چکی خریدشان.
 *
 * هم بخش صفحه اصلی از اینجا می‌آید و هم صفحه فهرست کامل؛ تفاوتشان فقط
 * `per_page` است. دو مسیر جدا یعنی دو جا که باید هم‌زمان عوض شوند و دو
 * جا که می‌توانند شرط دیدن را متفاوت بفهمند.
 *
 * **فهرست را همه می‌بینند؛ قیمت را نه.** این بخش کار بازاریابی هم
 * می‌کند: مهمانی که می‌بیند چه کالاهایی چکی هستند، دلیلی برای ثبت‌نام
 * دارد. ولی خودِ عدد قیمت چکی پشت همان شرط همیشگی می‌ماند —
 * `ChequeEligibility::canSeeChequePrices` — و برای بقیه از پاسخ **بیرون
 * کشیده می‌شود**، نه اینکه فرانت پنهانش کند؛ چیزی که در پاسخ باشد،
 * بالاخره یک جا دیده می‌شود.
 *
 * سقف پر بودن قیمت را پنهان نمی‌کند: کسی که سقفش پر شده باید ببیند چه
 * کالاهایی چکی هستند تا بداند پس از تسویه چه در انتظارش است؛ جلوی خرید
 * را خودِ ثبت سفارش می‌گیرد.
 *
 * **شرط دوم روی خودِ کالاست:**
 *
 *   کالا باید برای همین مشتری قیمت چکی داشته باشد. این را
 *      نمی‌شود کامل در SQL پرسید: قیمت چکی یا از `base_cheque_price_rial`
 *      می‌آید یا از پله‌های گروه، با برگشت به گروه پیش‌فرض وقتی گروه
 *      خودش پله چکی ندارد. پس SQL **نامزدها** را می‌آورد و تصمیم نهایی
 *      با `ShopCards` است که همان `ResolvePrice` همیشگی را صدا می‌زند —
 *      وگرنه منطق قیمت دو نسخه می‌شد و روزی از هم جدا می‌افتادند.
 *
 * محصول و پکیج **با هم** می‌آیند و نه در دو فهرست: مشتری دنبال «چه چیزی
 * را می‌توانم چکی بخرم» است و برایش فرقی ندارد که آن چیز تک‌محصول است یا
 * پکیج.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴ و ۶ — docs/SPEC.md بخش ۱۸
 */
class ChequeShopController extends Controller
{
    /** سقف نامزدهایی که در یک درخواست کارت می‌شوند. */
    private const MAX_CANDIDATES = 400;

    private const DEFAULT_PER_PAGE = 24;

    private const MAX_PER_PAGE = 48;

    public function __construct(
        private readonly ShopCards $cards,
        private readonly ChequeEligibility $eligibility,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $customer = $request->user()?->customer;
        $canSeePrices = $this->eligibility->canViewChequePrices($customer);
        $groupId = $customer?->group_id;

        $perPage = min(
            max(1, (int) $request->integer('per_page', self::DEFAULT_PER_PAGE)),
            self::MAX_PER_PAGE,
        );
        $page = max(1, (int) $request->integer('page', 1));

        $term = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $cards = $this->chequeCards($groupId, $term);
        // «کالایی هست؟» پیش از فیلترها: نوار صفحهٔ اصلی و پیام «هنوز کالایی نیست».
        $any = $cards !== [];

        if (! $canSeePrices) {
            $cards = array_map(static function (array $card): array {
                $card['cheque_price'] = null;

                return $card;
            }, $cards);
        }

        // فیلترها و فست‌ها؛ پس از برداشتن قیمت چکی، تا فیلتر مدت چیزی را که
        // بیننده نباید ببیند لو ندهد.
        $facets = CardFacets::fromRequest($request);
        $facetPayload = $facets->facets($cards);
        $cards = CardFacets::strip($facets->filter($cards));

        match ($request->string('sort')->toString()) {
            'price_asc' => usort($cards, static fn (array $x, array $y): int => $x['unit_price_rial'] <=> $y['unit_price_rial']),
            'price_desc' => usort($cards, static fn (array $x, array $y): int => $y['unit_price_rial'] <=> $x['unit_price_rial']),
            'name' => usort($cards, static fn (array $x, array $y): int => strcmp((string) $x['name'], (string) $y['name'])),
            'days_desc' => usort($cards, static fn (array $x, array $y): int => ($y['cheque_price']['max_cheque_days'] ?? 0) <=> ($x['cheque_price']['max_cheque_days'] ?? 0)),
            default => null, // همان ترتیب پایدار شناسه
        };

        $total = count($cards);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $slice = array_slice($cards, ($page - 1) * $perPage, $perPage);

        return ApiResponse::ok([
            'is_visible' => $any,
            // فرانت با این دو، سه حالتِ «مهمان»، «واردشدهٔ بدون اجازه» و
            // «واردشدهٔ مجاز» را از هم جدا می‌کند؛ کار بعدیِ کاربر در هر
            // سه فرق دارد.
            'can_see_prices' => $canSeePrices,
            // خرید چکی برای این بیننده فعال است؟ (دیدن قیمت با تنظیم `cheque.price_visibility`)
            'can_buy' => $this->eligibility->canSeeChequePrices($customer),
            'signed_in' => $customer !== null,
            'items' => $slice,
            'facets' => $facetPayload,
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => $lastPage,
        ]);
    }

    /**
     * کارت‌های کالاهایی که برای این گروه قیمت چکی دارند.
     *
     * محصول و پکیج جدا کارت می‌شوند (هر کدام منطق موجودی خودش را دارد)
     * و بعد یک فهرست می‌شوند.
     *
     * ترتیب، شناسهٔ نزولی است. **این دقیقاً «تازه‌ترین» نیست** چون شناسهٔ
     * محصول و پکیج دو شمارندهٔ مستقل‌اند و بینشان قابل مقایسه نیستند؛ ولی
     * درونِ هر نوع درست است و مهم‌تر از آن **پایدار** است، یعنی صفحه با
     * هر بار باز شدن جابجا نمی‌شود. مرتب‌سازی قیمتی اینجا عمداً نیست:
     * قیمت ستون دیتابیس نیست و همان دردسر صفحهٔ دسته را می‌آورد.
     *
     * @return list<array<string, mixed>>
     */
    private function chequeCards(?int $groupId, string $term = ''): array
    {
        $productModels = $this->candidates(Product::query(), $groupId)
            ->when($term !== '', fn (Builder $query) => $query->search($term))
            ->with(['primaryImage', 'unit', 'priceRows', 'festival', 'brand'])
            ->get();

        $products = $this->cards->forMany($productModels, $groupId, withCheque: true);

        $packages = $this->cards->forMany(
            $this->candidates(Package::query(), $groupId)
                ->when($term !== '', fn (Builder $query) => $query->search($term))
                ->with(['primaryImage', 'priceRows', 'festival', 'items.product'])
                ->get(),
            $groupId,
            withCheque: true,
        );

        // دسته و برند برای فیلتر و فست (`CardFacets`)؛ پیش از پاسخ برداشته می‌شوند.
        $meta = [];

        foreach ($productModels as $product) {
            $meta[$product->id] = ['_cat' => $product->category_id, '_brand' => $product->brand?->name];
        }

        $cards = [
            ...array_map(static fn (array $card): array => [...$card, ...($meta[$card['id']] ?? ['_cat' => null, '_brand' => null])], $products),
            ...array_map(static fn (array $card): array => [...$card, '_cat' => null, '_brand' => null], $packages),
        ];

        // تصمیم نهایی: کالایی که قیمت چکی‌اش برای این گروه درنیامد،
        // نامزد بود ولی چکی نیست.
        $cards = array_values(array_filter(
            $cards,
            static fn (array $card): bool => ($card['cheque_price'] ?? null) !== null,
        ));

        usort($cards, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);

        return $cards;
    }

    /**
     * نامزدهای چکی: دیدنی در فروشگاه، دیدنی برای گروه، و دارای **نشانه‌ای**
     * از قیمت چکی — یا قیمت پایه چکی، یا دست‌کم یک پله چکی.
     *
     * @template TModel of Product|Package
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function candidates(Builder $query, ?int $groupId): Builder
    {
        return $query
            ->visibleInShop()
            ->visibleToGroup($groupId)
            ->where(function ($inner): void {
                $inner
                    ->whereNotNull('base_cheque_price_rial')
                    ->orWhereHas(
                        'priceRows',
                        fn ($rows) => $rows->where('payment_type', 'cheque'),
                    );
            })
            ->orderByDesc('id')
            ->limit(self::MAX_CANDIDATES);
    }
}
