<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Inventory\TransferOwnership;
use App\Domain\Ordering\ReassignAllocation;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\Owner;
use App\Models\OwnershipTransfer;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * دفتر مالکیت — SPEC بخش ۱۱: تخصیص‌های یک ردیف سفارش، جابجایی دستی
 * بینشان، و انتقال مستقیم موجودی بین دو شریک.
 */
class OwnershipController extends Controller
{
    public function __construct(
        private readonly ReassignAllocation $reassignAllocation,
        private readonly TransferOwnership $transferOwnership,
    ) {}

    /** تخصیص‌های یک ردیف سفارش، به همراه دسته و مالک هر کدام. */
    public function lineAllocations(OrderLine $line): JsonResponse
    {
        // ردیفی که سفارشش پیدا نشود (یتیم) دیده نمی‌شود، نه خطای ۵۰۰.
        $order = Order::query()->find($line->order_id);

        abort_if($order === null, 404);

        $allocations = OrderAllocation::query()
            ->where('order_line_id', $line->id)
            ->with(['owner', 'stockLot'])
            ->orderBy('id')
            ->get();

        return ApiResponse::ok([
            'order_line' => [
                'id' => $line->id,
                'order_id' => $order->id,
                'order_number' => $order->number,
                'item_name' => $line->item_name,
                'qty' => $line->qty,
                'returned_qty' => $line->returned_qty,
            ],
            'allocations' => $allocations->map(fn (OrderAllocation $allocation): array => [
                'id' => $allocation->id,
                'owner_id' => $allocation->owner_id,
                'owner_name' => $allocation->owner->name,
                'stock_lot_id' => $allocation->stock_lot_id,
                'qty' => $allocation->qty,
                'unit_cost_rial' => $allocation->unit_cost_rial,
                'net_share_rial' => $allocation->net_share_rial,
                'profit_rial' => $allocation->profit_rial,
                'commission_rial' => $allocation->commission_rial,
                'owner_profit_rial' => $allocation->owner_profit_rial,
            ])->all(),
        ]);
    }

    /** جابجایی دستی: تعدادی از یک تخصیص به دسته (و مالک) دیگر. */
    public function reassign(Request $request, OrderAllocation $allocation): JsonResponse
    {
        $validated = $request->validate([
            'to_stock_lot_id' => ['required', 'integer', 'exists:stock_lots,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'to_stock_lot_id.required' => 'دسته مقصد را انتخاب کنید.',
            'qty.required' => 'تعداد را وارد کنید.',
            'reason.required' => 'دلیل جابجایی را بنویسید.',
        ]);

        $toLot = StockLot::query()->findOrFail($validated['to_stock_lot_id']);

        $reassignment = ($this->reassignAllocation)(
            from: $allocation,
            toLot: $toLot,
            qty: $validated['qty'],
            reason: $validated['reason'],
            userId: $request->user()?->id,
        );

        return ApiResponse::created(['reassignment_id' => $reassignment->id]);
    }

    /** فهرست انتقال‌های مالکیت مستقیم، جدیدترین اول. */
    public function transfers(Request $request): JsonResponse
    {
        $query = OwnershipTransfer::query()->with(['product', 'fromOwner', 'toOwner']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        if ($request->filled('owner_id')) {
            $ownerId = $request->integer('owner_id');
            $query->where(fn ($inner) => $inner->where('from_owner_id', $ownerId)->orWhere('to_owner_id', $ownerId));
        }

        $transfers = $query->orderByDesc('id')->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $transfers->setCollection(
                $transfers->getCollection()->map(fn (OwnershipTransfer $transfer): array => [
                    'id' => $transfer->id,
                    'created_at' => $transfer->created_at->toIso8601String(),
                    'product_id' => $transfer->product_id,
                    'product_name' => $transfer->product->name,
                    'from_owner_id' => $transfer->from_owner_id,
                    'from_owner_name' => $transfer->fromOwner->name,
                    'to_owner_id' => $transfer->to_owner_id,
                    'to_owner_name' => $transfer->toOwner->name,
                    'qty' => $transfer->qty,
                    'unit_price_rial' => $transfer->unit_price_rial,
                    'reason' => $transfer->reason,
                ]),
            ),
        );
    }

    /** انتقال مستقیم موجودی یک مالک به مالک دیگر. */
    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_stock_lot_id' => ['required', 'integer', 'exists:stock_lots,id'],
            'to_owner_id' => ['required', 'integer', 'exists:owners,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_price_rial' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'from_stock_lot_id.required' => 'دسته مبدأ را انتخاب کنید.',
            'to_owner_id.required' => 'مالک مقصد را انتخاب کنید.',
            'qty.required' => 'تعداد را وارد کنید.',
            'unit_price_rial.required' => 'قیمت واحد انتقال را وارد کنید.',
            'reason.required' => 'دلیل انتقال را بنویسید.',
        ]);

        $fromLot = StockLot::query()->findOrFail($validated['from_stock_lot_id']);
        $toOwner = Owner::query()->findOrFail($validated['to_owner_id']);
        $product = Product::query()->findOrFail($fromLot->product_id);

        $transfer = ($this->transferOwnership)(
            product: $product,
            fromLot: $fromLot,
            toOwner: $toOwner,
            qty: $validated['qty'],
            unitPriceRial: $validated['unit_price_rial'],
            reason: $validated['reason'],
            userId: $request->user()?->id,
        );

        return ApiResponse::created(['transfer_id' => $transfer->id]);
    }
}
