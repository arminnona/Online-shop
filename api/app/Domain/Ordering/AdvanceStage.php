<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\RecordMovement;
use App\Domain\Inventory\StockMovementType;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Models\StockLot;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * بردن سفارش به مرحله بعد — با اثرهای انباری و مالی‌اش.
 *
 * نقشه گذارها در `OrderStage` است؛ اینجا **عوارض** هر گذار اجرا
 * می‌شود، و هر سه عارضه در همان لحظه‌ای هستند که معنا دارند:
 *
 *   • **ارسال:** رزرو به خروج واقعی تبدیل می‌شود. تا این لحظه کالا در
 *     انبار بود و فقط کنار گذاشته شده بود.
 *   • **لغو:** رزرو آزاد، اعتبار «در انتظار» برگشت، و پرداخت‌های
 *     تأییدشده برای استرداد علامت می‌خورند.
 *   • **بسته شدن:** اعتبار این خرید قابل استفاده می‌شود — تحویل شده و
 *     پولش آمده، پس سودی که اعتبار از آن کم شده قطعی است.
 *
 * **بررسی دسترسی اینجا نیست.** نقشه دسترسی هر مرحله در خود
 * `OrderStage` است و مسیر API آن را اعمال می‌کند؛ این کلاس از دستور و
 * صف هم صدا زده می‌شود که کاربری ندارند.
 *
 * @see docs/SPEC.md بخش ۱۳ — docs/DECISIONS.md تصمیم ۸۵
 */
final class AdvanceStage
{
    public function __construct(private readonly RecordMovement $record) {}

    public function __invoke(
        Order $order,
        OrderStage $target,
        ?string $note = null,
        ?int $userId = null,
        bool $allowUnclearedCheque = false,
    ): Order {
        return DB::transaction(function () use ($order, $target, $note, $userId, $allowUnclearedCheque): Order {
            // قفل ردیف سفارش: دو کارمند همزمان نباید یک سفارش را به دو
            // مرحله ببرند.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $from = $order->stage;

            if (! $from->canMoveTo($target)) {
                throw ApiException::conflict(
                    sprintf(
                        'سفارش در مرحله «%s» است و به «%s» نمی‌رود.',
                        $from->label(),
                        $target->label(),
                    ),
                    ErrorCode::CONFLICT,
                    ['allowed' => array_map(
                        fn (OrderStage $stage): string => $stage->value,
                        $from->nextStages(),
                    )],
                );
            }

            if ($target === OrderStage::Cancelled) {
                $this->requireReason($note);
            }

            if ($target === OrderStage::Shipped) {
                $this->assertShippable($order, $allowUnclearedCheque);
                $this->shipStock($order, $userId);
            }

            if ($target === OrderStage::Cancelled) {
                $this->releaseStock($order, $userId);
                $this->reverseCredit($order);
                $this->flagPaymentsForRefund($order);
            }

            if ($target === OrderStage::Closed) {
                $this->releaseCredit($order);
            }

            $order->update([
                'stage' => $target,
                'cancelled_at' => $target === OrderStage::Cancelled ? now() : $order->cancelled_at,
                'cancel_reason' => $target === OrderStage::Cancelled ? $note : $order->cancel_reason,
            ]);

            OrderStageChange::query()->create([
                'order_id' => $order->id,
                'from_stage' => $from,
                'to_stage' => $target,
                'note' => $note,
                'user_id' => $userId,
            ]);

            return $order;
        });
    }

    /**
     * لغو بی‌دلیل ثبت نمی‌شود.
     *
     * SPEC بخش ۱۱ برای هر تغییر مالکیت و موجودی دلیل می‌خواهد، و لغو
     * هم رزرو را آزاد و اعتبار را برمی‌گرداند. دیتابیس هم همین را
     * CHECK می‌کند؛ این بررسی برای پیام روشن است.
     */
    private function requireReason(?string $note): void
    {
        if ($note === null || trim($note) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای لغو سفارش دلیل اجباری است.',
                ['note' => ['دلیل لغو را بنویسید.']],
            );
        }
    }

    /**
     * ارسال، با قاعده چک نقد نشده.
     *
     * SPEC بخش ۱۴: اگر سفارش چک پاس‌نشده دارد، ارسال **فقط** برای
     * گروه‌هایی ممکن است که اجازه‌اش را دارند، و آن هم با تأیید صریح.
     * پس دو شرط لازم است و `allowUnclearedCheque` جای همان «پیام تأیید»
     * است — بدون آن، یک کلیک ناخواسته کالا را بی پول بیرون می‌فرستد.
     */
    private function assertShippable(Order $order, bool $allowUnclearedCheque): void
    {
        $uncleared = Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereNot('cheque_status', 'cleared')
            ->exists();

        if (! $uncleared) {
            return;
        }

        $order->loadMissing('group');

        if (! $order->group->ship_before_cheque_clears) {
            throw ApiException::conflict(
                'چک این سفارش نقد نشده و گروه این مشتری اجازه ارسال پیش از پاس شدن چک را ندارد.',
                ErrorCode::CHEQUE_NOT_ALLOWED,
            );
        }

        if (! $allowUnclearedCheque) {
            throw ApiException::conflict(
                'چک این سفارش نقد نشده است. برای ارسال باید صریحاً تأیید کنید.',
                ErrorCode::CHEQUE_NOT_ALLOWED,
                ['needs_confirmation' => true],
            );
        }
    }

    /**
     * رزرو را به خروج واقعی تبدیل می‌کند.
     *
     * یک حرکت به ازای هر تخصیص: هم موجودی کم می‌شود و هم رزرو آزاد.
     * دلیل اینکه یک حرکت است و نه دو، در `StockMovementType` نوشته شده.
     */
    private function shipStock(Order $order, ?int $userId): void
    {
        foreach ($this->allocations($order) as $allocation) {
            $lot = StockLot::query()
                ->whereKey($allocation->stock_lot_id)
                ->lockForUpdate()
                ->firstOrFail();

            ($this->record)(
                lot: $lot,
                type: StockMovementType::Ship,
                qty: -$allocation->qty,
                source: $order,
                userId: $userId,
            );
        }
    }

    /**
     * رزروها را آزاد می‌کند.
     *
     * فقط وقتی که سفارش **هنوز** رزرو داشته باشد: سفارش ارسال‌شده
     * رزروی ندارد و لغو هم نمی‌شود، ولی اگر روزی مسیری اضافه شود،
     * آزادسازی دوباره موجودی را از هوا زیاد می‌کرد.
     */
    private function releaseStock(Order $order, ?int $userId): void
    {
        if (! $order->stage->holdsReservation()) {
            return;
        }

        foreach ($this->allocations($order) as $allocation) {
            $lot = StockLot::query()
                ->whereKey($allocation->stock_lot_id)
                ->lockForUpdate()
                ->firstOrFail();

            ($this->record)(
                lot: $lot,
                type: StockMovementType::Release,
                qty: -$allocation->qty,
                source: $order,
                userId: $userId,
            );
        }
    }

    /**
     * اعتبار «در انتظار» این سفارش را برمی‌گرداند.
     *
     * ردیف‌ها حذف نمی‌شوند و وضعیتشان عوض می‌شود: دفتر اعتبار فقط-درج
     * است و مشتری باید بتواند ببیند چه شد.
     */
    private function reverseCredit(Order $order): void
    {
        CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('status', CreditStatus::Pending)
            ->update(['status' => CreditStatus::Reversed, 'updated_at' => now()]);
    }

    /**
     * اعتبار این خرید را قابل استفاده می‌کند.
     *
     * فقط در «بسته شدن»: تا کالا تحویل نشده و پولش نیامده، سودی که
     * اعتبار از آن کم شده قطعی نیست.
     */
    private function releaseCredit(Order $order): void
    {
        CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('status', CreditStatus::Pending)
            ->update(['status' => CreditStatus::Available, 'updated_at' => now()]);
    }

    /**
     * پرداخت‌های تأییدشده را برای استرداد علامت می‌زند.
     *
     * خودِ استرداد دستی است و بیرون سامانه انجام می‌شود؛ کاری که اینجا
     * می‌کنیم این است که حسابدار بداند چه مبلغی باید برگردد. یادداشت
     * روی پرداخت می‌نشیند و وضعیتش دست‌نخورده می‌ماند، چون «تأییدشده»
     * یک واقعیت گذشته است: پول آمده بود.
     */
    private function flagPaymentsForRefund(Order $order): void
    {
        Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Approved)
            ->each(function (Payment $payment): void {
                $payment->update([
                    'note' => trim(($payment->note ?? '').' [در انتظار استرداد]'),
                ]);
            });
    }

    /**
     * @return Collection<int, OrderAllocation>
     */
    private function allocations(Order $order): Collection
    {
        return OrderAllocation::query()
            ->whereIn('order_line_id', $order->lines()->select('id'))
            ->get();
    }
}
