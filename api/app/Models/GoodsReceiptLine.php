<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ردیف رسید ورود. هر ردیف یک دسته موجودی می‌سازد.
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $product_id
 * @property int $owner_id
 * @property int|null $stock_lot_id
 * @property int $qty
 * @property int $unit_cost_rial
 * @property string|null $batch_no
 * @property CarbonImmutable|null $expires_at
 */
class GoodsReceiptLine extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'goods_receipt_id',
        'product_id',
        'owner_id',
        'stock_lot_id',
        'qty',
        'unit_cost_rial',
        'batch_no',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_cost_rial' => 'integer',
            'expires_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Owner, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    /**
     * @return BelongsTo<StockLot, $this>
     */
    public function stockLot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class);
    }
}
