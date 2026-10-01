<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Inventory\OwnerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * دفتر مالکیت: یک تخصیص از یک دسته به یک ردیف سفارش.
 *
 * @see docs/SPEC.md بخش ۱۱ — docs/ACCOUNTING.md بخش ۵
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $order_line_share_id
 * @property int $stock_lot_id
 * @property int $owner_id
 * @property int $qty
 * @property OwnerType $owner_type
 * @property int $commission_rate_bp
 * @property int $unit_cost_rial
 * @property int $net_share_rial
 * @property int $cost_rial
 * @property int $profit_rial
 * @property int $commission_rial
 * @property int $owner_profit_rial
 */
class OrderAllocation extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_line_id',
        'order_line_share_id',
        'stock_lot_id',
        'owner_id',
        'qty',
        'owner_type',
        'commission_rate_bp',
        'unit_cost_rial',
        'net_share_rial',
        'cost_rial',
        'profit_rial',
        'commission_rial',
        'owner_profit_rial',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_type' => OwnerType::class,
            'qty' => 'integer',
            'commission_rate_bp' => 'integer',
            'unit_cost_rial' => 'integer',
            'net_share_rial' => 'integer',
            'cost_rial' => 'integer',
            'profit_rial' => 'integer',
            'commission_rial' => 'integer',
            'owner_profit_rial' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<OrderLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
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
