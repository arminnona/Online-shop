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

    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly PriceListService $list,
        private readonly ChequeEligibility $eligibility,
        private readonly PriceListPdf $pdf,
    ) {}

    /**
     * لیست قیمت PDF با همان فیلترهای صفحه (`q`، `only_cheque`)؛ همان قاعدهٔ دیدن
     * قیمت چکی. بدون صفحه‌بندی: کل فهرست (تا سقف ۱۰۰۰ ردیف).
     */
    public function pdf(Request $request): Response
    {
        $customer = $request->user()?->customer;

        $content = $this->pdf->render(
            $customer?->group_id,
            mb_substr(trim($request->string('q')->toString()), 0, 100),
            $request->boolean('only_cheque'),
            $this->eligibility->canViewChequePrices($customer),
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
        $term = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $onlyCheque = $request->boolean('only_cheque');

        $light = $this->list->lightList($groupId, $term, $onlyCheque);

        // فیلترها و فست‌ها روی فهرست سبک. قیمت همهٔ ردیف‌ها حساب نشده (فقط ردیف‌های
        // همین صفحه قیمت می‌خورند)، پس فیلتر و نمودار قیمت اینجا نیست. ردیف‌ها به
        // شکل کارت درمی‌آیند تا همان `CardFacets` جستجو و خرید اعتباری را بخورند؛
        // مدت چک فقط برای کسی که قیمت چکی را می‌بیند.
        $facets = CardFacets::fromRequest($request);
        $cards = array_map(static fn (array $row): array => [
            ...$row,
            'unit_price_rial' => 0,
            'compare_at_rial' => null,
            'is_available' => $row['in_stock'],
            'cheque_available' => $row['cheque_days'] !== null,
            'cheque_price' => $canView && $row['cheque_days'] !== null ? ['max_cheque_days' => $row['cheque_days']] : null,
            '_cat' => $row['category_id'],
            '_brand' => $row['brand'],
        ], $light);

        $facetPayload = $facets->facets($cards, withPrice: false);
        $kept = array_flip(array_map(
            static fn (array $card): string => $card['type'].':'.$card['id'],
            $facets->filter($cards),
        ));
        $light = array_values(array_filter(
            $light,
            static fn (array $row): bool => isset($kept[$row['type'].':'.$row['id']]),
        ));

        $total = count($light);
        $slice = array_slice($light, ($page - 1) * $perPage, $perPage);

        return ApiResponse::ok([
            'items' => $this->list->present($slice, $groupId, $canView),
            // فرانت ستون‌های ماه را از همین می‌سازد؛ ۰ یعنی هیچ کالایی چکی نیست.
            'max_months' => $this->list->maxMonths($light),
            'can_view_cheque_prices' => $canView,
            // خرید واقعی چکی برای این بیننده فعال است؟ (گروه مجاز و بدون چک برگشتی)
            'can_buy_cheque' => $this->eligibility->canSeeChequePrices($customer),
            'signed_in' => $customer !== null,
            'facets' => $facetPayload,
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]);
    }
}
