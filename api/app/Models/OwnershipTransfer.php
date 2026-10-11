<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * انتقال مالکیت مستقیم بین دو شریک — خارج از هر سفارش.
 *
 * فقط-درج؛ خودِ تغییر موجودی با دو `StockMovementType::Transfer` ثبت
 * می‌شود و این ردیف فقط دلیل و قیمت توافق را نگه می‌دارد.
 *
 * @see docs/SPEC.md بخش ۱۱
 *
 * @property int $id
 * @property int $product_id
 * @property int $from_owner_id
 * @property int $to_owner_id
 * @property int $from_stock_lot_id
 * @property int $to_stock_lot_id
 * @property int $qty
 * @property int $unit_price_rial
 * @property string $reason
 */
class OwnershipTransfer extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'from_owner_id',
        'to_owner_id',
        'from_stock_lot_id',
        'to_stock_lot_id',
        'qty',
        'unit_price_rial',
        'reason',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price_rial' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['*'])->logOnlyDirty();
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
    public function fromOwner(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'from_owner_id');
    }

    /**
     * @return BelongsTo<Owner, $this>
     */
    public function toOwner(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'to_owner_id');
    }
}
