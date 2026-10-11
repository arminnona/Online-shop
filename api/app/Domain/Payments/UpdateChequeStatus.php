<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Loyalty\SyncBouncePenalties;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ErrorCode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * وضعیت بانکی یک چک: به بانک رفت، پاس شد، یا برگشت.
 *
 * جدا از تأیید پرداخت است و جدا هم می‌ماند؛ دلیلش در `ChequeStatus`
 * نوشته شده.
 *
 * **چک برگشتی از مبلغ پرداخت‌شده کم می‌شود.** تا پاس نشده بود هم عملاً
 * پول نرسیده بود، ولی چکِ دریافت‌شده یک تعهد است و در جمع می‌آید؛
 * برگشتی تعهدی نیست و جمع باید اصلاح شود. سفارش هم با همین اصلاح،
 * دوباره بدهکار و (اگر مهلتش گذشته باشد) معوق می‌شود.
 *
 * **برگشت، تاریخ برگشت (`bounced_at`) می‌گذارد:** پیش‌فرض همین لحظه، یا
 * مقداری که ادمین می‌دهد (نه در آینده). جریمه‌ی روزانه‌ی امتیاز از همان
 * روز شروع می‌شود و ردیف روز اول همین‌جا ثبت می‌شود (`SyncBouncePenalties`).
 *
 * @see docs/SPEC.md بخش ۱۴ — docs/LOYALTY_PLAN.md فاز ۴
 */
final class UpdateChequeStatus
{
    public function __construct(private readonly ReviewPayment $review) {}

    public function __invoke(
        Payment $payment,
        ChequeStatus $target,
        ?int $userId = null,
        ?CarbonInterface $bouncedAt = null,
    ): Payment {
        if ($bouncedAt !== null && $target !== ChequeStatus::Bounced) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تاریخ برگشت فقط برای وضعیت «برگشتی» معنا دارد.',
                ['bounced_at' => ['تاریخ برگشت را فقط با وضعیت برگشتی بدهید.']],
            );
        }

        if ($bouncedAt !== null && $bouncedAt->isFuture()) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تاریخ برگشت نمی‌تواند در آینده باشد.',
                ['bounced_at' => ['تاریخ برگشت نمی‌تواند در آینده باشد.']],
            );
        }

        return DB::transaction(function () use ($payment, $target, $userId, $bouncedAt): Payment {
            // قفل سفارش پیش از پرداخت، همان ترتیب `RecordPayment` و
            // `ReviewPayment`: برگشت چک `paid_rial` را دوباره حساب می‌کند.
            $orderId = (int) Payment::query()->whereKey($payment->id)->value('order_id');
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->method !== PaymentMethod::Cheque) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'این پرداخت چک نیست.',
                );
            }

            // وضعیت بانکی فقط برای چکِ **تأییدشده** معنا دارد: چکِ در
            // انتظار هنوز دیده نشده، و چکِ ردشده یا برگشتی تمام شده است.
            if ($payment->status !== PaymentStatus::Approved) {
                throw ApiException::conflict(
                    'وضعیت بانکی فقط برای چکِ تأییدشده قابل ثبت است؛ ابتدا پرداخت را تأیید کنید.',
                    ErrorCode::CONFLICT,
                );
            }

            if ($order->stage->isFinal()) {
                throw ApiException::conflict(
                    sprintf('سفارش «%s» است و وضعیت چکش دیگر تغییر نمی‌کند.', $order->stage->label()),
                    ErrorCode::CONFLICT,
                );
            }

            $current = $payment->cheque_status;

            if ($current === null || ! $current->canMoveTo($target)) {
                throw ApiException::conflict(
                    sprintf(
                        'چک در وضعیت «%s» است و به «%s» نمی‌رود.',
                        $current?->label() ?? '—',
                        $target->label(),
                    ),
                    ErrorCode::CONFLICT,
                );
            }

            $payment->update([
                'cheque_status' => $target,
                'reviewed_by' => $userId ?? $payment->reviewed_by,
            ]);

            /*
             | چک برگشتی دیگر پرداخت نیست.
             |
             | وضعیت بررسی به «ردشده» می‌رود تا از جمع پرداخت‌ها بیرون
             | بیفتد، و دلیلش ثبت می‌شود — دیتابیس هم دلیل را اجبار
             | می‌کند.
             */
            if ($target === ChequeStatus::Bounced) {
                $payment->update([
                    'status' => PaymentStatus::Rejected,
                    'reject_reason' => 'چک برگشت خورد.',
                    'bounced_at' => $bouncedAt ?? now(),
                ]);
            }

            $this->review->refreshOrderPaidAmount($payment->order_id);

            if ($target === ChequeStatus::Bounced) {
                // بدهی تازه ساخته شد؛ جریمه از روز برگشت تا امروز.
                app(SyncBouncePenalties::class)($payment);
            }

            return $payment;
        });
    }
}
