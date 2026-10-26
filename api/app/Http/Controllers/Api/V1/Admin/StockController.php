<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Excel\SpreadsheetIO;
use App\Domain\Identity\Permissions;
use App\Domain\Inventory\AdjustStock;
use App\Domain\Inventory\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ApiResponse;
use App\Support\Digits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * موجودی: فهرست کالاها، دسته‌های هر کالا، حرکت‌ها و اصلاح.
 *
 * فهرست روی **محصول** است نه دسته: انباردار «چند تا داریم» را می‌پرسد،
 * و دسته‌ها جواب همان سؤال در سطح پایین‌ترند. برای همین دسته‌ها زیر هر
 * محصول و با یک درخواست جدا می‌آیند.
 *
 * @see docs/SPEC.md بخش ۹
 */
class StockController extends Controller
{
    public function __construct(private readonly AdjustStock $adjustStock) {}

    /**
     * موجودی به تفکیک محصول.
     *
     * جمع‌ها با یک پرسش و در خود دیتابیس حساب می‌شوند. محصولی که هیچ
     * دسته‌ای ندارد هم می‌آید (با صفر)، چون «موجودی صفر» همان خبری است
     * که انباردار دنبالش است — غیبت محصول از فهرست، سؤال را بی‌جواب
     * می‌گذارد.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->with(['unit'])
            ->notArchived()
            ->search($request->string('q')->toString())
            ->leftJoin('stock_lots', 'stock_lots.product_id', '=', 'products.id')
            ->groupBy('products.id')
            ->select('products.*')
            ->selectRaw('COALESCE(SUM(stock_lots.qty_on_hand), 0) AS stock_on_hand')
            ->selectRaw('COALESCE(SUM(stock_lots.qty_reserved), 0) AS stock_reserved')
            ->selectRaw('COALESCE(SUM(stock_lots.qty_on_hand * stock_lots.unit_cost_rial), 0) AS stock_value_rial');

        // «فقط کمبودها»: آستانه هر محصول خودش تعیین می‌کند، پس مقایسه
        // باید در SQL و با ستون آستانه باشد، نه با یک عدد ثابت. «آزاد» همان
        // `free` پایین است (کنارگذاشته برای پکیج هم کم می‌شود)، تا فیلتر و
        // برچسب `is_low` یک چیز بگویند.
        if ($request->boolean('low_stock')) {
            $query->havingRaw(
                'GREATEST(COALESCE(SUM(stock_lots.qty_on_hand - stock_lots.qty_reserved), 0) - products.reserved_for_packages, 0) <= products.low_stock_threshold'
            )->groupBy('products.low_stock_threshold', 'products.reserved_for_packages');
        }

        $costs = $this->canSeeCosts($request);

        $products = $query
            ->orderBy('products.name')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $products->setCollection(
                $products->getCollection()->map(function (Product $product) use ($costs): array {
                    $onHand = (int) $product->getAttribute('stock_on_hand');
                    $reserved = (int) $product->getAttribute('stock_reserved');

                    // آزاد برای **فروش تکی**: کنارگذاشته‌شده برای پکیج هم
                    // کم می‌شود. دو معنای «آزاد» در FreeStock توضیح داده
                    // شده و قاطی کردنشان فروش اضافه می‌سازد.
                    $free = max(0, $onHand - $reserved - $product->reserved_for_packages);

                    return array_filter([
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'unit_symbol' => $product->unit?->symbol,
                        'on_hand' => $onHand,
                        'reserved' => $reserved,
                        'reserved_for_packages' => $product->reserved_for_packages,
                        'free' => $free,
                        'low_stock_threshold' => $product->low_stock_threshold,
                        'is_low' => $free <= $product->low_stock_threshold,
                        'value_rial' => $costs ? (int) $product->getAttribute('stock_value_rial') : null,
                    ], fn ($v, $k) => $k !== 'value_rial' || $costs, ARRAY_FILTER_USE_BOTH);
                }),
            ),
        );
    }

    /** دسته‌های موجودی یک محصول، به ترتیب نوبت مالک و اول‌ورود. */
    public function lots(Request $request, Product $product): JsonResponse
    {
        $costs = $this->canSeeCosts($request);
        $lots = StockLot::query()
            ->with('owner')
            ->where('stock_lots.product_id', $product->id)
            ->join('owners', 'owners.id', '=', 'stock_lots.owner_id')
            ->orderBy('owners.sort')
            ->orderBy('owners.id')
            ->orderBy('stock_lots.id')
            ->select('stock_lots.*')
            ->get();

        $product->load('unit');

        return ApiResponse::ok([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'unit_symbol' => $product->unit?->symbol,
                'reserved_for_packages' => $product->reserved_for_packages,
            ],
            'lots' => $lots->map(fn (StockLot $lot): array => [
                'id' => $lot->id,
                ...($costs ? [
                    'owner_id' => $lot->owner_id,
                    'owner_name' => $lot->owner->name,
                    'unit_cost_rial' => $lot->unit_cost_rial,
                ] : []),
                'qty_on_hand' => $lot->qty_on_hand,
                'qty_reserved' => $lot->qty_reserved,
                'free' => $lot->free(),
                'batch_no' => $lot->batch_no,
                'expires_at' => $lot->expires_at?->toDateString(),
            ])->all(),
        ]);
    }

    /**
     * حرکت‌های موجودی.
     *
     * جدیدترین اول. این فهرست هیچ‌وقت ویرایش یا حذف نمی‌پذیرد؛ دلیلش در
     * migration جدول نوشته شده.
     */
    public function movements(Request $request): JsonResponse
    {
        $costs = $this->canSeeCosts($request);
        $query = StockMovement::query()->with(['product', 'owner']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('owner_id')) {
            $query->where('owner_id', $request->integer('owner_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        $movements = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $movements->setCollection(
                $movements->getCollection()->map(fn (StockMovement $movement): array => [
                    'id' => $movement->id,
                    'created_at' => $movement->created_at->toIso8601String(),
                    'type' => $movement->type->value,
                    'type_label' => $movement->type->label(),
                    'product_id' => $movement->product_id,
                    'product_name' => $movement->product->name,
                    ...($costs ? [
                        'owner_name' => $movement->owner->name,
                        'unit_cost_rial' => $movement->unit_cost_rial,
                    ] : []),
                    'stock_lot_id' => $movement->stock_lot_id,
                    'qty' => $movement->qty,
                    'reason' => $movement->reason,
                ]),
            ),
            ['types' => $this->movementTypes()],
        );
    }

    /**
     * اصلاح موجودی یک دسته. دلیل اجباری است.
     */
    public function adjust(Request $request, StockLot $lot): JsonResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'delta.required' => 'تعداد اصلاح را وارد کنید.',
            'reason.required' => 'دلیل اصلاح را بنویسید.',
            'reason.min' => 'دلیل را کامل‌تر بنویسید.',
        ]);

        // «‎-۵» و «+5» و «5» هر سه باید عدد علامت‌دار شوند.
        $delta = (int) preg_replace('/[^0-9-]/', '', Digits::toLatin($validated['delta']));

        $movement = ($this->adjustStock)(
            lot: $lot,
            delta: $delta,
            reason: $validated['reason'],
            userId: $request->user()?->id,
        );

        $lot->refresh();

        return ApiResponse::ok([
            'movement_id' => $movement->id,
            'lot' => [
                'id' => $lot->id,
                'qty_on_hand' => $lot->qty_on_hand,
                'qty_reserved' => $lot->qty_reserved,
                'free' => $lot->free(),
            ],
        ]);
    }

    /**
     * ارزش موجودی به قیمت خرید، به تفکیک مالک — گزارش بخش ۱۹ SPEC.
     */
    /**
     * ارزش موجودی به قیمت خرید، به تفکیک مالک — همین لحظه، پس بازهٔ تاریخ ندارد.
     * با `?export=1` اکسل همین جدول (SPEC بخش ۱۹: همهٔ گزارش‌ها خروجی اکسل دارند).
     */
    public function byOwner(Request $request): JsonResponse|StreamedResponse
    {
        $rows = DB::table('stock_lots')
            ->join('owners', 'owners.id', '=', 'stock_lots.owner_id')
            ->groupBy('owners.id', 'owners.name', 'owners.sort')
            ->orderBy('owners.sort')
            ->orderBy('owners.id')
            ->select('owners.id', 'owners.name')
            ->selectRaw('SUM(stock_lots.qty_on_hand) AS on_hand')
            ->selectRaw('SUM(stock_lots.qty_reserved) AS reserved')
            ->selectRaw('SUM(stock_lots.qty_on_hand * stock_lots.unit_cost_rial) AS value_rial')
            ->get();

        $data = $rows->map(fn (object $row): array => [
            'owner_id' => (int) $row->id,
            'owner_name' => (string) $row->name,
            'on_hand' => (int) $row->on_hand,
            'reserved' => (int) $row->reserved,
            'value_rial' => (int) $row->value_rial,
        ])->all();

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'inventory-value.xlsx',
                ['مالک', 'موجودی', 'رزرو', 'ارزش به قیمت خرید (ریال)'],
                array_map(fn (array $row): array => [$row['owner_name'], $row['on_hand'], $row['reserved'], $row['value_rial']], $data),
            );
        }

        return ApiResponse::ok($data);
    }

    /** بهای تمام‌شده، ارزش موجودی و نام مالک فقط با inventory.view_costs. */
    private function canSeeCosts(Request $request): bool
    {
        return (bool) $request->user()?->can(Permissions::INVENTORY_VIEW_COSTS);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function movementTypes(): array
    {
        return array_map(
            fn (StockMovementType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            StockMovementType::cases(),
        );
    }
}
