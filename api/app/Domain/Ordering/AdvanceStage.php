<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\RecordMovement;
use App\Domain\Inventory\StockMovementType;
use App\Domain\Loyalty\OrderPoints;
use App\Domain\Loyalty\SyncBouncePenalties;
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
 *   • **لغو:** رزرو آزاد، اعتبار «در انتظار» برگشت، اعتباری که روی
 *     همین سفارش خرج شده به مشتری برمی‌گردد، پرداخت‌های در انتظار بررسی
 *     رد می‌شوند و پرداخت‌های تأییدشده برای استرداد علامت می‌خورند.
 *   • **بسته شدن:** اعتبار این خرید قابل استفاده می‌شود — تحویل شده و
 *     پولش آمده، پس سودی که اعتبار از آن کم شده قطعی است. ارسال و
 *     بستن هر دو بدهی را **دوباره** می‌سنجند: چکی که بعد از تأیید
 *     برگشت خورده بدهی را برمی‌گرداند و نباید کالا را بی‌پول بیرون ببرد.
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
    ): Order {
        return DB::transaction(function () use ($order, $target, $note, $userId): Order {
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

            // سفارش چکی از مرحله‌های پرداخت بیرون نمی‌رود مگر هر دو سمتش
            // (چک و نقد) تأیید شده باشد؛ پیام، سمت کم را می‌گوید.
            if ($this->leavesPaymentStages($target)) {
                $this->assertBothSidesApproved($order);
            }

            if ($target === OrderStage::Confirmed) {
                $this->assertConfirmable($order);
            }

            if ($target === OrderStage::Shipped) {
                $this->assertShippable($order);
                $this->shipStock($order, $userId);
            }

            if ($target === OrderStage::Cancelled) {
                // جریمه‌ی چک برگشتیِ این سفارش تا همین لحظه ثبت شود و
                // امتیازِ خریدی که داده شده بود پس گرفته شود.
                app(SyncBouncePenalties::class)->catchUpOrder($order->id);
                app(OrderPoints::class)->reverseForCancel($order);

                $this->releaseStock($order, $userId);
                $this->reverseCredit($order);
                $this->refundSpentCredit($order);
                $this->rejectPendingPayments($order, $userId);
                $this->flagPaymentsForRefund($order);
            }

            if ($target === OrderStage::Closed) {
                $this->assertClosable($order);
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
        }, 3);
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

    /** گذار به «تأییدشده» یا هر مرحله‌ی بعد از آن (به‌جز لغو). */
    private function leavesPaymentStages(OrderStage $target): bool
    {
        return in_array($target, [
            OrderStage::Confirmed,
            OrderStage::Picking,
            OrderStage::Packing,
            OrderStage::Shipped,
            OrderStage::Delivered,
            OrderStage::Closed,
        ], true);
    }

    /**
     * سفارش چکی: چک **و** پرداخت نقدی هر دو باید تأییدشده باشند.
     *
     * چک تأییدشده کافی است و لازم نیست پاس شده باشد. بدهی صفر (مثلاً
     * بعد از برگشت چک که با پرداخت دیگری تسویه شده) هم همین را برآورده
     * می‌کند. چک‌های ردشده و برگشتی هیچ‌کدام در جمع نمی‌آیند.
     */
    private function assertBothSidesApproved(Order $order): void
    {
        if (! $order->isChequeOrder() || $order->outstandingRial() <= 0) {
            return;
        }

        $missing = [];

        if ($order->approvedRial(false) < $order->cashPortionRial()) {
            $missing[] = 'پرداخت نقدی هنوز تأیید نشده';
        }

        if ($order->approvedRial(true) < $order->cheque_portion_rial) {
            $missing[] = 'چک هنوز ثبت یا تأیید نشده';
        }

        if ($missing === []) {
            return;
        }

        throw ApiException::conflict(
            implode('؛ ', $missing).'. سفارش چکی باید هم چک و هم پرداخت نقدی‌اش تأیید شده باشد.',
            ErrorCode::CONFLICT,
            [
                'cheque_due_rial' => $order->chequeDueRial(),
                'cash_due_rial' => $order->cashDueRial(),
            ],
        );
    }

    /**
     * تأیید سفارش، فقط وقتی بدهی‌اش صفر شده باشد.
     *
     * این گذار دیگر با دکمه کارمند انجام نمی‌شود — کارمند فیش و چک را
     * در صفحه «پرداخت‌ها» تأیید می‌کند و همان تأیید، اگر بدهی را صفر
     * کرده باشد، خودش سفارش را به اینجا می‌برد (`ReviewPayment`). این
     * بررسی همان قاعده را از مسیر دستی هم می‌گیرد: حتی کسی با دسترسی
     * «تأیید سفارش»، سفارش بدهکار را دستی تأیید نمی‌کند.
     */
    private function assertConfirmable(Order $order): void
    {
        if ($order->outstandingRial() > 0) {
            throw ApiException::conflict(
                'این سفارش هنوز بدهی دارد؛ ابتدا پرداختش را در صفحه «پرداخت‌ها و چک‌ها» تأیید کنید.',
                ErrorCode::CONFLICT,
            );
        }
    }

    /**
     * ارسال: فقط بدهی صفر.
     *
     * ارسال با چک پاس‌نشده برای **همه** مجاز است و تأیید جدا نمی‌خواهد؛
     * ریسکش را سقف چک (`ChequeExposure`) و جریمه‌ی چک برگشتی می‌پوشانند.
     * سفارشِ در انتظار تسویه‌ی چک همین «ارسال‌شده/تحویل‌شده با چک نقدنشده»
     * است و مرحله‌ی جدا ندارد (`Order::scopeAwaitingChequeSettlement`).
     */
    private function assertShippable(Order $order): void
    {
        // تأیید سفارش بدهی صفر می‌خواست، ولی بعدش چک می‌تواند برگردد
        // (`UpdateChequeStatus`) و بدهی را دوباره بسازد.
        $this->assertNoDebt($order, 'ارسال');
    }

    /**
     * بستن سفارش: بدهی صفر و هیچ چک نقدنشده‌ای.
     *
     * بسته شدن یعنی «تحویل + تسویه کامل»، و همین لحظه اعتبار خرید قابل
     * خرج می‌شود؛ پس برخلاف ارسال، برای بستن باید منتظر پاس شدن چک ماند.
     */
    private function assertClosable(Order $order): void
    {
        $this->assertNoDebt($order, 'بستن');

        $uncleared = Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereNot('cheque_status', 'cleared')
            ->exists();

        if ($uncleared) {
            throw ApiException::conflict(
                'چک این سفارش هنوز نقد نشده؛ پس از پاس شدن چک سفارش را ببندید.',
                ErrorCode::CHEQUE_NOT_ALLOWED,
            );
        }
    }

    private function assertNoDebt(Order $order, string $action): void
    {
        if ($order->outstandingRial() > 0) {
            throw ApiException::conflict(
                sprintf('این سفارش بدهی دارد (مثلاً چک برگشت‌خورده)؛ پیش از %s پرداخت را تسویه کنید.', $action),
                ErrorCode::CONFLICT,
                ['outstanding_rial' => $order->outstandingRial()],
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
     * اعتباری که روی همین سفارش خرج شده بود، به مشتری برمی‌گردد.
     *
     * پرداخت با اعتبار یک ردیف منفیِ «مصرف» ساخته بود؛ لغو سفارش آن را
     * دست نمی‌زند (دفتر فقط-درج است) و به‌جایش یک ردیف **مثبتِ**
     * «بازگشت» می‌سازد، تا مانده قابل‌خرج مشتری دوباره بالا بیاید.
     * هزینه‌اش از سود شریک کم نمی‌شود: هزینه اعتبار از لحظه کسب حساب
     * شده بود، نه خرج.
     */
    private function refundSpentCredit(Order $order): void
    {
        $already = CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('source', CreditSource::Refund)
            ->exists();

        if ($already) {
            return;
        }

        $spent = abs((int) CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('source', CreditSource::Spend)
            ->where('status', CreditStatus::Available)
            ->sum('amount_rial'));

        if ($spent === 0) {
            return;
        }

        CreditEntry::query()->create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'order_line_id' => null,
            'source' => CreditSource::Refund,
            'status' => CreditStatus::Available,
            'amount_rial' => $spent,
            'reason' => sprintf('بازگشت اعتبار خرج‌شده سفارش لغوشده %s', $order->number),
        ]);
    }

    /**
     * پرداخت‌هایی که هنوز بررسی نشده‌اند، با لغو سفارش رد می‌شوند —
     * وگرنه حسابدار می‌توانست بعداً فیشِ سفارش لغوشده را «تأیید» کند.
     */
    private function rejectPendingPayments(Order $order, ?int $userId): void
    {
        Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Pending)
            ->each(function (Payment $payment) use ($userId): void {
                $payment->update([
                    'status' => PaymentStatus::Rejected,
                    'reject_reason' => 'سفارش لغو شد.',
                    'reviewed_by' => $userId,
                    'reviewed_at' => now(),
                ]);
            });
    }

    /**
     * اعتبار این خرید را قابل استفاده می‌کند.
     *
     * فقط در «بسته شدن»: تا کالا تحویل نشده و پولش نیامده، سودی که
     * اعتبار از آن کم شده قطعی نیست.
     */
    private function releaseCredit(Order $order): void
    {
        // دفاع دوم، علاوه بر `assertClosable`: اعتبار هرگز با بدهی باز
        // قابل خرج نمی‌شود.
        if ($order->outstandingRial() > 0) {
            return;
        }

        // انقضا از لحظه **آزاد شدن** شمرده می‌شود، نه ثبت سفارش: اعتباری
        // که هنوز قابل خرج نبود نباید در انتظار بسوزد.
        $order->loadMissing('group');
        $days = $order->group->default_credit_expiry_days;

        CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('status', CreditStatus::Pending)
            ->update([
                'status' => CreditStatus::Available,
                'expires_at' => $days === null ? null : now()->addDays($days),
                'updated_at' => now(),
            ]);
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
            // پرداخت با اعتبار از خود دفتر اعتبار برمی‌گردد
            // (`refundSpentCredit`)، نه استرداد بیرونی.
            ->whereNot('method', PaymentMethod::Credit)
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
        // به ترتیب دسته و سپس شناسه: قفل دسته‌ها همیشه با یک ترتیب
        // گرفته می‌شود و دو سفارش هم‌زمان به بن‌بست نمی‌خورند.
        $allocations = OrderAllocation::query()
            ->whereIn('order_line_id', $order->lines()->select('id'))
            ->orderBy('stock_lot_id')
            ->orderBy('id')
            ->get();

        if ($allocations->isNotEmpty()) {
            StockLot::query()
                ->whereIn('id', $allocations->pluck('stock_lot_id')->unique()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');
        }

        return $allocations;
    }
}
