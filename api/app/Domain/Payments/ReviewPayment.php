<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Loyalty\SyncBouncePenalties;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\RecognizeOrderEarnings;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentChequeEvent;
use App\Support\ErrorCode;
use App\Support\Fa;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * تأیید یا رد یک پرداخت، و به‌روز کردن مبلغ پرداخت‌شده سفارش.
 *
 * `paid_rial` روی سفارش یک جمعِ **نگه‌داشته‌شده** است، نه منبع حقیقت:
 * هر بار از صفر و از جمع پرداخت‌های تأییدشده حساب می‌شود، نه با
 * کم‌و‌زیاد کردن. دلیلش این است که تأیید و رد و تغییر مبلغ همه ممکن‌اند
 * و افزایش تدریجی، اولین جایی است که عدد از تاریخچه‌اش جدا می‌افتد.
 *
 * **وضعیت چک اینجا عوض نمی‌شود.** تأیید پرداخت یعنی حسابدار چک را دیده
 * و پذیرفته؛ پاس شدن یک رویداد بانکی بعدی است (`UpdateChequeStatus`).
 *
 * **تأیید، وقتی بدهی را صفر کند، خودش سفارش را تأیید می‌کند.** پیش از
 * این کارمند جدا دکمه «تأیید سفارش» را هم می‌زد — یعنی می‌شد سفارشی
 * بدهکار را دستی تأیید کرد. حالا مسیر ورود به «تأییدشده» فقط همین‌جاست
 * (خواسته کاربر، ۱۴۰۵/۰۷/۱۲): صفحه سفارش‌ها فقط مراحل بعد از پرداخت را
 * نشان می‌دهد.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
final class ReviewPayment
{
    public function __construct(
        private readonly AdvanceStage $advanceStage,
        private readonly Settings $settings,
    ) {}

    public function approve(Payment $payment, ?int $userId = null): Payment
    {
        return $this->decide($payment, PaymentStatus::Approved, null, $userId);
    }

    public function reject(Payment $payment, string $reason, ?int $userId = null): Payment
    {
        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای رد پرداخت دلیل اجباری است.',
                ['reject_reason' => ['دلیل رد را بنویسید.']],
            );
        }

        return $this->decide($payment, PaymentStatus::Rejected, $reason, $userId);
    }

    private function decide(
        Payment $payment,
        PaymentStatus $status,
        ?string $reason,
        ?int $userId,
    ): Payment {
        return DB::transaction(function () use ($payment, $status, $reason, $userId): Payment {
            // اول قفل **سفارش**، بعد پرداخت — همان ترتیب `RecordPayment`؛
            // وگرنه تأیید و ثبت هم‌زمان، `paid_rial` را روی دو عدد
            // قدیمی حساب می‌کردند یا به بن‌بست می‌خوردند.
            $orderId = (int) Payment::query()->whereKey($payment->id)->value('order_id');
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            /*
             | پرداخت بررسی‌شده دوباره بررسی نمی‌شود.
             |
             | تغییر نظر، با یک پرداخت تازه انجام می‌شود، نه با عوض کردن
             | تصمیم گذشته: مشتری ممکن است پیام «تأیید شد» را گرفته باشد.
             */
            if ($payment->status !== PaymentStatus::Pending) {
                throw ApiException::conflict(
                    sprintf('این پرداخت از قبل «%s» است.', $payment->status->label()),
                    ErrorCode::CONFLICT,
                );
            }

            if ($status === PaymentStatus::Approved) {
                $this->assertApprovable($order, $payment);
                $this->catchUpChequeSteps($payment, $userId);
            }

            $payment->update([
                'status' => $status,
                'reject_reason' => $reason,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]);

            $this->refreshOrderPaidAmount($payment->order_id);

            if ($status === PaymentStatus::Approved) {
                $this->advanceIfFullyPaid($payment->order_id, $userId);
            } else {
                $this->returnToAwaitingPayment($payment->order_id, $userId);
            }

            return $payment;
        });
    }

    /**
     * تأیید روی سفارش لغوشده ممکن نیست و جمع پرداخت‌شده نباید از مبلغ
     * سفارش بیشتر شود.
     *
     * (رد کردنِ فیشِ در انتظارِ سفارش لغوشده مجاز است.)
     */
    private function assertApprovable(Order $order, Payment $payment): void
    {
        if ($order->stage === OrderStage::Cancelled) {
            throw ApiException::conflict(
                'این سفارش لغو شده و پرداختش تأیید نمی‌شود؛ فیش را رد کنید.',
                ErrorCode::CONFLICT,
            );
        }

        $alreadyPaid = (int) Payment::query()
            ->where('order_id', $order->id)
            ->counted()
            ->sum('amount_rial');

        if ($alreadyPaid + $payment->amount_rial > $order->total_rial) {
            throw ApiException::conflict(
                sprintf(
                    'با تأیید این پرداخت، مبلغ پرداخت‌شده از مبلغ سفارش بیشتر می‌شود (%s بدهی مانده است).',
                    Fa::toman(max(0, $order->total_rial - $alreadyPaid)),
                ),
                ErrorCode::PAYMENT_AMOUNT_MISMATCH,
            );
        }
    }

    /**
     * تأیید یک‌جای چکِ مرحله‌دار (از صفحه‌ی پرداخت‌ها یا ربات): مرحله‌های
     * باقی‌مانده تا مرحله‌ی تأیید پرداخت، به نام همین کاربر ثبت می‌شوند تا خط
     * زمانی چک جای خالی نداشته باشد.
     */
    private function catchUpChequeSteps(Payment $payment, ?int $userId): void
    {
        $target = ChequeStep::approvalStep($this->settings);
        $step = $payment->cheque_step;

        if ($step === null || $step->isAtLeast($target)) {
            return;
        }

        while (! $step->isAtLeast($target)) {
            $step = $step->next();

            if ($step === null) {
                break;
            }

            PaymentChequeEvent::query()->create([
                'payment_id' => $payment->id,
                'action' => 'approve',
                'step' => $step,
                'user_id' => $userId,
                'note' => 'تأیید یک‌جای پرداخت',
            ]);
        }

        $payment->update(['cheque_step' => $target]);
    }

    /**
     * اگر بدهی سفارش صفر شده، سفارش را به «تأییدشده» می‌برد.
     *
     * فقط وقتی سفارش هنوز **قبل از تأیید** است (`canMoveTo` این را خودش
     * می‌سنجد) — سفارشی که از قبل تأییدشده یا جلوتر است و پرداخت تازه‌ای
     * رویش تأیید شده (مثلاً باقیماندهٔ چک)، دوباره «تأیید» نمی‌شود.
     *
     * عمومی است چون اعتبار استثناست: `RecordPayment` پرداخت اعتباری را
     * خودش **تأییدشده** می‌سازد و از مسیر `decide` اینجا رد نمی‌شود، ولی
     * همان قاعدهٔ «بدهی صفر یعنی تأییدشده» را لازم دارد.
     */
    public function advanceIfFullyPaid(int $orderId, ?int $userId): void
    {
        $order = Order::query()->whereKey($orderId)->firstOrFail();

        if (! $order->stage->canMoveTo(OrderStage::Confirmed)) {
            return;
        }

        if ($order->outstandingRial() > 0) {
            return;
        }

        ($this->advanceStage)($order, OrderStage::Confirmed, userId: $userId);
    }

    /**
     * رد آخرین فیش در انتظار: سفارش از «بررسی پرداخت» به «در انتظار پرداخت»
     * برمی‌گردد، تا مشتری دوباره بتواند پرداخت کند و سفارش در صف
     * حسابدار گیر نکند. فقط وقتی که فیش در انتظار دیگری نمانده و بدهی هست.
     */
    private function returnToAwaitingPayment(int $orderId, ?int $userId): void
    {
        $order = Order::query()->whereKey($orderId)->firstOrFail();

        if ($order->stage !== OrderStage::PaymentReview) {
            return;
        }

        $hasPending = Payment::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentStatus::Pending)
            ->exists();

        if ($hasPending || $order->outstandingRial() <= 0) {
            return;
        }

        ($this->advanceStage)(
            $order,
            OrderStage::AwaitingPayment,
            'بازگشت به انتظار پرداخت: پرداخت ردشد و فیش در انتظاری نمانده.',
            $userId,
        );
    }

    /**
     * جمع پرداخت‌های تأییدشده را روی سفارش می‌نشاند.
     *
     * عمومی است چون تغییر وضعیت چک هم همین را لازم دارد.
     */
    public function refreshOrderPaidAmount(int $orderId): void
    {
        // جریمه‌ی چک برگشتیِ این سفارش تا همین لحظه ثبت شود، پیش از آنکه
        // پرداخت تازه بدهی را ببندد (بعد از تسویه ردیفی ساخته نمی‌شود).
        app(SyncBouncePenalties::class)->catchUpOrder($orderId);

        $paid = (int) Payment::query()
            ->where('order_id', $orderId)
            ->counted()
            ->sum('amount_rial');

        Order::query()->whereKey($orderId)->update([
            'paid_rial' => $paid,
            'updated_at' => now(),
        ]);

        // سود و اعتبار فقط با پرداخت کامل به‌حساب می‌آیند و با کم شدن
        // پرداخت (رد، چک برگشتی) پس گرفته می‌شوند.
        app(RecognizeOrderEarnings::class)(Order::query()->whereKey($orderId)->firstOrFail());
    }
}
