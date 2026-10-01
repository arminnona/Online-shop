<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * سقف خرید یک کالا برای یک گروه. هر ستون خالی یعنی بدون محدودیت.
 *
 * @see docs/SPEC.md بخش ۸
 *
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property int $group_id
 * @property int|null $min_qty
 * @property int|null $max_per_order
 * @property int|null $max_per_month
 * @property int|null $step
 * @property-read CustomerGroup $group
 */
class PurchaseLimit extends Model
{
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['group_id', 'min_qty', 'max_per_order', 'max_per_month', 'step'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_qty' => 'integer',
            'max_per_order' => 'integer',
            'max_per_month' => 'integer',
            'step' => 'integer',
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

    /** ردیفی که هیچ ستونش پر نیست، با نبودن ردیف یکی است. */
    public function isEmpty(): bool
    {
        return $this->min_qty === null
            && $this->max_per_order === null
            && $this->max_per_month === null
            && $this->step === null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['group_id', 'min_qty', 'max_per_order', 'max_per_month', 'step'])
            ->logOnlyDirty();
    }
}
