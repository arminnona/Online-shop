<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Models\StockLot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * آزادسازی رزرو — قرینه `ReserveStock`.
 *
 * نوبت چرخش را **برنمی‌گرداند**. اگر سفارشی لغو شود، نوبت همان‌جا که
 * هست می‌ماند؛ برگرداندنش یعنی مالک بعدی نوبتش را از دست می‌دهد و
 * چرخش به‌جای عادلانه‌تر شدن، به ترتیب لغو سفارش‌ها وابسته می‌شود.
 *
 * @see docs/SPEC.md بخش ۹ و ۱۲
 */
final class ReleaseStock
{
    public function __construct(private readonly RecordMovement $record) {}

    /**
     * @param  list<array{stock_lot_id: int, qty: int}>  $reservations
     */
    public function __invoke(array $reservations, ?Model $source = null, ?int $userId = null): void
    {
        DB::transaction(function () use ($reservations, $source, $userId): void {
            foreach ($reservations as $reservation) {
                $lot = StockLot::query()
                    ->whereKey($reservation['stock_lot_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                ($this->record)(
                    lot: $lot,
                    // منفی روی ستون رزرو یعنی آزادسازی.
                    type: StockMovementType::Release,
                    qty: -$reservation['qty'],
                    source: $source,
                    userId: $userId,
                );
            }
        });
    }
}
