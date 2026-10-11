<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pricing\PaymentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * یک پله قیمتی: این کالا، برای این گروه، از این تعداد به بالا.
 *
 * @see docs/SPEC.md بخش ۶
 *
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property int $group_id
 * @property PaymentType $payment_type
 * @property int $min_qty
 * @property int $price_rial
 * @property int|null $max_cheque_days
 * @property-read CustomerGroup $group
 */
class PriceRow extends Model
{
    use LogsActivity;

    /*
     | پیش‌فرض نقدی اینجا هم تکرار می‌شود، نه فقط در migration: ردیفی که
     | همین حالا ساخته شده مقدار پیش‌فرض دیتابیس را در خود ندارد.
     */
    /** @var array<string, mixed> */
    protected $attributes = [
        'payment_type' => 'cash',
    ];

    /** @var list<string> */
    protected $fillable = ['group_id', 'payment_type', 'min_qty', 'price_rial', 'max_cheque_days'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_type' => PaymentType::class,
            'min_qty' => 'integer',
            'price_rial' => 'integer',
            'max_cheque_days' => 'integer',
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['group_id', 'payment_type', 'min_qty', 'price_rial', 'max_cheque_days'])
            ->logOnlyDirty();
    }
}
