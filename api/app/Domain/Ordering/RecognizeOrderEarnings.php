<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Loyalty\OrderPoints;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\OrderLine;

/**
 * «شناختن» سود شرکا و اعتبار مشتری — فقط وقتی سفارش **کامل پرداخت** شده.
 *
 * تخصیص و سهم مالک‌ها (`order_line_owner_shares`) هنگام ثبت سفارش
 * ساخته می‌شوند (بهای تمام‌شده و موجودی به آن‌ها نیاز دارد)، ولی تا
 * پرداخت کامل **موقتی**‌اند: `OwnerBalance` و گزارش‌های شرکا فقط
 * سفارش‌های دارای `profit_recognized_at` را جمع می‌زنند، و ردیف اعتبار
 * خرید هم همین‌جا ساخته می‌شود، نه هنگام ثبت.
 *
 * یک نقطه، بعد از هر تغییر `paid_rial` صدا زده می‌شود
 * (`ReviewPayment::refreshOrderPaidAmount`)، پس تأیید، رد، پرداخت با
 * اعتبار و برگشت چک همه یک مسیر دارند:
 *
 *   • paid >= total، سفارش لغو نشده و **چک پاس‌نشده‌ای نمانده** ⟵ علامت
 *     می‌خورد، اعتبار «در انتظار» ساخته می‌شود (تا بسته شدن سفارش؛
 *     `AdvanceStage`).
 *   • وگرنه ⟵ علامت پاک می‌شود و اعتبار هنوز «در انتظار» برگردانده
 *     می‌شود. اعتباری که سفارش بسته‌شدنش آن را «قابل‌خرج» کرده بود
 *     دست نمی‌خورد (ممکن است خرج شده باشد).
 *
 * ایدمپوتنت است: ردیف اعتبارِ هر خط فقط به اندازهٔ کسری نسبت به
 * `earned_credit_rial` همان خط ساخته می‌شود.
 *
 * **امتیاز وفاداری** هم از همین نقطه می‌آید (`OrderPoints::earn`) و
 * همان شرط تسویه را دارد. پس‌گرفتن امتیاز با کم شدن پرداخت لازم نیست —
 * بعد از تسویه پرداختی کم نمی‌شود (چک پاس‌شده برنمی‌گردد)؛ فقط لغو
 * سفارش امتیاز را پس می‌گیرد (`AdvanceStage`).
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class RecognizeOrderEarnings
{
    public function __invoke(Order $order): void
    {
        $order = Order::query()->whereKey($order->id)->firstOrFail();

        // «تسویه» یعنی پول واقعاً رسیده: پرداخت کامل و **هیچ چک پاس‌نشده‌ای**.
        // چکِ تأییدشده در `paid_rial` می‌آید، ولی تا پاس نشود نه سود
        // شرکا شناخته می‌شود و نه اعتبار مشتری ساخته؛ چک که پاس شد
        // (`UpdateChequeStatus`) همین مسیر دوباره می‌آید.
        $fullyPaid = $order->paid_rial >= $order->total_rial
            && $order->stage !== OrderStage::Cancelled
            && ! $order->hasUnclearedCheque();

        if (! $fullyPaid) {
            if ($order->profit_recognized_at !== null) {
                $order->update(['profit_recognized_at' => null]);
                $this->reversePendingCredit($order);
            }

            return;
        }

        if ($order->profit_recognized_at === null) {
            $order->update(['profit_recognized_at' => now()]);
        }

        $this->createCredit($order);

        app(OrderPoints::class)->earn($order);
    }

    private function createCredit(Order $order): void
    {
        $order->loadMissing('customer', 'group');
        $closed = $order->stage === OrderStage::Closed;
        $days = $order->group->default_credit_expiry_days;

        foreach (OrderLine::query()->where('order_id', $order->id)->get() as $line) {
            $active = (int) CreditEntry::query()
                ->where('order_line_id', $line->id)
                ->where('source', CreditSource::Purchase)
                ->where('status', '<>', CreditStatus::Reversed)
                ->sum('amount_rial');

            $missing = $line->earned_credit_rial - $active;

            if ($missing === 0) {
                continue;
            }

            CreditEntry::query()->create([
                'customer_id' => $order->customer_id,
                'order_id' => $order->id,
                'order_line_id' => $line->id,
                'source' => CreditSource::Purchase,
                'status' => $closed ? CreditStatus::Available : CreditStatus::Pending,
                'amount_rial' => $missing,
                'expires_at' => $closed && $days !== null ? now()->addDays($days) : null,
            ]);
        }
    }

    private function reversePendingCredit(Order $order): void
    {
        CreditEntry::query()
            ->where('order_id', $order->id)
            ->where('source', CreditSource::Purchase)
            ->where('status', CreditStatus::Pending)
            ->update(['status' => CreditStatus::Reversed, 'updated_at' => now()]);
    }
}
