<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentChequeEvent;
use App\Support\ErrorCode;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * یک قدم از مراحل بررسی چک: تأیید یا رد.
 *
 *   ثبت‌شده ← تأیید مبلغ و تاریخ ← تأیید صیادی ← دریافت اصل چک
 *
 * هر قدم فقط مرحله‌ی **بعدی** را تأیید می‌کند؛ پرش ممکن نیست تا معلوم
 * باشد صیادی هر چک را چه کسی دیده. هر تصمیم با نام تصمیم‌گیرنده در
 * `payment_cheque_events` می‌ماند.
 *
 * وقتی چک به مرحله‌ی تنظیم `cheque.approve_at` برسد، پرداختش «تأییدشده»
 * می‌شود (`ReviewPayment`) و اگر بدهی صفر شده باشد سفارش وارد مراحل
 * پردازش می‌شود.
 *
 * **رد** در هر مرحله ممکن است، با دلیل اجباری. چکی که پیش‌تر «تأییدشده»
 * شمرده شده بود (مثلاً اصلش هیچ‌وقت نرسید) از جمع پرداخت‌ها بیرون می‌رود و
 * بدهی سفارش برمی‌گردد؛ مشتری چک تازه می‌دهد.
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class ReviewChequeStep
{
    public function __construct(
        private readonly ReviewPayment $review,
        private readonly Settings $settings,
    ) {}

    public function approve(Payment $payment, ?int $userId, ?string $note = null): Payment
    {
        return DB::transaction(function () use ($payment, $userId, $note): Payment {
            [$order, $payment] = $this->lock($payment);

            $next = $this->nextStep($payment);

            $payment->update(['cheque_step' => $next]);

            PaymentChequeEvent::query()->create([
                'payment_id' => $payment->id,
                'action' => 'approve',
                'step' => $next,
                'user_id' => $userId,
                'note' => $note,
            ]);

            if ($payment->status === PaymentStatus::Pending && $next->isAtLeast(ChequeStep::approvalStep($this->settings))) {
                $this->review->approve($payment, $userId);
            }

            return $payment->refresh();
        });
    }

    public function reject(Payment $payment, string $reason, ?int $userId): Payment
    {
        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای رد چک دلیل اجباری است.',
                ['reject_reason' => ['دلیل رد را بنویسید.']],
            );
        }

        return DB::transaction(function () use ($payment, $reason, $userId): Payment {
            [, $payment] = $this->lock($payment);

            $step = $this->nextStep($payment);

            PaymentChequeEvent::query()->create([
                'payment_id' => $payment->id,
                'action' => 'reject',
                'step' => $step,
                'user_id' => $userId,
                'note' => $reason,
            ]);

            if ($payment->status === PaymentStatus::Pending) {
                return $this->review->reject($payment, $reason, $userId);
            }

            // چک تأییدشده: از جمع پرداخت‌ها بیرون می‌رود و بدهی برمی‌گردد.
            $payment->update([
                'status' => PaymentStatus::Rejected,
                'reject_reason' => $reason,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]);

            $this->review->refreshOrderPaidAmount($payment->order_id);

            return $payment;
        });
    }

    /**
     * سفارش، بعد پرداخت — همان ترتیب قفل `RecordPayment` و `ReviewPayment`.
     *
     * @return array{0: Order, 1: Payment}
     */
    private function lock(Payment $payment): array
    {
        $orderId = (int) Payment::query()->whereKey($payment->id)->value('order_id');
        $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
        $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($payment->method !== PaymentMethod::Cheque || $payment->cheque_step === null) {
            throw ApiException::conflict('این پرداخت چکِ مرحله‌دار نیست.', ErrorCode::CONFLICT);
        }

        if ($payment->status === PaymentStatus::Rejected) {
            throw ApiException::conflict('این چک رد شده و بررسی دیگری ندارد.', ErrorCode::CONFLICT);
        }

        if ($order->stage->isFinal()) {
            throw ApiException::conflict(
                sprintf('سفارش «%s» است و چکش دیگر بررسی نمی‌شود.', $order->stage->label()),
                ErrorCode::CONFLICT,
            );
        }

        return [$order, $payment];
    }

    private function nextStep(Payment $payment): ChequeStep
    {
        $next = $payment->cheque_step?->next();

        if ($next === null) {
            throw ApiException::conflict('همهٔ مراحل بررسی این چک انجام شده است.', ErrorCode::CONFLICT);
        }

        return $next;
    }

    /** مرحله‌ای که قدم بعدی این چک می‌سازد؛ برای سنجش دسترسی در کنترلر. */
    public static function pendingStep(Payment $payment): ?ChequeStep
    {
        return $payment->cheque_step?->next();
    }
}
