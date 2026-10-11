<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PointsEntry;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * جریمه‌ی روزانه‌ی یک چک برگشتی را با دفتر امتیاز هم‌خوان می‌کند.
 *
 * برای هر روز تقویمی از **روز `bounced_at` تا امروز** (هر دو سر
 * شامل) و تا وقتی بدهی چک تسویه نشده، یک ردیف `penalty` به مقدار
 * `loyalty.penalty_points_per_day` می‌نشیند. «تسویه‌نشده» همان تعریف
 * `ChequeExposure::hasUnsettledBounce` است: سفارش لغو نشده و بدهی
 * باقی. مقدار صفر یعنی جریمه خاموش است. جریمه‌ی ثابت اولیه و سقف
 * نداریم.
 *
 * **idempotent و خودترمیم:** کلید هر روز `bounce:{payment}:{Y-m-d}`
 * است، پس اجرای مکرر چیزی نمی‌افزاید، و روزهای جاافتاده (فرمان یک روز
 * اجرا نشد) در اجرای بعد پر می‌شوند. ادمین `bounced_at` را **عقب** ببرد
 * روزهای تازه پر می‌شوند؛ **جلو** ببرد، جریمه‌ی روزهای پیش از تاریخ
 * تازه با یک ردیف مثبت `penalty_reversal` (کلید `bounce-rev:...`)
 * خنثی می‌شود، چون دفتر فقط-درج است. اگر روزی که خنثی شده دوباره در
 * بازه بیفتد، ردیف تازه‌ای با پسوند کلید (`...:2`) ساخته می‌شود.
 *
 * روز با منطقه‌ی زمانی فروشگاه (`shop.timezone`) شمرده می‌شود.
 *
 * بعد از تسویه ردیفی ساخته نمی‌شود؛ برای اینکه روزهای تا لحظه‌ی تسویه
 * هم بیفتند، `ReviewPayment::refreshOrderPaidAmount` و لغو سفارش پیش از
 * تغییر وضعیت، `catchUpOrder` را صدا می‌زنند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴ تصمیم ۸
 */
final class SyncBouncePenalties
{
    public function __construct(
        private readonly RecordPoints $recordPoints,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  CarbonInterface|null  $through  آخرین روز (پیش‌فرض امروز)
     * @return int تعداد ردیف‌های تازه‌ی این فراخوانی
     */
    public function __invoke(Payment $payment, ?CarbonInterface $through = null): int
    {
        return DB::transaction(function () use ($payment, $through): int {
            // قفل سفارش پیش از پرداخت، همان ترتیب `UpdateChequeStatus`.
            $orderId = (int) Payment::query()->whereKey($payment->id)->value('order_id');
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (
                $payment->method !== PaymentMethod::Cheque
                || $payment->cheque_status !== ChequeStatus::Bounced
                || $payment->bounced_at === null
            ) {
                return 0;
            }

            $timezone = (string) config('shop.timezone', 'Asia/Tehran');
            $start = CarbonImmutable::instance($payment->bounced_at)->setTimezone($timezone)->startOfDay();
            $end = CarbonImmutable::instance($through ?? now())->setTimezone($timezone)->startOfDay();

            $perDay = $this->settings->int('loyalty.penalty_points_per_day');
            $customer = $order->customer()->firstOrFail();

            /** @var array<string, array{net: int, penalties: int, reversals: int}> $days */
            $days = [];

            PointsEntry::query()
                ->where('payment_id', $payment->id)
                ->whereIn('type', [PointsType::Penalty->value, PointsType::PenaltyReversal->value])
                ->get()
                ->each(function (PointsEntry $entry) use (&$days): void {
                    if (preg_match('/^bounce(?:-rev)?:\d+:(\d{4}-\d{2}-\d{2})/', (string) $entry->idempotency_key, $match) !== 1) {
                        return;
                    }

                    $day = $days[$match[1]] ?? ['net' => 0, 'penalties' => 0, 'reversals' => 0];
                    $day['net'] += $entry->points;
                    $day[$entry->type === PointsType::Penalty ? 'penalties' : 'reversals']++;
                    $days[$match[1]] = $day;
                });

            $created = 0;

            // ۱) روزهای پیش از تاریخ برگشتِ فعلی که هنوز جریمه‌ی خالص دارند.
            foreach ($days as $date => $day) {
                if ($date >= $start->toDateString() || $day['net'] >= 0) {
                    continue;
                }

                ($this->recordPoints)(
                    customer: $customer,
                    points: -$day['net'],
                    type: PointsType::PenaltyReversal,
                    idempotencyKey: $this->key('bounce-rev', $payment->id, $date, $day['reversals']),
                    orderId: $order->id,
                    paymentId: $payment->id,
                    reason: "جبران جریمه‌ی روز {$date}: تاریخ برگشت چک تغییر کرد.",
                );

                $created++;
            }

            // ۲) روزهای بازه که جریمه‌ی خالص ندارند، تا وقتی بدهی باز است.
            if ($perDay > 0 && $this->debtUnsettled($order)) {
                for ($day = $start; $day <= $end; $day = $day->addDay()) {
                    $date = $day->toDateString();
                    $info = $days[$date] ?? ['net' => 0, 'penalties' => 0, 'reversals' => 0];

                    if ($info['net'] !== 0) {
                        continue;
                    }

                    ($this->recordPoints)(
                        customer: $customer,
                        points: -$perDay,
                        type: PointsType::Penalty,
                        idempotencyKey: $this->key('bounce', $payment->id, $date, $info['penalties']),
                        orderId: $order->id,
                        paymentId: $payment->id,
                        reason: "جریمه‌ی چک برگشتی، روز {$date}",
                    );

                    $created++;
                }
            }

            return $created;
        });
    }

    /**
     * همه‌ی چک‌های برگشتیِ یک سفارش را تا امروز هم‌خوان می‌کند — پیش از
     * آنکه تسویه یا لغو بدهی را ببندد.
     */
    public function catchUpOrder(int $orderId): int
    {
        $created = 0;

        Payment::query()
            ->where('order_id', $orderId)
            ->where('method', PaymentMethod::Cheque)
            ->where('cheque_status', ChequeStatus::Bounced)
            ->whereNotNull('bounced_at')
            ->get()
            ->each(function (Payment $payment) use (&$created): void {
                $created += ($this)($payment);
            });

        return $created;
    }

    /**
     * بدهی این چک هنوز باز است — همان تعریف `ChequeExposure::hasUnsettledBounce`
     * (سفارش لغو نشده و بدهی باقی)، روی ردیف سفارش.
     */
    private function debtUnsettled(Order $order): bool
    {
        return $order->stage !== OrderStage::Cancelled && $order->paid_rial < $order->total_rial;
    }

    /** کلید روز؛ ردیف دوم همان روز (بعد از خنثی شدن) پسوند عددی می‌گیرد. */
    private function key(string $prefix, int $paymentId, string $date, int $existing): string
    {
        $base = "{$prefix}:{$paymentId}:{$date}";

        return $existing === 0 ? $base : $base.':'.($existing + 1);
    }
}
