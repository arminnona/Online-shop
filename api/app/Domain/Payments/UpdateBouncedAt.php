<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Loyalty\SyncBouncePenalties;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\ErrorCode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * ویرایش تاریخ برگشتِ یک چک برگشتی.
 *
 * تاریخ را ادمین دستی ثبت می‌کند و اشتباهش پیش می‌آید؛ هم **عقب**
 * (چک روز قبل برگشته بود) و هم **جلو** می‌رود. جریمه‌ی روزانه بعد از هر
 * ویرایش دوباره هم‌خوان می‌شود: روزهای تازه‌ی بازه پر می‌شوند و جریمه‌ی
 * روزهای پیش از تاریخ تازه جبران (`penalty_reversal`). تغییر در activity
 * log با تاریخ قبلی و بعدی ثبت می‌شود.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴ تصمیم ۸
 */
final class UpdateBouncedAt
{
    public function __construct(private readonly SyncBouncePenalties $penalties) {}

    public function __invoke(Payment $payment, CarbonInterface $bouncedAt, ?int $userId = null): Payment
    {
        if ($bouncedAt->isFuture()) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تاریخ برگشت نمی‌تواند در آینده باشد.',
                ['bounced_at' => ['تاریخ برگشت نمی‌تواند در آینده باشد.']],
            );
        }

        return DB::transaction(function () use ($payment, $bouncedAt, $userId): Payment {
            // قفل سفارش پیش از پرداخت، همان ترتیب `UpdateChequeStatus`.
            $orderId = (int) Payment::query()->whereKey($payment->id)->value('order_id');
            Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->method !== PaymentMethod::Cheque || $payment->cheque_status !== ChequeStatus::Bounced) {
                throw ApiException::conflict(
                    'تاریخ برگشت فقط برای چک برگشتی قابل ویرایش است.',
                    ErrorCode::CONFLICT,
                );
            }

            $old = $payment->bounced_at;

            $payment->update(['bounced_at' => $bouncedAt]);

            activity('payment')
                ->performedOn($payment)
                ->causedBy($userId !== null ? User::query()->find($userId) : null)
                ->event('bounced_at_changed')
                ->withProperties([
                    'old' => ['bounced_at' => $old?->toIso8601String()],
                    'attributes' => ['bounced_at' => $payment->bounced_at?->toIso8601String()],
                ])
                ->log('bounced_at_changed');

            ($this->penalties)($payment);

            return $payment;
        });
    }
}
