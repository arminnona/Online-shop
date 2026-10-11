<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Models\Owner;
use App\Support\Money;

/**
 * سود، کارمزد و اعتبارِ **یک ردیف سفارش** — اجرای ACCOUNTING §۵ و §۶.
 *
 * هیچ چیزی نمی‌خواند و نمی‌نویسد: ورودی و خروجی و بس. برای همین مثال
 * کامل ACCOUNTING را می‌شود بی دیتابیس، عدد‌به‌عدد تست کرد — و شده.
 *
 * ترتیب حساب، و دلیل اینکه جابجا کردنش نتیجه را عوض می‌کند:
 *
 *   ۱. **سود هر تخصیص:** `netShare − cost`. کارمزد شریک عادی روی سود
 *      **مثبت** حساب می‌شود؛ زیان کامل به حساب خود مالک می‌رود.
 *
 *   ۲. **تقسیم کارمزد بین شرکای اصلی** به درصد سهمشان. بین *همه* شرکای
 *      اصلی، نه فقط آن‌هایی که در این ردیف موجودی داشتند: شریک اصلی
 *      مالک کسب‌وکار است، نه فقط مالک کالا.
 *
 *   ۳. **استخر اعتبار:** `poolShare = max(0, سود − کارمزدِ داده) + سهم از
 *      کارمزد`، و `corePool` جمع آن‌ها.
 *
 *   ۴. **اعتبار کسب‌شده:** کمینه سه عدد — درصد اعتبار مشتری، سقف کالا، و
 *      `corePool`. سومی قاعده «بدون ضرر» است: اعتبار هیچ‌وقت بیشتر از
 *      سودی که شرکای اصلی از این ردیف دارند نمی‌شود، پس سود کسی منفی
 *      نمی‌شود.
 *
 *   ۵. **هزینه اعتبار** به نسبت `poolShare` بین شرکای اصلی تقسیم
 *      می‌شود، با روش بزرگ‌ترین باقیمانده تا یک ریال گم نشود.
 *
 * @see docs/ACCOUNTING.md بخش ۵ و ۶ — docs/DECISIONS.md تصمیم ۸۰
 */
final class LineAccounting
{
    /**
     * @param  list<array{share_index: int, owner_id: int, stock_lot_id: int, qty: int, unit_cost_rial: int}>  $allocations
     *                                                                                                                       تخصیص‌ها، به ترتیبی که واحدهای هر جزء مصرف می‌شوند
     * @param  list<list<int>>  $perUnitNet  مبلغ net هر واحد، به تفکیک جزء
     * @param  array<int, Owner>  $owners  مالک‌های دخیل، به شناسه
     * @param  list<Owner>  $coreOwners  همه شرکای اصلی فعال — گیرندگان کارمزد
     * @param  int  $creditRateBp  درصد اعتبار مشتری، به صدم درصد
     * @param  int|null  $creditCapPerUnitRial  سقف اعتبار هر واحد؛ null یعنی این کالا اعتبار نمی‌دهد
     * @param  int  $cappedQty  تعدادی که سقف در آن ضرب می‌شود (واحد پایه)
     */
    public function compute(
        array $allocations,
        array $perUnitNet,
        array $owners,
        array $coreOwners,
        int $creditRateBp,
        ?int $creditCapPerUnitRial,
        int $cappedQty,
    ): LineAccountingResult {
        $priced = $this->priceAllocations($allocations, $perUnitNet, $owners);

        return $this->fromPriced($priced, $owners, $coreOwners, $creditRateBp, $creditCapPerUnitRial, $cappedQty);
    }

    /**
     * همان حساب `compute()`، اما از تخصیص‌های **از قبل قیمت‌گذاری‌شده**
     * شروع می‌کند — همان شکلی که `priceAllocations()` تولید می‌کند و
     * در `order_allocations` ذخیره می‌شود.
     *
     * برای **جابجایی دستی دفتر مالکیت** لازم است: وقتی تعدادی از یک
     * تخصیص به مالک دیگری منتقل می‌شود، سهم هر واحد از `net` قبلاً
     * معلوم است (از خود ردیف تخصیص) و نیازی به فهرست per-unit نیست که
     * دیگر نگه داشته نمی‌شود.
     *
     * @param  list<array<string, mixed>>  $priced
     * @param  array<int, Owner>  $owners
     * @param  list<Owner>  $coreOwners
     */
    public function fromPriced(
        array $priced,
        array $owners,
        array $coreOwners,
        int $creditRateBp,
        ?int $creditCapPerUnitRial,
        int $cappedQty,
    ): LineAccountingResult {
        $byOwner = $this->groupByOwner($priced, $owners);

        $commissionPool = array_sum(array_map(
            fn (array $row): int => $row['commission_paid_rial'],
            $byOwner,
        ));

        $byOwner = $this->shareCommission($byOwner, $coreOwners, $commissionPool);
        $byOwner = $this->fillPoolShares($byOwner);

        $corePool = array_sum(array_map(
            fn (array $row): int => $row['pool_share_rial'],
            array_filter($byOwner, fn (array $row): bool => $row['owner_type'] === OwnerType::Core->value),
        ));

        $lineNet = array_sum(array_map(
            fn (array $row): int => $row['net_rial'],
            $byOwner,
        ));

        $earned = $this->earnedCredit(
            $lineNet,
            $creditRateBp,
            $creditCapPerUnitRial,
            $cappedQty,
            $corePool,
        );

        $byOwner = $this->chargeCredit($byOwner, $earned, $corePool);

        return new LineAccountingResult(
            allocations: $priced,
            ownerShares: array_values($byOwner),
            lineNetRial: $lineNet,
            corePoolRial: $corePool,
            earnedCreditRial: $earned,
        );
    }

    /**
     * سود هر تخصیص.
     *
     * `netShare` از **برش فهرست net هر واحد** می‌آید، نه از ضرب در
     * میانگین: تقسیم با بزرگ‌ترین باقیمانده انجام شده و واحدها ممکن است
     * یک ریال با هم تفاوت داشته باشند. ضرب در میانگین، جمع سهم‌ها را از
     * net جزء جدا می‌کرد.
     *
     * @param  list<array{share_index: int, owner_id: int, stock_lot_id: int, qty: int, unit_cost_rial: int}>  $allocations
     * @param  list<list<int>>  $perUnitNet
     * @param  array<int, Owner>  $owners
     * @return list<array<string, mixed>>
     */
    private function priceAllocations(array $allocations, array $perUnitNet, array $owners): array
    {
        // نشانگر مصرف‌شده هر جزء: تخصیص بعدی از همان‌جا ادامه می‌دهد.
        $cursor = [];
        $priced = [];

        foreach ($allocations as $allocation) {
            $shareIndex = $allocation['share_index'];
            $from = $cursor[$shareIndex] ?? 0;
            $qty = $allocation['qty'];

            $netShare = array_sum(array_slice($perUnitNet[$shareIndex] ?? [], $from, $qty));
            $cursor[$shareIndex] = $from + $qty;

            $owner = $owners[$allocation['owner_id']];
            $cost = $qty * $allocation['unit_cost_rial'];
            $profit = $netShare - $cost;

            /*
             | کارمزد روی سود **مثبت**، و با **کف** نه گرد کردن.
             |
             | روی زیان صفر است، وگرنه شریک عادی برای فروشِ ضررده هم پول
             | می‌داد — و قاعده ACCOUNTING §۵ می‌گوید زیان کامل به حساب
             | خود مالک است.
             |
             | `percentFloor` و نه `percent`: سند صریحاً `floor` نوشته،
             | چون گرد کردن به بالا یک ریال بیشتر از شریک می‌گرفت.
             */
            $commission = $owner->type === OwnerType::Regular
                ? Money::percentFloor(max(0, $profit), $owner->commission_rate_bp)
                : 0;

            $priced[] = [
                'share_index' => $shareIndex,
                'stock_lot_id' => $allocation['stock_lot_id'],
                'owner_id' => $allocation['owner_id'],
                'owner_type' => $owner->type->value,
                'commission_rate_bp' => $owner->commission_rate_bp,
                'qty' => $qty,
                'unit_cost_rial' => $allocation['unit_cost_rial'],
                'net_share_rial' => $netShare,
                'cost_rial' => $cost,
                'profit_rial' => $profit,
                'commission_rial' => $commission,
                'owner_profit_rial' => $profit - $commission,
            ];
        }

        return $priced;
    }

    /**
     * جمع تخصیص‌ها به تفکیک مالک.
     *
     * @param  list<array<string, mixed>>  $priced
     * @param  array<int, Owner>  $owners
     * @return array<int, array<string, mixed>>
     */
    private function groupByOwner(array $priced, array $owners): array
    {
        $byOwner = [];

        foreach ($priced as $row) {
            $ownerId = $row['owner_id'];

            $byOwner[$ownerId] ??= $this->emptyOwnerShare($ownerId, $owners[$ownerId]->type->value);

            $byOwner[$ownerId]['qty'] += $row['qty'];
            $byOwner[$ownerId]['net_rial'] += $row['net_share_rial'];
            $byOwner[$ownerId]['cost_rial'] += $row['cost_rial'];
            $byOwner[$ownerId]['profit_rial'] += $row['profit_rial'];
            $byOwner[$ownerId]['commission_paid_rial'] += $row['commission_rial'];
        }

        return $byOwner;
    }

    /**
     * کارمزد را بین شرکای اصلی به درصد سهمشان تقسیم می‌کند.
     *
     * شریک اصلی‌ای که در این ردیف موجودی نداشته هم ردیف می‌گیرد، با
     * تعداد صفر: کارمزد درآمد کسب‌وکار است، نه درآمد کالا.
     *
     * اگر هیچ شریک اصلی فعالی نباشد، کارمزد **تقسیم نمی‌شود** و پیش
     * فروشگاه می‌ماند. جایگزینش — دادنش به شرکای عادی — یعنی کسی که
     * کارمزد داده همان را پس بگیرد.
     *
     * @param  array<int, array<string, mixed>>  $byOwner
     * @param  list<Owner>  $coreOwners
     * @return array<int, array<string, mixed>>
     */
    private function shareCommission(array $byOwner, array $coreOwners, int $commissionPool): array
    {
        if ($coreOwners === [] || $commissionPool === 0) {
            return $byOwner;
        }

        $weights = array_map(fn (Owner $owner): int => $owner->core_share_bp, $coreOwners);

        // جمع درصد سهم‌ها صفر باشد (پیکربندی نیمه‌کاره) یعنی وزنی برای
        // تقسیم نیست؛ مساوی پخش می‌شود تا ریالی گم نشود.
        if (array_sum($weights) === 0) {
            $weights = array_fill(0, count($coreOwners), 1);
        }

        $shares = Money::split($commissionPool, $weights);

        foreach ($coreOwners as $index => $owner) {
            $byOwner[$owner->id] ??= $this->emptyOwnerShare($owner->id, $owner->type->value);
            $byOwner[$owner->id]['commission_share_rial'] += $shares[$index];
        }

        return $byOwner;
    }

    /**
     * @param  array<int, array<string, mixed>>  $byOwner
     * @return array<int, array<string, mixed>>
     */
    private function fillPoolShares(array $byOwner): array
    {
        foreach ($byOwner as $ownerId => $row) {
            if ($row['owner_type'] !== OwnerType::Core->value) {
                // شریک عادی در استخر اعتبار نیست و هزینه‌اش را نمی‌دهد.
                $byOwner[$ownerId]['pool_share_rial'] = 0;

                continue;
            }

            $byOwner[$ownerId]['pool_share_rial'] =
                max(0, $row['profit_rial'] - $row['commission_paid_rial'])
                + $row['commission_share_rial'];
        }

        return $byOwner;
    }

    /**
     * اعتباری که این ردیف می‌سازد — کمینه سه سقف.
     *
     * سقف خالی یعنی **صفر**، نه بی‌نهایت (ACCOUNTING §۶: «سقف خالی ⇒
     * ۰»): اعتبار دادن تصمیم آگاهانه است و کالایی که سقفش تعیین نشده
     * نباید بی‌خبر اعتبار بسازد.
     */
    private function earnedCredit(
        int $lineNet,
        int $creditRateBp,
        ?int $capPerUnit,
        int $cappedQty,
        int $corePool,
    ): int {
        if ($capPerUnit === null || $creditRateBp <= 0 || $corePool <= 0) {
            return 0;
        }

        return max(0, min(
            // کف، نه گرد کردن: ACCOUNTING §۶.
            Money::percentFloor(max(0, $lineNet), $creditRateBp),
            $capPerUnit * $cappedQty,
            $corePool,
        ));
    }

    /**
     * هزینه اعتبار را به نسبت سهم از استخر بین شرکای اصلی تقسیم می‌کند.
     *
     * @param  array<int, array<string, mixed>>  $byOwner
     * @return array<int, array<string, mixed>>
     */
    private function chargeCredit(array $byOwner, int $earned, int $corePool): array
    {
        $coreIds = array_keys(array_filter(
            $byOwner,
            fn (array $row): bool => $row['owner_type'] === OwnerType::Core->value,
        ));

        if ($earned > 0 && $corePool > 0 && $coreIds !== []) {
            $weights = array_map(
                fn (int $ownerId): int => $byOwner[$ownerId]['pool_share_rial'],
                $coreIds,
            );

            $costs = Money::split($earned, $weights);

            foreach ($coreIds as $index => $ownerId) {
                $byOwner[$ownerId]['credit_cost_rial'] = $costs[$index];
            }
        }

        foreach ($byOwner as $ownerId => $row) {
            $byOwner[$ownerId]['final_profit_rial'] =
                $row['profit_rial']
                - $row['commission_paid_rial']
                + $row['commission_share_rial']
                - $row['credit_cost_rial'];
        }

        return $byOwner;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyOwnerShare(int $ownerId, string $ownerType): array
    {
        return [
            'owner_id' => $ownerId,
            'owner_type' => $ownerType,
            'qty' => 0,
            'net_rial' => 0,
            'cost_rial' => 0,
            'profit_rial' => 0,
            'commission_paid_rial' => 0,
            'commission_share_rial' => 0,
            'pool_share_rial' => 0,
            'credit_cost_rial' => 0,
            'final_profit_rial' => 0,
        ];
    }
}
