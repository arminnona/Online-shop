<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\OrderLineOwnerShare;
use App\Models\Owner;

/**
 * سود، کارمزد و اعتبارِ **کل یک ردیف سفارش** را از روی `order_allocations`
 * فعلی‌اش دوباره می‌سازد — نقطه مشترک «جابجایی دستی» (`ReassignAllocation`)
 * و «مرجوعی» (`ReturnOrderLine`)، چون هر دو تخصیص‌های یک ردیف را عوض
 * می‌کنند و باید از روی **همه** تخصیص‌ها (نه فقط بخش تغییریافته) دوباره
 * حساب کنند؛ کارمزد بین همه شرکای اصلی مشترک است.
 *
 * **درصد اعتبار** از عکس لحظه ثبت سفارش می‌آید (`order_lines.credit_rate_bp`)
 * و فقط برای ردیف‌های قدیمیِ بی‌عکس به درصد فعلی مشتری برمی‌گردد. سقف
 * اعتبار هم به **تعداد باقیمانده** (پس از مرجوعی) محدود می‌شود.
 *
 * مالکی که دیگر در تخصیص‌ها نیست (جابجایی کامل، یا مرجوعی کامل)
 * ردیف سهمش **صفر می‌شود** — حذف نمی‌شود چون `credit_expiry_refunds`
 * به آن اشاره می‌کند، و چون صفرِ کامل همه CHECKها را برقرار نگه می‌دارد.
 * دلتای اعتبار اگر ردیف سفارش بسته شده باشد، همان لحظه قابل‌خرج ثبت
 * می‌شود (نه «در انتظار» برای همیشه).
 *
 * @see docs/ACCOUNTING.md بخش ۵ و ۶
 */
final class RecomputeLineAccounting
{
    public function __construct(
        private readonly LineAccounting $accounting,
    ) {}

    public function __invoke(OrderLine $line, Order $order): void
    {
        $allocations = OrderAllocation::query()->where('order_line_id', $line->id)->get();

        $priced = $allocations->map(fn (OrderAllocation $allocation): array => [
            'owner_id' => $allocation->owner_id,
            'owner_type' => $allocation->owner_type->value,
            'qty' => $allocation->qty,
            'net_share_rial' => $allocation->net_share_rial,
            'cost_rial' => $allocation->cost_rial,
            'profit_rial' => $allocation->profit_rial,
            'commission_rial' => $allocation->commission_rial,
        ])->all();

        $coreOwners = Owner::query()->where('type', OwnerType::Core)->where('is_active', true)
            ->orderBy('sort')->orderBy('id')->get()->all();

        $ownersById = [];

        foreach ($allocations as $allocation) {
            $ownersById[$allocation->owner_id] ??= Owner::query()->findOrFail($allocation->owner_id);
        }

        foreach ($coreOwners as $owner) {
            $ownersById[$owner->id] ??= $owner;
        }

        $result = $priced === []
            ? null
            : $this->accounting->fromPriced(
                priced: $priced,
                owners: $ownersById,
                coreOwners: $coreOwners,
                creditRateBp: $line->credit_rate_bp ?? $order->customer->credit_rate_bp,
                creditCapPerUnitRial: $line->credit_cap_per_unit_rial,
                cappedQty: $this->remainingBaseQty($line),
            );

        $existingShares = OrderLineOwnerShare::query()
            ->where('order_line_id', $line->id)
            ->get()
            ->keyBy('owner_id');

        $ownerShareRows = $result?->ownerShares ?? [];

        foreach ($ownerShareRows as $row) {
            $existing = $existingShares->get($row['owner_id']);
            $share = $existing ?? new OrderLineOwnerShare(['order_line_id' => $line->id, 'owner_id' => $row['owner_id']]);

            $share->fill($row);
            $share->save();
        }

        // مالکانی که دیگر در نتیجه نیستند: صفر کردن همه ستون‌ها.
        $presentOwnerIds = array_map(fn (array $row): int => $row['owner_id'], $ownerShareRows);

        foreach ($existingShares as $ownerId => $share) {
            if (in_array((int) $ownerId, $presentOwnerIds, true)) {
                continue;
            }

            $share->fill([
                'qty' => 0,
                'net_rial' => 0,
                'cost_rial' => 0,
                'profit_rial' => 0,
                'commission_paid_rial' => 0,
                'commission_share_rial' => 0,
                'pool_share_rial' => 0,
                'credit_cost_rial' => 0,
                'final_profit_rial' => 0,
            ]);
            $share->save();
        }

        $previousEarned = $line->earned_credit_rial;
        $newEarned = $result?->earnedCreditRial ?? 0;
        $delta = $newEarned - $previousEarned;

        if ($delta !== 0 && ! $order->earningsRecognized()) {
            // سفارش هنوز کامل پرداخت نشده: اعتباری ثبت نشده که دلتا بخواهد.
            // فقط عدد موقتی ردیف به‌روز می‌شود؛ ردیف اعتبار با پرداخت
            // کامل (`RecognizeOrderEarnings`) از همین عدد ساخته می‌شود.
            $line->update(['earned_credit_rial' => $newEarned]);
        } elseif ($delta !== 0) {
            $expiryDays = $order->customer->group->default_credit_expiry_days;

            CreditEntry::query()->create([
                'customer_id' => $order->customer_id,
                'order_id' => $order->id,
                'order_line_id' => $line->id,
                'source' => CreditSource::Purchase,
                // سفارش بسته شده دیگر `releaseCredit` ندارد؛ دلتا باید
                // همان لحظه با ردیف‌های قبلی هم‌وضعیت شود.
                'status' => $order->stage === OrderStage::Closed ? CreditStatus::Available : CreditStatus::Pending,
                'amount_rial' => $delta,
                // انقضا فقط برای اعتبار آزادشده؛ اعتبار در انتظار هنگام
                // بسته شدن سفارش (`AdvanceStage::releaseCredit`) انقضا می‌گیرد.
                'expires_at' => $order->stage === OrderStage::Closed && $expiryDays !== null
                    ? now()->addDays($expiryDays)
                    : null,
            ]);

            $line->update(['earned_credit_rial' => $newEarned]);
        }
    }

    /**
     * تعداد واحد پایه‌ای که هنوز مرجوع نشده؛ سقف اعتبار در همین ضرب می‌شود.
     */
    private function remainingBaseQty(OrderLine $line): int
    {
        if ($line->qty <= 0) {
            return 0;
        }

        return intdiv($line->base_qty * max(0, $line->qty - $line->returned_qty), $line->qty);
    }
}
