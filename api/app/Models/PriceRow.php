<?php

declare(strict_types=1);

namespace App\Models;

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
 * @property int $min_qty
 * @property int $price_rial
 * @property-read CustomerGroup $group
 */
class PriceRow extends Model
{
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['group_id', 'min_qty', 'price_rial'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_qty' => 'integer',
            'price_rial' => 'integer',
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
            ->logOnly(['group_id', 'min_qty', 'price_rial'])
            ->logOnlyDirty();
    }
}
