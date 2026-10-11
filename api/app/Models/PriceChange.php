<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pricing\PaymentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * یک ردیف تاریخچه قیمت. ساخته می‌شود و هیچ‌وقت عوض نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۶
 *
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property int|null $group_id
 * @property PaymentType $payment_type
 * @property int|null $min_qty
 * @property int|null $old_price_rial
 * @property int|null $new_price_rial
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 * @property-read CustomerGroup|null $group
 * @property-read User|null $user
 */
class PriceChange extends Model
{
    /*
     | جدول `updated_at` ندارد. بدون این، هر ذخیره تلاش می‌کرد ستون
     | ناموجود را پر کند.
     */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'group_id',
        'payment_type',
        'min_qty',
        'old_price_rial',
        'new_price_rial',
        'user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_type' => PaymentType::class,
            'min_qty' => 'integer',
            'old_price_rial' => 'integer',
            'new_price_rial' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function priceable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
