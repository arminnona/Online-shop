<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Exceptions\ApiException;
use App\Models\AllocationTurn;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * رزرو موجودی یک محصول و تقسیمش بین مالک‌ها.
 *
 * ترتیب کار، و دلیل اینکه جابجا کردنش غلط است:
 *
 *   ۱. **قفل ردیف** روی دسته‌های محصول (`lockForUpdate`، فقط `stock_lots`). بدون این، دو
 *      خرید همزمان هر دو موجودی آزاد را یکسان می‌خوانند و یک کالا دو
 *      بار فروخته می‌شود. قفل روی دسته‌هاست، نه روی محصول، تا دو خرید
 *      از دو محصول مختلف معطل هم نشوند.
 *
 *   ۲. **تقسیم بین مالک‌ها**، به روش خودِ محصول (`allocation_strategy`،
 *      بخش ۱۰ SPEC). سه روش فقط جمع هر مالک را می‌خواهند؛ «اول‌ورود»
 *      تنها روشی است که به سطح دسته نیاز دارد (`FirstInFirstOutAcrossOwners`).
 *
 *   ۳. **داخل سهم هر مالک، همیشه اول‌ورود** (FIFO): قدیمی‌ترین دسته همان
 *      مالک اول خالی می‌شود — این قدم مستقل از روش تقسیم بالاست و با
 *      هر چهار روش یکسان اجرا می‌شود. اولویت تاریخ انقضا فاز ۳ است.
 *
 * رزرو تا **لغو دستی** سفارش باقی می‌ماند؛ انقضای خودکار نداریم.
 *
 * @see docs/SPEC.md بخش ۱۰ و ۱۲
 */
final class ReserveStock
{
    public function __construct(
        private readonly RecordMovement $record,
        private readonly EqualRoundRobin $equalRoundRobin,
        private readonly ProportionalToStock $proportionalToStock,
        private readonly PriorityOrder $priorityOrder,
        private readonly FirstInFirstOutAcrossOwners $firstInFirstOut,
    ) {}

    /**
     * @param  bool  $forPackage  رزرو برای پکیج است؛ موجودی کنارگذاشته هم قابل استفاده است
     * @return list<ReservedStock>
     *
     * @throws ApiException اگر موجودی آزاد کافی نباشد
     */
    public function __invoke(
        Product $product,
        int $qty,
        ?Model $source = null,
        ?int $userId = null,
        bool $forPackage = false,
    ): array {
        if ($qty <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تعداد رزرو باید بیشتر از صفر باشد.',
            );
        }

        return DB::transaction(function () use ($product, $qty, $source, $userId, $forPackage): array {
            /*
             | قفل فقط روی ردیف‌های `stock_lots`، به ترتیب شناسه.
             |
             | `lockForUpdate()` روی کوئری‌ای که با `owners` join دارد،
             | ردیف مالک‌ها را هم قفل می‌کرد (هر رزرو، همه رزروهای دیگرِ
             | همان مالک را معطل می‌کرد). ترتیب شناسه هم قفل‌ها را بین دو
             | تراکنش هم‌زمان یکسان می‌گیرد و جلوی بن‌بست را می‌گیرد؛
             | ترتیب نوبت مالک‌ها (که برای تقسیم لازم است) با شناسه یکی
             | نیست. خواندنِ بعدی چون قفل در دست است، نسخه تازه را می‌بیند.
             */
            StockLot::query()
                ->where('product_id', $product->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            /** @var \Illuminate\Database\Eloquent\Collection<int, StockLot> $lots */
            $lots = StockLot::query()
                ->where('product_id', $product->id)
                ->whereRaw('qty_on_hand > qty_reserved')
                // ترتیب نوبت مالک‌ها، و داخل هر مالک اول‌ورود.
                ->join('owners', 'owners.id', '=', 'stock_lots.owner_id')
                ->orderBy('owners.sort')
                ->orderBy('owners.id')
                ->orderBy('stock_lots.id')
                ->select('stock_lots.*')
                ->get();

            $lotsByOwner = $lots->groupBy('owner_id');

            // ترتیب این آرایه همان ترتیب نوبت است؛ `EqualRoundRobin` رویش
            // می‌چرخد، پس عوض کردن ترتیب، عدالت چرخش را خراب می‌کند.
            $freeByOwner = [];

            foreach ($lotsByOwner as $ownerId => $ownerLots) {
                $freeByOwner[(int) $ownerId] = (int) $ownerLots->sum(
                    fn (StockLot $lot): int => $lot->free()
                );
            }

            $this->assertEnough($product, $qty, array_sum($freeByOwner), $forPackage);

            $turn = AllocationTurn::query()->find($product->id);

            $allocation = match ($product->allocation_strategy) {
                AllocationStrategyType::EqualRoundRobin => $this->equalRoundRobin->split(
                    $qty,
                    $freeByOwner,
                    $turn?->last_owner_id,
                ),
                AllocationStrategyType::ProportionalToStock => $this->proportionalToStock->split(
                    $qty,
                    $freeByOwner,
                ),
                AllocationStrategyType::Priority => $this->priorityOrder->split($qty, $freeByOwner),
                // تنها روشی که به سطح دسته نیاز دارد، نه جمع هر مالک —
                // ترتیب سنی از همان دسته‌هایی می‌آید که بالا خوانده شدیم.
                AllocationStrategyType::FirstInFirstOut => $this->firstInFirstOut->split(
                    $qty,
                    $lots->map(
                        fn (StockLot $lot): LotStock => new LotStock($lot->id, $lot->owner_id, $lot->free()),
                    )->all(),
                ),
            };

            if (! $allocation->isComplete()) {
                throw $this->notEnough($allocation->total());
            }

            $reserved = [];

            foreach ($allocation->perOwner as $ownerId => $ownerQty) {
                $remaining = $ownerQty;

                /** @var Collection<int, StockLot> $ownerLots */
                $ownerLots = $lotsByOwner[$ownerId];

                foreach ($ownerLots as $lot) {
                    if ($remaining === 0) {
                        break;
                    }

                    $take = min($remaining, $lot->free());

                    if ($take === 0) {
                        continue;
                    }

                    ($this->record)(
                        lot: $lot,
                        type: StockMovementType::Reserve,
                        qty: $take,
                        source: $source,
                        userId: $userId,
                    );

                    $reserved[] = new ReservedStock(
                        stockLotId: $lot->id,
                        ownerId: (int) $ownerId,
                        qty: $take,
                        unitCostRial: $lot->unit_cost_rial,
                    );

                    $remaining -= $take;
                }
            }

            // نوبت فقط وقتی ذخیره می‌شود که واحد باقیمانده‌ای پخش شده
            // باشد؛ تقسیم کاملاً مساوی نوبت را جابجا نمی‌کند.
            if ($allocation->lastOwnerId !== null && $allocation->lastOwnerId !== $turn?->last_owner_id) {
                AllocationTurn::query()->updateOrCreate(
                    ['product_id' => $product->id],
                    ['last_owner_id' => $allocation->lastOwnerId],
                );
            }

            return $reserved;
        });
    }

    /**
     * موجودی کنارگذاشته برای پکیج، سهم فروش تکی را کم می‌کند.
     *
     * این عدد روی **محصول** است و به مالک بندی نشده، پس به‌عنوان سقف کل
     * اعمال می‌شود، نه با کم کردن از دسته‌ها.
     */
    private function assertEnough(Product $product, int $qty, int $totalFree, bool $forPackage): void
    {
        $available = $forPackage
            ? $totalFree
            : max(0, $totalFree - $product->reserved_for_packages);

        if ($qty > $available) {
            throw $this->notEnough($available);
        }
    }

    private function notEnough(int $available): ApiException
    {
        return ApiException::conflict(
            $available > 0
                ? sprintf('موجودی کافی نیست؛ %s عدد قابل رزرو است.', $available)
                : 'این کالا موجود نیست.',
            $available > 0 ? ErrorCode::INSUFFICIENT_STOCK : ErrorCode::OUT_OF_STOCK,
            ['available' => $available],
        );
    }
}
