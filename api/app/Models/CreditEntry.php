<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک ردیف دفتر اعتبار مشتری.
 *
 * مانده ذخیره نمی‌شود و از جمع ردیف‌ها درمی‌آید؛ دلیلش در migration.
 *
 * @see docs/SPEC.md بخش ۱۵ — docs/ACCOUNTING.md بخش ۶
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $order_id
 * @property int|null $order_line_id
 * @property CreditSource $source
 * @property CreditStatus $status
 * @property int $amount_rial
 * @property string|null $reason
 * @property CarbonImmutable|null $expires_at
 * @property int|null $created_by
 */
class CreditEntry extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'customer_id',
        'order_id',
        'order_line_id',
        'source',
        'status',
        'amount_rial',
        'reason',
        'expires_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CreditSource::class,
            'status' => CreditStatus::class,
            'amount_rial' => 'integer',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<OrderLine, $this>
     */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }
}
