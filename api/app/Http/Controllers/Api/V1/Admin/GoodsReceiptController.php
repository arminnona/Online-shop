<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Inventory\ReceiveGoods;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Owner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * رسیدهای ورود کالا.
 *
 * فقط فهرست، نمایش و ثبت. **ویرایش و حذف ندارد**: رسید ثبت‌شده موجودی
 * ساخته و حرکت ثبت کرده، و عوض کردنش یعنی عوض کردن تاریخ. اشتباه با
 * «اصلاح موجودی» و دلیل درست می‌شود.
 *
 * @see docs/SPEC.md بخش ۹
 */
class GoodsReceiptController extends Controller
{
    public function __construct(private readonly ReceiveGoods $receiveGoods) {}

    public function index(Request $request): JsonResponse
    {
        $receipts = GoodsReceipt::query()
            ->with(['lines', 'creator'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $receipts->setCollection(
                $receipts->getCollection()->map(
                    fn (GoodsReceipt $receipt): array => [
                        'id' => $receipt->id,
                        'received_at' => $receipt->received_at->toIso8601String(),
                        'note' => $receipt->note,
                        'created_by_name' => $receipt->creator?->name,
                        'line_count' => $receipt->lines->count(),
                        'total_qty' => (int) $receipt->lines->sum('qty'),
                        'total_cost_rial' => $receipt->totalCostRial(),
                    ],
                ),
            ),
        );
    }

    public function show(GoodsReceipt $receipt): JsonResponse
    {
        $receipt->load(['lines.product.unit', 'lines.owner', 'creator']);

        return ApiResponse::ok([
            'receipt' => [
                'id' => $receipt->id,
                'received_at' => $receipt->received_at->toIso8601String(),
                'note' => $receipt->note,
                'created_by_name' => $receipt->creator?->name,
                'total_cost_rial' => $receipt->totalCostRial(),
                'lines' => $receipt->lines->map(fn (GoodsReceiptLine $line): array => [
                    'id' => $line->id,
                    'product_id' => $line->product_id,
                    'product_name' => $line->product->name,
                    'unit_symbol' => $line->product->unit?->symbol,
                    'owner_id' => $line->owner_id,
                    'owner_name' => $line->owner->name,
                    'stock_lot_id' => $line->stock_lot_id,
                    'qty' => $line->qty,
                    'unit_cost_rial' => $line->unit_cost_rial,
                    'total_cost_rial' => $line->qty * $line->unit_cost_rial,
                    'batch_no' => $line->batch_no,
                    'expires_at' => $line->expires_at?->toDateString(),
                ])->all(),
            ],
        ]);
    }

    public function store(GoodsReceiptRequest $request): JsonResponse
    {
        $receipt = ($this->receiveGoods)(
            lines: $request->lines(),
            receivedAt: $request->input('received_at'),
            note: $request->input('note'),
            userId: $request->user()?->id,
        );

        return ApiResponse::created(['receipt' => ['id' => $receipt->id]]);
    }

    /**
     * فهرست مالک‌ها برای فرم رسید.
     *
     * کالاها اینجا نمی‌آیند: فهرستشان بلند است و فرم با جستجوی
     * `admin/products` پرشان می‌کند.
     */
    public function formOptions(): JsonResponse
    {
        return ApiResponse::ok([
            'owners' => Owner::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(fn (Owner $owner): array => [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'type_label' => $owner->type->label(),
                ])->all(),
        ]);
    }
}
