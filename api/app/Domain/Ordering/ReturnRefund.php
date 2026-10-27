<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\OrderLineReturn;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Support\ErrorCode;
use App\Support\Fa;
use Illuminate\Support\Facades\DB;

/**
 * استرداد پولِ کالای مرجوعی (OPEN_ISSUES D2).
 *
 * **چقدر طلب مشتری است.** مرجوعی جمع سفارش را دست نمی‌زند؛ ارزش ردیف‌های
 * مرجوعی (`net + vat` در `order_line_returns`) از آن کم می‌شود تا «جمع مؤثر»
 * به دست بیاید و هر چه مشتری بیش از آن پرداخته، طلب اوست. سفارشی که هنوز
 * کامل پرداخت نشده، تا پرداختش از جمع مؤثر بیشتر نشود طلبی نمی‌سازد.
 *
 * **سه چیز از طلب کم می‌شود تا عددی بماند که حسابدار برمی‌گرداند (`due_rial`):**
 *
 *   1. **سهم اعتبار** — اگر بخشی از سفارش با اعتبار هدیه پرداخت شده، همان
 *      نسبت از طلب **خودکار** و همان لحظهٔ مرجوعی به کیف اعتبار برمی‌گردد؛
 *      اعتبار هدیه به پول نقد تبدیل نمی‌شود.
 *   2. **اعتبار هدیهٔ خرج‌شده** — مرجوعی اعتبارِ کسب‌شده از همان ردیف را با یک
 *      ردیف منفی پس می‌گیرد (`RecomputeLineAccounting`). اگر مشتری آن را خرج
 *      کرده و مانده‌اش منفی شده، همان کسری از استرداد کم می‌شود و یک ردیف
 *      مثبت («جبران از استرداد») مانده را صاف می‌کند. استرداد کافی نباشد،
 *      باقی‌اش منفی می‌ماند و خریدهای بعدی جبرانش می‌کنند.
 *   3. **استردادهای ثبت‌شده** — پولی که حسابدار تا الان برگردانده.
 */
final class ReturnRefund
{
    /** روش‌هایی که حسابدار پول را با آن برمی‌گرداند. */
    public const METHODS = ['bank', 'card', 'cash'];

    /**
     * @return array{returned_rial: int, owed_rial: int, credit_refunded_rial: int, credit_deducted_rial: int, refunded_rial: int, due_rial: int}
     */
    public static function summary(Order $order): array
    {
        $returns = DB::table('order_line_returns AS r')
            ->join('order_lines AS l', 'l.id', '=', 'r.order_line_id')
            ->where('l.order_id', $order->id)
            ->selectRaw('COALESCE(SUM(r.net_rial + r.vat_rial), 0) AS returned')
            ->selectRaw('COALESCE(SUM(r.credit_refunded_rial), 0) AS credited')
            ->selectRaw('COALESCE(SUM(r.credit_deducted_rial), 0) AS deducted')
            ->first();

        $returned = (int) ($returns->returned ?? 0);
        $credited = (int) ($returns->credited ?? 0);
        $deducted = (int) ($returns->deducted ?? 0);
        $refunded = (int) OrderRefund::query()->where('order_id', $order->id)->sum('amount_rial');

        return [
            'returned_rial' => $returned,
            'owed_rial' => self::owed($order, $returned),
            'credit_refunded_rial' => $credited,
            'credit_deducted_rial' => $deducted,
            'refunded_rial' => $refunded,
            'due_rial' => max(0, self::owed($order, $returned) - $credited - $deducted - $refunded),
        ];
    }

    /**
     * بعد از ثبت هر مرجوعی، درون تراکنش آن: اول سهم اعتبار به کیف برمی‌گردد،
     * بعد اعتبار خرج‌شده‌ای که مانده را منفی کرده از استرداد کم می‌شود. ترتیب
     * مهم است: اعتباری که همین الان برگشت، کسری مانده را خودش پر می‌کند.
     */
    public static function settle(Order $order, OrderLineReturn $return): void
    {
        self::returnCreditShare($order, $return);
        self::offsetSpentCredit($order, $return);
    }

    /**
     * سهمی از طلب که با اعتبار هدیه پرداخت شده بود، به کیف اعتبار. حساب
     * **تجمعی** است (سهم کل طلب منهای آنچه قبلاً برگشته)، تا جمع چند مرجوعی
     * پشت‌هم همان شود که یک مرجوعی یکجا می‌شد.
     */
    private static function returnCreditShare(Order $order, OrderLineReturn $return): void
    {
        $creditPaid = (int) Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Credit)
            ->where('status', PaymentStatus::Approved)
            ->sum('amount_rial');

        if ($creditPaid <= 0 || $order->paid_rial <= 0) {
            return;
        }

        $summary = self::summary($order);
        $share = intdiv($summary['owed_rial'] * min($creditPaid, $order->paid_rial), $order->paid_rial);
        $amount = $share - $summary['credit_refunded_rial'];

        if ($amount <= 0) {
            return;
        }

        CreditEntry::query()->create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'order_line_id' => null,
            'source' => CreditSource::ReturnRefund,
            'status' => CreditStatus::Available,
            'amount_rial' => $amount,
            'reason' => sprintf('سهم اعتبارِ مرجوعی سفارش %s', $order->number),
        ]);

        $return->update(['credit_refunded_rial' => $amount]);
    }

    private static function offsetSpentCredit(Order $order, OrderLineReturn $return): void
    {
        if ($return->credit_reversed_rial <= 0) {
            return;
        }

        $balance = (int) CreditEntry::query()
            ->where('customer_id', $order->customer_id)
            ->where('status', CreditStatus::Available)
            ->sum('amount_rial');

        $shortfall = min($return->credit_reversed_rial, max(0, -$balance));
        $deduct = min($shortfall, self::summary($order)['due_rial']);

        if ($deduct <= 0) {
            return;
        }

        CreditEntry::query()->create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'order_line_id' => null,
            'source' => CreditSource::ReturnOffset,
            'status' => CreditStatus::Available,
            'amount_rial' => $deduct,
            'reason' => sprintf('اعتبار خرج‌شدهٔ مرجوعی سفارش %s، کسرشده از مبلغ استرداد', $order->number),
        ]);

        $return->update(['credit_deducted_rial' => $deduct]);
    }

    private static function owed(Order $order, int $returned): int
    {
        // فقط وقتی مرجوعی هست طلبی هست؛ بیش‌پرداختِ بی‌مرجوعی موضوع دیگری است.
        return $returned === 0 ? 0 : max(0, $order->paid_rial - ($order->total_rial - $returned));
    }

    /** ثبت پولی که حسابدار بیرون سامانه برگرداند؛ تا سقف `due_rial`. */
    public function __invoke(
        Order $order,
        int $amountRial,
        string $method,
        ?string $reference,
        ?string $note,
        ?int $userId,
    ): OrderRefund {
        if (! in_array($method, self::METHODS, true)) {
            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, 'روش استرداد را انتخاب کنید.', ['method' => ['روش استرداد معتبر نیست.']]);
        }

        return DB::transaction(function () use ($order, $amountRial, $method, $reference, $note, $userId): OrderRefund {
            // قفل سفارش: دو استرداد هم‌زمان هر دو مانده را کامل نبینند.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $due = self::summary($order)['due_rial'];

            if ($amountRial <= 0 || $amountRial > $due) {
                $message = $due === 0
                    ? 'برای این سفارش مبلغی برای استرداد نمانده است.'
                    : sprintf('مبلغ استرداد باید بین ۱ تومان و %s باشد.', Fa::toman($due));

                throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, ['amount_rial' => [$message]]);
            }

            return OrderRefund::query()->create([
                'order_id' => $order->id,
                'amount_rial' => $amountRial,
                'method' => $method,
                'reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'created_by' => $userId,
            ]);
        });
    }
}
