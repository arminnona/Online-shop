<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\StockLot;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * ثبت رسید ورود: دسته‌های موجودی و حرکت‌های ورود را می‌سازد.
 *
 * همه در یک تراکنش: رسیدی که نیمی از ردیف‌هایش موجودی ساخته باشد،
 * بدتر از رسیدی است که اصلاً ثبت نشده — چون انباردار فکر می‌کند کار
 * انجام شده.
 *
 * هر ردیف **دسته تازه** می‌سازد و با دسته موجود ادغام نمی‌شود، حتی اگر
 * کالا و مالک و قیمت خرید یکی باشند. دلیلش در migration ردیف‌های رسید
 * نوشته شده: قیمت خرید هر دسته مبنای سود همان دسته است.
 *
 * @see docs/SPEC.md بخش ۹
 */
final class ReceiveGoods
{
    public function __construct(private readonly RecordMovement $record) {}

    /**
     * @param  list<array{product_id: int, owner_id: int, qty: int, unit_cost_rial: int, batch_no?: string|null, expires_at?: string|null}>  $lines
     */
    public function __invoke(
        array $lines,
        ?string $receivedAt = null,
        ?string $note = null,
        ?int $userId = null,
    ): GoodsReceipt {
        $warehouse = Warehouse::default();

        return DB::transaction(function () use ($lines, $receivedAt, $note, $userId, $warehouse): GoodsReceipt {
            $receipt = GoodsReceipt::query()->create([
                'warehouse_id' => $warehouse->id,
                // تاریخ خالی یعنی «همین حالا»؛ فرم آن را نمی‌پرسد.
                'received_at' => $receivedAt ?? now(),
                'note' => $note,
                'created_by' => $userId,
            ]);

            foreach ($lines as $line) {
                $lot = StockLot::query()->create([
                    'product_id' => $line['product_id'],
                    'owner_id' => $line['owner_id'],
                    'warehouse_id' => $warehouse->id,
                    'unit_cost_rial' => $line['unit_cost_rial'],
                    'batch_no' => $line['batch_no'] ?? null,
                    'expires_at' => $line['expires_at'] ?? null,
                    // موجودی با حرکت ورود اضافه می‌شود، نه اینجا: تا
                    // جمع حرکت‌ها همیشه با موجودی بخواند.
                    'qty_on_hand' => 0,
                ]);

                GoodsReceiptLine::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'product_id' => $line['product_id'],
                    'owner_id' => $line['owner_id'],
                    'stock_lot_id' => $lot->id,
                    'qty' => $line['qty'],
                    'unit_cost_rial' => $line['unit_cost_rial'],
                    'batch_no' => $line['batch_no'] ?? null,
                    'expires_at' => $line['expires_at'] ?? null,
                ]);

                ($this->record)(
                    lot: $lot,
                    type: StockMovementType::Receipt,
                    qty: $line['qty'],
                    source: $receipt,
                    userId: $userId,
                );
            }

            return $receipt->load('lines');
        });
    }
}
