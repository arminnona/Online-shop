<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Domain\Inventory\RecordMovement;
use App\Domain\Inventory\StockMovementType;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderAllocationReassignment;
use App\Models\OrderLine;
use App\Models\Owner;
use App\Models\StockLot;
use App\Support\ErrorCode;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * جابجایی دستی دفتر مالکیت — SPEC بخش ۱۱: «این N عدد را از مالک دیگری
 * حساب کن». تعدادی از یک تخصیص موجود به دسته (و احتمالاً مالک) دیگری
 * منتقل می‌شود و سود، کارمزد و اعتبار همان ردیف **دوباره** حساب
 * می‌شوند.
 *
 * **محدودیت آگاهانه:** فقط تا قبل از ارسال ممکن است (موجودی هنوز رزرو
 * است، نه خارج‌شده) — دقیقاً مرز همان قاعده‌ای که لغو سفارش دارد
 * (`OrderStage::hasShipped`)؛ پس از ارسال، برگرداندن کالا «مرجوعی» است.
 *
 * @see docs/SPEC.md بخش ۱۱ — docs/ACCOUNTING.md بخش ۵ و ۶
 */
final class ReassignAllocation
{
    public function __construct(
        private readonly RecordMovement $record,
        private readonly RecomputeLineAccounting $recompute,
    ) {}

    public function __invoke(
        OrderAllocation $from,
        StockLot $toLot,
        int $qty,
        string $reason,
        ?int $userId = null,
    ): OrderAllocationReassignment {
        if ($qty <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تعداد جابجایی باید بیشتر از صفر باشد.',
            );
        }

        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'دلیل جابجایی را بنویسید.',
                ['reason' => ['دلیل را وارد کنید.']],
            );
        }

        return DB::transaction(function () use ($from, $toLot, $qty, $reason, $userId): OrderAllocationReassignment {
            /*
             | قفل: اول سفارش، بعد ردیف و تخصیص، بعد دسته‌ها به ترتیب
             | شناسه. هر چه فراخوان در دست دارد (تخصیص، مرحله سفارش) ممکن
             | است قدیمی باشد؛ بعد از قفل دوباره خوانده می‌شوند.
             */
            $lineId = (int) OrderAllocation::query()->whereKey($from->id)->value('order_line_id');
            $orderId = (int) OrderLine::query()->whereKey($lineId)->value('order_id');

            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $line = OrderLine::query()->whereKey($lineId)->lockForUpdate()->firstOrFail();
            $order->load('customer.group');

            /** @var OrderAllocation $from */
            $from = OrderAllocation::query()->whereKey($from->id)->lockForUpdate()->firstOrFail();

            // رزرو فقط تا قبل از ارسال هست؛ سفارش لغوشده هم رزروی
            // ندارد و جابجایی‌اش رزروِ آزادشده را از نو می‌گرفت.
            if (! $order->stage->holdsReservation()) {
                throw ApiException::conflict(
                    $order->stage->hasShipped()
                        ? 'این سفارش ارسال شده؛ جابجایی دستی دیگر ممکن نیست. از «مرجوعی» استفاده کنید.'
                        : 'این سفارش رزروی ندارد (لغو شده)؛ جابجایی دستی ممکن نیست.',
                    ErrorCode::CONFLICT,
                );
            }

            if ($qty > $from->qty) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    sprintf('تعداد باید بین ۱ و %s باشد.', $from->qty),
                );
            }

            if ($toLot->id === $from->stock_lot_id) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'دسته مقصد نمی‌تواند همان دسته فعلی باشد.',
                );
            }

            $lockedLots = StockLot::query()
                ->whereIn('id', [$from->stock_lot_id, $toLot->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $fromLot = $lockedLots->get($from->stock_lot_id) ?? throw ApiException::conflict('دسته مبدأ پیدا نشد.', ErrorCode::CONFLICT);
            $toLot = $lockedLots->get($toLot->id) ?? throw ApiException::conflict('دسته مقصد پیدا نشد.', ErrorCode::CONFLICT);

            // کالای دسته مقصد باید همان کالای تخصیص باشد؛ وگرنه موجودی و
            // قیمت خرید یک کالای دیگر روی این ردیف می‌نشست.
            if ($toLot->product_id !== $fromLot->product_id) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'دسته مقصد باید از همان کالای تخصیص باشد.',
                    ['to_stock_lot_id' => ['دسته مقصد کالای دیگری است.']],
                );
            }

            // رزرو قبلی آزاد و روی دسته تازه دوباره رزرو می‌شود.
            ($this->record)(lot: $fromLot, type: StockMovementType::Release, qty: -$qty, reason: $reason, source: $order, userId: $userId);

            if ($toLot->free() < $qty) {
                throw ApiException::conflict(
                    sprintf('فقط %s عدد از دسته مقصد آزاد است.', $toLot->free()),
                    ErrorCode::INSUFFICIENT_STOCK,
                );
            }

            ($this->record)(lot: $toLot, type: StockMovementType::Reserve, qty: $qty, source: $order, userId: $userId);

            $toOwner = Owner::query()->findOrFail($toLot->owner_id);

            // تقسیم net تخصیص قبلی بین بخش جابجاشده و باقیمانده، با
            // بزرگ‌ترین باقیمانده — همان روش ACCOUNTING برای تقسیم‌های
            // صحیح‌عددی.
            $remainingQty = $from->qty - $qty;
            [$movedNet, $remainingNet] = $remainingQty > 0
                ? Money::split($from->net_share_rial, [$qty, $remainingQty])
                : [$from->net_share_rial, 0];

            if ($remainingQty > 0) {
                $remainingCost = $remainingQty * $from->unit_cost_rial;
                $remainingProfit = $remainingNet - $remainingCost;
                $remainingCommission = $from->owner_type === OwnerType::Core
                    ? 0
                    : Money::percentFloor(max(0, $remainingProfit), $from->commission_rate_bp);

                $from->update([
                    'qty' => $remainingQty,
                    'net_share_rial' => $remainingNet,
                    'cost_rial' => $remainingCost,
                    'profit_rial' => $remainingProfit,
                    'commission_rial' => $remainingCommission,
                    'owner_profit_rial' => $remainingProfit - $remainingCommission,
                ]);
            } else {
                $from->delete();
            }

            $movedCost = $qty * $toLot->unit_cost_rial;
            $movedProfit = $movedNet - $movedCost;
            $movedCommission = $toOwner->type === OwnerType::Regular
                ? Money::percentFloor(max(0, $movedProfit), $toOwner->commission_rate_bp)
                : 0;

            OrderAllocation::query()->create([
                'order_line_id' => $line->id,
                'order_line_share_id' => $from->order_line_share_id,
                'stock_lot_id' => $toLot->id,
                'owner_id' => $toOwner->id,
                'qty' => $qty,
                'owner_type' => $toOwner->type->value,
                'commission_rate_bp' => $toOwner->commission_rate_bp,
                'unit_cost_rial' => $toLot->unit_cost_rial,
                'net_share_rial' => $movedNet,
                'cost_rial' => $movedCost,
                'profit_rial' => $movedProfit,
                'commission_rial' => $movedCommission,
                'owner_profit_rial' => $movedProfit - $movedCommission,
            ]);

            ($this->recompute)($line, $order);

            return OrderAllocationReassignment::query()->create([
                'order_line_id' => $line->id,
                'from_stock_lot_id' => $fromLot->id,
                'from_owner_id' => $from->owner_id,
                'to_stock_lot_id' => $toLot->id,
                'to_owner_id' => $toOwner->id,
                'qty' => $qty,
                'reason' => $reason,
                'created_by' => $userId,
            ]);
        });
    }
}
