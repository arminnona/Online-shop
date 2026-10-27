<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * مرجوعی کامل یا جزئی یک ردیف سفارش — فقط-درج.
 *
 * @see docs/SPEC.md بخش ۱۳
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $qty
 * @property string $reason
 * @property int $net_rial
 * @property int $vat_rial
 * @property int $credit_reversed_rial
 * @property int $credit_refunded_rial
 * @property int $credit_deducted_rial
 */
class OrderLineReturn extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'order_line_id',
        'qty',
        'reason',
        'net_rial',
        'vat_rial',
        'credit_reversed_rial',
        'credit_refunded_rial',
        'credit_deducted_rial',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'net_rial' => 'integer',
            'vat_rial' => 'integer',
            'credit_reversed_rial' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['*'])->logOnlyDirty();
    }

    /**
     * @return BelongsTo<OrderLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }
}
