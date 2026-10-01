<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ErrorCode;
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
 * @see docs/SPEC.md بخش ۱۴
 */
final class ReviewPayment
{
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

            $payment->update([
                'status' => $status,
                'reject_reason' => $reason,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]);

            $this->refreshOrderPaidAmount($payment->order_id);

            return $payment;
        });
    }

    /**
     * جمع پرداخت‌های تأییدشده را روی سفارش می‌نشاند.
     *
     * عمومی است چون تغییر وضعیت چک هم همین را لازم دارد.
     */
    public function refreshOrderPaidAmount(int $orderId): void
    {
        $paid = (int) Payment::query()
            ->where('order_id', $orderId)
            ->counted()
            ->sum('amount_rial');

        Order::query()->whereKey($orderId)->update([
            'paid_rial' => $paid,
            'updated_at' => now(),
        ]);
    }
}
