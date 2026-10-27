<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Domain\Inventory\RecordMovement;
use App\Domain\Inventory\StockMovementType;
use App\Domain\Loyalty\OrderPoints;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\OrderLineReturn;
use App\Models\OrderLineShare;
use App\Models\StockLot;
use App\Support\ErrorCode;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * مرجوعی کامل یا جزئی یک ردیف سفارش — SPEC بخش ۱۳.
 *
 * کالا به دسته همان مالکی که از آن فروخته شده برمی‌گردد (نه دسته تازه)
 * و تخصیص‌های آن ردیف به همان نسبت کوچک می‌شوند؛ سود، کارمزد و اعتبار
 * با `RecomputeLineAccounting` از روی تخصیص‌های تازه دوباره حساب
 * می‌شوند — دقیقاً مثل اینکه این ردیف از اول با تعداد کمتر فروخته شده
 * بود.
 *
 * تعداد مرجوعی (`qty`) به **واحد فروش** است ولی تخصیص‌ها به واحد پایه؛
 * برای محصول با ضریب واحد و برای پکیج به سهم هر جزء تبدیل می‌شود.
 *
 * فقط روی سفارش‌هایی ممکن است که کالا واقعاً **خارج شده** باشد
 * (`OrderStage::hasShipped`)؛ پیش از آن، راه درست «لغو» است.
 *
 * امتیاز وفاداریِ سفارش هم به مبلغ خالصِ تازه می‌رسد (`OrderPoints::applyReturn`)،
 * اگر پیش‌تر داده شده باشد. پولی که باید برگردد و کسر اعتبار خرج‌شده در
 * `ReturnRefund` است.
 *
 * @see docs/SPEC.md بخش ۱۳ — docs/ACCOUNTING.md بخش ۵ و ۶
 */
final class ReturnOrderLine
{
    public function __construct(
        private readonly RecordMovement $record,
        private readonly RecomputeLineAccounting $recompute,
    ) {}

    public function __invoke(OrderLine $line, int $qty, string $reason, ?int $userId = null): OrderLineReturn
    {
        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'دلیل مرجوعی را بنویسید.',
                ['reason' => ['دلیل را وارد کنید.']],
            );
        }

        return DB::transaction(function () use ($line, $qty, $reason, $userId): OrderLineReturn {
            /*
             | قفل: اول سفارش، بعد ردیف، بعد تخصیص‌ها (همان ترتیب
             | `AdvanceStage`) و **بعد** از قفل دوباره خوانده می‌شوند —
             | `returned_qty` و مرحله‌ای که فراخوان در دست داشت ممکن است
             | قدیمی باشد، و دو مرجوعی هم‌زمان هر دو سقف را سالم می‌دیدند.
             */
            $orderId = (int) OrderLine::query()->whereKey($line->id)->value('order_id');
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $line = OrderLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $order->load('customer.group');

            if (! $order->stage->hasShipped()) {
                throw ApiException::conflict(
                    'این سفارش هنوز ارسال نشده؛ به‌جای مرجوعی از «لغو» استفاده کنید.',
                    ErrorCode::CONFLICT,
                );
            }

            if ($qty <= 0 || $qty > $line->remainingQty()) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    sprintf('تعداد مرجوعی باید بین ۱ و %s باشد.', $line->remainingQty()),
                );
            }

            /** @var Collection<int, OrderAllocation> $allocations */
            $allocations = OrderAllocation::query()
                ->where('order_line_id', $line->id)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $allocationsByShare = $allocations->groupBy('order_line_share_id');

            $shares = OrderLineShare::query()->where('order_line_id', $line->id)->orderBy('id')->get();

            $previouslyReturned = $line->returned_qty;
            $newReturned = $previouslyReturned + $qty;

            foreach ($shares as $share) {
                /*
                 | `qty` به واحد فروش است ولی تخصیص‌ها به **واحد پایه**
                 | (محصول: qty × ضریب) و، برای پکیج، به تفکیک جزء. تعداد
                 | هر جزء از نسبت مرجوعیِ **تجمعی** حساب می‌شود، نه از
                 | تعداد باقیمانده: مرجوعی‌های متوالی همیشه به همان
                 | جمعی می‌رسند که یک مرجوعی یکجا می‌رسید.
                 */
                $units = intdiv($share->qty * $newReturned, $line->qty)
                    - intdiv($share->qty * $previouslyReturned, $line->qty);

                if ($units === 0) {
                    continue;
                }

                $shareAllocations = ($allocationsByShare->get($share->id) ?? collect())->values();

                if ((int) $shareAllocations->sum('qty') < $units) {
                    throw ApiException::conflict(
                        'تخصیص‌های این ردیف کمتر از تعداد مرجوعی است؛ احتمالاً مرجوعی قبلی ثبت شده.',
                        ErrorCode::CONFLICT,
                    );
                }

                // تعداد مرجوعیِ این جزء بین تخصیص‌هایش، به نسبت تعداد
                // هر کدام — با بزرگ‌ترین باقیمانده تا جمع دقیقاً units بماند.
                $returnedPerAllocation = Money::split($units, $shareAllocations->pluck('qty')->all());

                foreach ($shareAllocations as $index => $allocation) {
                    $this->returnAllocation($allocation, $returnedPerAllocation[$index], $order, $reason, $userId);
                }
            }

            // «$recompute» خودش اعتبار این ردیف را از روی تخصیص‌های
            // کوچک‌شده دوباره حساب می‌کند و دلتا را به شکل یک ردیف
            // `credit_entries` منفی ثبت می‌کند — نیازی به ثبت دوباره
            // اینجا نیست؛ فقط برای لاگ همین ردیف، عددش را نگه می‌داریم.
            $earnedBefore = $line->earned_credit_rial;

            // `returned_qty` پیش از حساب مجدد به‌روز می‌شود: سقف اعتبار
            // به تعداد باقیمانده بسته است.
            $line->update(['returned_qty' => $newReturned]);

            ($this->recompute)($line, $order);

            $returnedCredit = max(0, $earnedBefore - $line->refresh()->earned_credit_rial);

            /*
             | مبلغ‌های برگشتی به نسبت qty از **تعداد کل اصلی ردیف** —
             | همانی که net_rial و vat_rial رویش حساب شده‌اند؛ خودِ ردیف
             | دست‌نخورده می‌ماند. حساب **تجمعی** و با کف است (نه تقسیم
             | تازه روی هر مرجوعی): هر مرجوعی تفاضل دو جمع تجمعی است، پس
             | جمع همه مرجوعی‌ها همیشه دقیقاً جمع حالت «یکجا» می‌شود و
             | مرجوعی کامل دقیقاً net و vat ردیف را برمی‌گرداند.
             */
            $returnedNet = intdiv($line->net_rial * $newReturned, $line->qty)
                - intdiv($line->net_rial * $previouslyReturned, $line->qty);
            $returnedVat = intdiv($line->vat_rial * $newReturned, $line->qty)
                - intdiv($line->vat_rial * $previouslyReturned, $line->qty);

            $return = OrderLineReturn::query()->create([
                'order_line_id' => $line->id,
                'qty' => $qty,
                'reason' => $reason,
                'net_rial' => $returnedNet,
                'vat_rial' => $returnedVat,
                'credit_reversed_rial' => $returnedCredit,
                'created_by' => $userId,
            ]);

            app(OrderPoints::class)->applyReturn($order, $return->id);

            // سهم اعتبار به کیف برمی‌گردد و اعتبار خرج‌شده از مبلغ استرداد کم می‌شود.
            ReturnRefund::settle($order, $return);

            return $return;
        });
    }

    /**
     * کالای یک تخصیص را به دسته‌اش برمی‌گرداند و تخصیص را کوچک می‌کند.
     *
     * کارمزد از **سود باقیمانده** و با همان فرمول ثبت سفارش دوباره
     * حساب می‌شود (`percentFloor` روی سود مثبت، شریک اصلی صفر) — نه
     * `min(کارمزد قبلی, سود)` که کارمزد را با مرجوعی کم نمی‌کرد.
     */
    private function returnAllocation(
        OrderAllocation $allocation,
        int $returnQty,
        Order $order,
        string $reason,
        ?int $userId,
    ): void {
        if ($returnQty === 0) {
            return;
        }

        $lot = StockLot::query()->whereKey($allocation->stock_lot_id)->lockForUpdate()->firstOrFail();

        ($this->record)(
            lot: $lot,
            type: StockMovementType::ReturnIn,
            qty: $returnQty,
            reason: $reason,
            source: $order,
            userId: $userId,
        );

        $remainingQty = $allocation->qty - $returnQty;

        if ($remainingQty === 0) {
            $allocation->delete();

            return;
        }

        [$remainingNet] = Money::split($allocation->net_share_rial, [$remainingQty, $returnQty]);
        $remainingCost = $remainingQty * $allocation->unit_cost_rial;
        $remainingProfit = $remainingNet - $remainingCost;
        $remainingCommission = $allocation->owner_type === OwnerType::Core
            ? 0
            : Money::percentFloor(max(0, $remainingProfit), $allocation->commission_rate_bp);

        $allocation->update([
            'qty' => $remainingQty,
            'net_share_rial' => $remainingNet,
            'cost_rial' => $remainingCost,
            'profit_rial' => $remainingProfit,
            'commission_rial' => $remainingCommission,
            'owner_profit_rial' => $remainingProfit - $remainingCommission,
        ]);
    }
}
