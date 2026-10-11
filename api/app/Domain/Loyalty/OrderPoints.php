<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Models\Order;
use App\Models\OrderLineReturn;
use App\Models\Payment;
use App\Models\PointsEntry;
use App\Support\Settings;

/**
 * امتیاز خرید یک سفارش: کسب، اصلاح با مرجوعی، و پس‌گرفتن با لغو.
 *
 * **لحظه‌ی کسب = لحظه‌ی «تسویه».** همان لحظه‌ای که سود شناخته می‌شود
 * (`RecognizeOrderEarnings`: پرداخت کامل و سفارش لغو نشده)، با یک شرط
 * بیشتر: **چک پاس‌نشده نباشد**. سود با تأیید چک شناخته می‌شود، ولی
 * امتیاز نباید پیش از رسیدن پول داده شود؛ چک که پاس شد
 * (`UpdateChequeStatus`) همان مسیر دوباره می‌آید و امتیاز را می‌دهد.
 *
 * مبلغ = جمع سفارش **منهای مرجوعی‌ها** (خط‌های مرجوعی‌شده با مالیاتشان)،
 * و امتیاز = کف‌ِ (مبلغ × نسبت) به یک میلیون. مبلغی که با اعتبار کیف
 * پول پرداخت شده هم کامل شمرده می‌شود. نسبت صفر یعنی امتیازدهی خاموش.
 *
 * کلیدها (یکتا، پس رویداد تکراری ردیف دوم نمی‌سازد):
 *   • کسب: `order:{id}:earn`
 *   • مرجوعی: `return:{returnId}`
 *   • لغو: `order:{id}:cancel`
 *
 * **مرجوعی و لغو فقط وقتی اثر دارند که امتیاز پیش‌تر داده شده باشد.**
 * مرجوعیِ سفارشی که هنوز تسویه نشده چیزی ثبت نمی‌کند: کسبِ بعدی خودش
 * از مبلغ خالص حساب می‌شود.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
 */
final class OrderPoints
{
    public function __construct(
        private readonly RecordPoints $recordPoints,
        private readonly Settings $settings,
    ) {}

    /**
     * سفارش تسویه‌شده است؟ (پول واقعاً رسیده: پرداخت کامل، لغو نشده، و
     * چک پاس‌نشده‌ای در کار نیست.)
     */
    public function isSettled(Order $order): bool
    {
        if ($order->stage === OrderStage::Cancelled || $order->paid_rial < $order->total_rial) {
            return false;
        }

        return ! Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereNot('cheque_status', ChequeStatus::Cleared->value)
            ->exists();
    }

    /** مبلغ سفارش بعد از کم کردن مرجوعی‌ها (خالص + مالیات خط‌های برگشتی). */
    public function netTotal(Order $order): int
    {
        $returned = (int) OrderLineReturn::query()
            ->whereIn('order_line_id', $order->lines()->select('id'))
            ->selectRaw('COALESCE(SUM(net_rial + vat_rial), 0) AS total')
            ->value('total');

        return max(0, $order->total_rial - $returned);
    }

    public function pointsFor(int $amountRial): int
    {
        return intdiv($amountRial * $this->settings->int('loyalty.points_per_million_rial'), 1_000_000);
    }

    /** مجموع امتیاز خرید این سفارش در دفتر (خرید + مرجوعی/لغو). */
    public function earnedFor(Order $order): int
    {
        return (int) PointsEntry::query()
            ->where('order_id', $order->id)
            ->whereIn('type', [PointsType::Purchase->value, PointsType::Return->value])
            ->sum('points');
    }

    /**
     * امتیاز خرید را می‌دهد، اگر سفارش تسویه شده باشد.
     *
     * بی‌اثر است اگر امتیاز پیش‌تر داده شده باشد (کلید یکتا)، یا مقدار صفر شود.
     *
     * @return int امتیازی که این فراخوانی **تازه** ساخت (۰ اگر ردیفی نیامد)
     */
    public function earn(Order $order, bool $dryRun = false): int
    {
        if (! $this->isSettled($order)) {
            return 0;
        }

        $points = $this->pointsFor($this->netTotal($order));
        $key = "order:{$order->id}:earn";

        if ($points <= 0 || PointsEntry::query()->where('idempotency_key', $key)->exists()) {
            return 0;
        }

        if (! $dryRun) {
            ($this->recordPoints)(
                customer: $order->customer()->firstOrFail(),
                points: $points,
                type: PointsType::Purchase,
                idempotencyKey: $key,
                orderId: $order->id,
                reason: "خرید سفارش {$order->number}",
            );
        }

        return $points;
    }

    /**
     * بعد از یک مرجوعی، امتیاز سفارش را به مقدارِ مبلغ خالص می‌رساند.
     *
     * هدف = کف‌ِ (مبلغ خالص × نسبت). فقط **کاهش** ثبت می‌شود و فقط اگر
     * امتیازی داده شده باشد.
     *
     * @return int اختلاف منفی ثبت‌شده (۰ اگر چیزی لازم نبود)
     */
    public function applyReturn(Order $order, int $returnId, bool $dryRun = false): int
    {
        $earned = $this->earnedFor($order);

        if (! PointsEntry::query()->where('idempotency_key', "order:{$order->id}:earn")->exists()) {
            return 0;
        }

        $delta = $this->pointsFor($this->netTotal($order)) - $earned;

        if ($delta >= 0) {
            return 0;
        }

        if (! $dryRun) {
            ($this->recordPoints)(
                customer: $order->customer()->firstOrFail(),
                points: $delta,
                type: PointsType::Return,
                idempotencyKey: "return:{$returnId}",
                orderId: $order->id,
                reason: "مرجوعی سفارش {$order->number}",
            );
        }

        return $delta;
    }

    /**
     * سفارش لغو شد: امتیازی که بابتش مانده پس گرفته می‌شود.
     *
     * (بعد از ارسال، سفارش لغو نمی‌شود؛ ولی سفارشِ پرداخت‌شده و تأییدشده
     * هنوز لغو می‌شود و امتیازش را تا آن لحظه گرفته است.)
     */
    public function reverseForCancel(Order $order): int
    {
        $earned = $this->earnedFor($order);

        if ($earned <= 0) {
            return 0;
        }

        ($this->recordPoints)(
            customer: $order->customer()->firstOrFail(),
            points: -$earned,
            type: PointsType::Return,
            idempotencyKey: "order:{$order->id}:cancel",
            orderId: $order->id,
            reason: "لغو سفارش {$order->number}",
        );

        return -$earned;
    }
}
