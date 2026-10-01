<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Inventory\StockMovementType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * حرکت موجودی — ردیف تغییرناپذیر.
 *
 * `$timestamps = false` و `UPDATED_AT = null` نیستند؛ جدول فقط
 * `created_at` دارد. این مدل **به عمد** متد به‌روزرسانی ندارد و
 * `$guarded` خالی هم نیست: ساخت حرکت فقط از `RecordMovement` می‌گذرد
 * تا دسته و حرکت با هم و در یک تراکنش عوض شوند.
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property int $stock_lot_id
 * @property int $product_id
 * @property int $owner_id
 * @property int $warehouse_id
 * @property StockMovementType $type
 * @property int $qty
 * @property int $unit_cost_rial
 * @property string|null $reason
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
class StockMovement extends Model
{
    /**
     * جدول `updated_at` ندارد، چون ردیف هرگز عوض نمی‌شود.
     */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'stock_lot_id',
        'product_id',
        'owner_id',
        'warehouse_id',
        'type',
        'qty',
        'unit_cost_rial',
        'reason',
        'source_type',
        'source_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'qty' => 'integer',
            'unit_cost_rial' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<StockLot, $this>
     */
    public function stockLot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class);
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
     * منبع حرکت: رسید، سفارش یا اصلاح دستی (که منبعی ندارد).
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
