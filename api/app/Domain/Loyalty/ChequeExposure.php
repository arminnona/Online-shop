<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Pricing\PaymentType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;

/**
 * سقف چکِ مصرف‌شده (رزروشده) — از سفارش‌ها و پرداخت‌ها حساب می‌شود و
 * جایی ذخیره نمی‌شود، مثل مانده امتیاز و اعتبار.
 *
 * مصرف یک سفارش چکی:
 *
 *   ۱. جمع چک‌های «در انتظار» یا «تأییدشده» که هنوز **پاس نشده‌اند**؛
 *   ۲. به‌اضافه‌ی کمینهٔ (سهم چکیِ هنوز چک‌نشده) و (بدهی باقیِ سفارش).
 *      «سهم چک‌نشده» = سهم چکی − جمع چک‌های غیررد‌شده.
 *
 * نتیجه‌ها:
 *   • چک پاس شد ⟵ از بند ۱ بیرون می‌رود و بدهی هم کم می‌شود: آزاد.
 *   • چک برگشت ⟵ پرداخت «ردشده» است، پس مبلغش به بند ۲ برمی‌گردد و تا
 *     تسویهٔ سفارش رزرو می‌ماند.
 *   • مشتری سهم چکی را نقد داد ⟵ بدهی صفر، بند ۲ صفر: آزاد.
 *   • سفارش لغوشده ⟵ صفر. مرحله‌های دیگر (حتی «تحویل‌شده») آزاد
 *     نمی‌کنند: سفارش تحویل‌شده با چک پاس‌نشده همچنان مصرف دارد.
 *
 * هر دو مسیر (یک سفارش، همهٔ مشتری) از یک تابع می‌گذرند تا دو نسخه
 * از قاعده نشود.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
final class ChequeExposure
{
    /** مصرف یک سفارش؛ `payments` اگر بار نشده باشد خوانده می‌شود. */
    public function forOrder(Order $order): int
    {
        if (! $order->isChequeOrder() || $order->stage === OrderStage::Cancelled) {
            return 0;
        }

        $order->loadMissing('payments');

        $open = 0;
        $nonRejected = 0;

        foreach ($order->payments as $payment) {
            if ($payment->method !== PaymentMethod::Cheque || $payment->status === PaymentStatus::Rejected) {
                continue;
            }

            $nonRejected += $payment->amount_rial;

            if ($payment->cheque_status !== ChequeStatus::Cleared) {
                $open += $payment->amount_rial;
            }
        }

        $unwritten = max(0, $order->cheque_portion_rial - $nonRejected);

        return $open + min($unwritten, $order->outstandingRial());
    }

    /** مصرف کل یک مشتری. */
    public function forCustomer(Customer|int $customer): int
    {
        $customerId = $customer instanceof Customer ? $customer->id : $customer;

        $total = 0;

        Order::query()
            ->with('payments')
            ->where('customer_id', $customerId)
            ->where('payment_mode', PaymentType::Cheque)
            ->where('stage', '<>', OrderStage::Cancelled->value)
            ->get()
            ->each(function (Order $order) use (&$total): void {
                $total += $this->forOrder($order);
            });

        return $total;
    }

    /**
     * چک برگشتیِ تسویه‌نشده دارد؟
     *
     * چک برگشتی روی سفارش لغوشده یا سفارشی که بدهی‌اش صفر شده، دیگر
     * مانعی نیست. (همین تعریف مبنای جریمه‌ی روزانه است: `SyncBouncePenalties`.)
     */
    public function hasUnsettledBounce(Customer|int $customer): bool
    {
        $customerId = $customer instanceof Customer ? $customer->id : $customer;

        return Payment::query()
            ->where('method', PaymentMethod::Cheque)
            ->where('cheque_status', ChequeStatus::Bounced)
            ->whereHas('order', function ($query) use ($customerId): void {
                $query->where('customer_id', $customerId)
                    ->where('stage', '<>', OrderStage::Cancelled->value)
                    ->whereColumn('paid_rial', '<', 'total_rial');
            })
            ->exists();
    }
}
