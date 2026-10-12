<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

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
 * **شرط دیدن، دو لایه است و هر دو اینجا اعمال می‌شوند:**
 *
 *   ۱. **مشتری** باید اجازه دیدن قیمت چکی داشته باشد — گروهش
 *      `allow_cheque` باشد و چک برگشتیِ تسویه‌نشده نداشته باشد
 *      (`ChequeEligibility::canSeeChequePrices`). مهمان هرگز نمی‌بیند.
 *
 *      سقف پر بودن اینجا **مانع نیست**: کسی که سقفش پر شده باید ببیند
 *      چه کالاهایی چکی هستند تا بداند پس از تسویه چه در انتظارش است؛
 *      جلوی خرید را خودِ ثبت سفارش می‌گیرد.
 *
 *   ۲. **کالا** باید برای همین مشتری قیمت چکی داشته باشد. این را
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

        /*
         | مشتری نامجاز، پاسخ **خالی** می‌گیرد و نه ۴۰۳: این یک بخش
         | اختیاری صفحه اصلی است و فرانت با همین پرچم تصمیم می‌گیرد
         | بسازدش یا نه. خطای دسترسی، صفحه اصلی را می‌شکست.
         */
        if (! $this->eligibility->canSeeChequePrices($customer)) {
            return ApiResponse::ok([
                'is_visible' => false,
                'items' => [],
            ], ['page' => 1, 'per_page' => 0, 'total' => 0, 'last_page' => 1]);
        }

        $groupId = $customer?->group_id;

        $perPage = min(
            max(1, (int) $request->integer('per_page', self::DEFAULT_PER_PAGE)),
            self::MAX_PER_PAGE,
        );
        $page = max(1, (int) $request->integer('page', 1));

        $cards = $this->chequeCards($groupId);

        $total = count($cards);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $slice = array_slice($cards, ($page - 1) * $perPage, $perPage);

        return ApiResponse::ok([
            'is_visible' => $total > 0,
            'items' => $slice,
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
    private function chequeCards(?int $groupId): array
    {
        $products = $this->cards->forMany(
            $this->candidates(Product::query(), $groupId)
                ->with(['primaryImage', 'unit', 'priceRows', 'festival'])
                ->get(),
            $groupId,
            withCheque: true,
        );

        $packages = $this->cards->forMany(
            $this->candidates(Package::query(), $groupId)
                ->with(['primaryImage', 'priceRows', 'festival', 'items.product'])
                ->get(),
            $groupId,
            withCheque: true,
        );

        $cards = [...$products, ...$packages];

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
