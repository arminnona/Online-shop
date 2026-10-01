<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Inventory\OwnerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * جمع‌بندی سهم یک مالک از یک ردیف سفارش.
 *
 * `qty` می‌تواند صفر باشد: شریک اصلی سهمش از کارمزد را می‌گیرد حتی اگر
 * در این ردیف موجودی نداشته باشد. دلیلش در migration.
 *
 * @see docs/ACCOUNTING.md بخش ۵ و ۶
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $owner_id
 * @property OwnerType $owner_type
 * @property int $qty
 * @property int $net_rial
 * @property int $cost_rial
 * @property int $profit_rial
 * @property int $commission_paid_rial
 * @property int $commission_share_rial
 * @property int $pool_share_rial
 * @property int $credit_cost_rial
 * @property int $final_profit_rial
 */
class OrderLineOwnerShare extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_line_id',
        'owner_id',
        'owner_type',
        'qty',
        'net_rial',
        'cost_rial',
        'profit_rial',
        'commission_paid_rial',
        'commission_share_rial',
        'pool_share_rial',
        'credit_cost_rial',
        'final_profit_rial',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'owner_type' => OwnerType::class,
            'qty' => 'integer',
            'net_rial' => 'integer',
            'cost_rial' => 'integer',
            'profit_rial' => 'integer',
            'commission_paid_rial' => 'integer',
            'commission_share_rial' => 'integer',
            'pool_share_rial' => 'integer',
            'credit_cost_rial' => 'integer',
            'final_profit_rial' => 'integer',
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
}
