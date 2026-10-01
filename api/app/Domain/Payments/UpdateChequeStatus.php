<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Support\ErrorCode;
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
 * @see docs/SPEC.md بخش ۱۴
 */
final class UpdateChequeStatus
{
    public function __construct(private readonly ReviewPayment $review) {}

    public function __invoke(Payment $payment, ChequeStatus $target, ?int $userId = null): Payment
    {
        return DB::transaction(function () use ($payment, $target, $userId): Payment {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->method !== PaymentMethod::Cheque) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'این پرداخت چک نیست.',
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
                ]);
            }

            $this->review->refreshOrderPaidAmount($payment->order_id);

            return $payment;
        });
    }
}
