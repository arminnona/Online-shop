<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StockLotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * دسته موجودی: کالا × مالک × قیمت خرید (× سری ساخت).
 *
 * تعدادها به واحد پایه محصول شمرده می‌شوند.
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property int $product_id
 * @property int $owner_id
 * @property int $warehouse_id
 * @property int $unit_cost_rial
 * @property string|null $batch_no
 * @property CarbonImmutable|null $expires_at
 * @property int $qty_on_hand
 * @property int $qty_reserved
 */
class StockLot extends Model
{
    /** @use HasFactory<StockLotFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'qty_on_hand' => 0,
        'qty_reserved' => 0,
    ];

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'owner_id',
        'warehouse_id',
        'unit_cost_rial',
        'batch_no',
        'expires_at',
        'qty_on_hand',
        'qty_reserved',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_cost_rial' => 'integer',
            'qty_on_hand' => 'integer',
            'qty_reserved' => 'integer',
            'expires_at' => 'date',
        ];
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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** موجودی آزاد این دسته. */
    public function free(): int
    {
        return $this->qty_on_hand - $this->qty_reserved;
    }
}
