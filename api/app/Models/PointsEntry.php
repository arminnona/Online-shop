<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Loyalty\PointsType;
use App\Exceptions\ApiException;
use App\Support\ErrorCode;
use Carbon\CarbonImmutable;
use Database\Factories\PointsEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک ردیف دفتر امتیاز مشتری — تغییرناپذیر.
 *
 * مانده ذخیره نمی‌شود و از جمع ردیف‌ها درمی‌آید. اصلاح یعنی ردیف
 * جدید؛ ویرایش و حذف ردیف موجود همین‌جا رد می‌شود (و جدول
 * `updated_at` ندارد). ساخت ردیف از `RecordPoints` می‌گذرد تا قفل مشتری
 * و محاسبه‌ی سطح فراموش نشود.
 *
 * @see docs/LOYALTY_PLAN.md
 *
 * @property int $id
 * @property int $customer_id
 * @property int $points
 * @property PointsType $type
 * @property int|null $order_id
 * @property int|null $payment_id
 * @property string|null $reason
 * @property int|null $user_id
 * @property string|null $idempotency_key
 * @property CarbonImmutable $created_at
 */
class PointsEntry extends Model
{
    /** @use HasFactory<PointsEntryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'customer_id',
        'points',
        'type',
        'order_id',
        'payment_id',
        'reason',
        'user_id',
        'idempotency_key',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw ApiException::conflict(
                'ردیف دفتر امتیاز تغییر نمی‌کند؛ ردیف اصلاحی ثبت کنید.',
                ErrorCode::LEDGER_IMMUTABLE,
            );
        });

        static::deleting(function (): never {
            throw ApiException::conflict(
                'ردیف دفتر امتیاز حذف نمی‌شود؛ ردیف اصلاحی ثبت کنید.',
                ErrorCode::LEDGER_IMMUTABLE,
            );
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'type' => PointsType::class,
            'created_at' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
