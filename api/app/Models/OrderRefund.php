<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\ReturnRefund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * پولی که بابت کالای مرجوعی به مشتری برگردانده شد — فقط-درج.
 *
 * @see ReturnRefund
 *
 * @property int $id
 * @property int $order_id
 * @property int $amount_rial
 * @property string $method
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
class OrderRefund extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    /** روش‌ها و برچسبشان. */
    public const METHODS = [
        'bank' => 'واریز بانکی',
        'card' => 'کارت‌به‌کارت',
        'cash' => 'نقدی',
    ];

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'amount_rial',
        'method',
        'reference',
        'note',
        'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_rial' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['order_id', 'amount_rial', 'method', 'reference'])
            ->useLogName('order_refund');
    }
}
