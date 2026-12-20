<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Catalog\CardFacets;
use App\Domain\Catalog\PriceListPdf;
use App\Domain\Catalog\PriceListService;
use App\Domain\Loyalty\ChequeEligibility;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * «لیست کالا»: همهٔ کالاها و پکیج‌ها در یک جدول، با قیمت نقد، قیمت چکیِ
 * یک‌ماهه، دوماهه، سه‌ماهه و بیشتر، موجودی و پیوند صفحهٔ کالا.
 *
 * حساب قیمت و موجودی در `PriceListService` است (PDF هم از همان می‌خواند).
 * دیدن قیمت چکی به تنظیم `cheque.price_visibility` بستگی دارد
 * (`ChequeEligibility::canViewChequePrices`)؛ برای کسی که نمی‌بیند، ستون‌های
 * چکی از پاسخ **بیرون** می‌ماند و فقط `cheque_available` می‌آید.
 */
class PriceListController extends Controller
{
    private const DEFAULT_PER_PAGE = 50;

    private const MAX_PER_PAGE = 200;

    public function __construct(
        private readonly PriceListService $list,
        private readonly ChequeEligibility $eligibility,
        private readonly PriceListPdf $pdf,
    ) {}

    /**
     * لیست قیمت PDF با **همهٔ** فیلترهای صفحه (جستجو، دسته، برند، موجودی، چکی، …)
     * و همان چیدمان دسته‌به‌دسته؛ همان قاعدهٔ دیدن قیمت چکی. بدون صفحه‌بندی: کل
     * فهرست (تا سقف ۱۰۰۰ ردیف).
     */
    public function pdf(Request $request): Response
    {
        $customer = $request->user()?->customer;
        $canView = $this->eligibility->canViewChequePrices($customer);
        $term = mb_substr(trim($request->string('q')->toString()), 0, 100);

        [$light] = $this->filtered($request, $customer?->group_id, $canView);

        $content = $this->pdf->render(
            $customer?->group_id,
            $term,
            $request->boolean('only_cheque'),
            $canView,
            $light,
        );

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $this->pdf->filename()),
        ]);
    }

    public function __invoke(Request $request): JsonResponse
    {
        $customer = $request->user()?->customer;
        $groupId = $customer?->group_id;
        $canView = $this->eligibility->canViewChequePrices($customer);

        $perPage = min(max(1, $request->integer('per_page', self::DEFAULT_PER_PAGE)), self::MAX_PER_PAGE);
        $page = max(1, $request->integer('page', 1));

        [$light, $facetPayload] = $this->filtered($request, $groupId, $canView);

        $total = count($light);
        $slice = array_slice($light, ($page - 1) * $perPage, $perPage);
        $items = $this->list->withBrands($this->list->present($slice, $groupId, $canView), $slice, $light);

        // دستهٔ هر ردیف، برای عنوان سرِ هر دسته در جدول.
        foreach ($items as $index => $item) {
            $category = $slice[$index]['category'];
            $items[$index]['category'] = $category === null ? null : ['id' => $category['id'], 'name' => $category['name']];
        }

        return ApiResponse::ok([
            'items' => $items,
            // فرانت ستون‌های ماه را از همین می‌سازد؛ ۰ یعنی هیچ کالایی چکی نیست.
            'max_months' => $this->list->maxMonths($light),
            'can_view_cheque_prices' => $canView,
            // خرید واقعی چکی برای این بیننده فعال است؟ (گروه مجاز و بدون چک برگشتی)
            'can_buy_cheque' => $this->eligibility->canSeeChequePrices($customer),
            'signed_in' => $customer !== null,
            'facets' => $facetPayload,
            // نوار دایره‌ای برندها بالای جدول.
            'brands' => $this->list->brandStrip($facetPayload['brands'] ?? []),
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * فهرست سبکِ فیلترشده با فیلترهای صفحه، گروه‌گروه بر اساس دسته و درون آن
     * برند، همراه فست‌ها؛ صفحه و PDF هر دو از همین می‌خوانند تا یکی باشند.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    private function filtered(Request $request, ?int $groupId, bool $canView): array
    {
        $term = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $onlyCheque = $request->boolean('only_cheque');

        $light = $this->list->lightList($groupId, $term, $onlyCheque);

        // فیلترها و فست‌ها روی فهرست سبک، به شکل کارت تا همان `CardFacets` جستجو را
        // بخورند؛ مدت چک فقط برای کسی که قیمت چکی را می‌بیند.
        $facets = CardFacets::fromRequest($request);
        $cards = array_map(static fn (array $row): array => [
            ...$row,
            'unit_price_rial' => $row['cash_rial'],
            'compare_at_rial' => $row['compare_at_rial'],
            'is_available' => $row['in_stock'],
            'cheque_available' => $row['cheque_days'] !== null,
            'cheque_price' => $canView && $row['cheque_days'] !== null ? ['max_cheque_days' => $row['cheque_days']] : null,
            '_cat' => $row['category_id'],
            '_brand' => $row['brand'],
        ], $light);

        $facetPayload = $facets->facets($cards);
        $kept = array_flip(array_map(
            static fn (array $card): string => $card['type'].':'.$card['id'],
            $facets->filter($cards),
        ));
        $light = array_values(array_filter(
            $light,
            static fn (array $row): bool => isset($kept[$row['type'].':'.$row['id']]),
        ));

        // گروه‌گروه بر اساس دسته و درون آن برند؛ تا گروه یک دسته در صفحه‌ها پشت هم بماند.
        return [$this->list->groupByCategory($light), $facetPayload];
    }
}
