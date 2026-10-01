<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\OrderStage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک گذار در خط زمانی سفارش — ردیف تغییرناپذیر.
 *
 * @see docs/SPEC.md بخش ۱۳
 *
 * @property int $id
 * @property int $order_id
 * @property OrderStage|null $from_stage
 * @property OrderStage $to_stage
 * @property string|null $note
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
class OrderStageChange extends Model
{
    /** جدول `updated_at` ندارد: رویداد گذشته ویرایش نمی‌شود. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'from_stage',
        'to_stage',
        'note',
        'user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_stage' => OrderStage::class,
            'to_stage' => OrderStage::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
