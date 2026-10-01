<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * سهم یک جزء از یک ردیف سفارش — ACCOUNTING §۳.
 *
 * محصول تکی هم یک ردیف دارد، نه صفر؛ دلیلش در migration.
 *
 * @see docs/ACCOUNTING.md بخش ۳ و ۴
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $product_id
 * @property string $product_name
 * @property int $qty
 * @property int $gross_rial
 * @property int $net_rial
 * @property int $vat_rial
 * @property bool $is_tax_exempt
 * @property list<int> $per_unit_net
 */
class OrderLineShare extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_line_id',
        'product_id',
        'product_name',
        'qty',
        'gross_rial',
        'net_rial',
        'vat_rial',
        'is_tax_exempt',
        'per_unit_net',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'gross_rial' => 'integer',
            'net_rial' => 'integer',
            'vat_rial' => 'integer',
            'is_tax_exempt' => 'boolean',
            'per_unit_net' => 'array',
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<OrderAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderAllocation::class, 'order_line_share_id');
    }
}
