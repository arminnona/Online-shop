<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * یک گروه مشتری که مجاز است کالایی را ببیند.
 *
 * نبودن هیچ ردیفی برای یک کالا یعنی «همه گروه‌ها»، نه «هیچ گروه».
 *
 * @see docs/SPEC.md بخش ۴ و ۶
 *
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property int $group_id
 */
class VisibilityRule extends Model
{
    /** @var list<string> */
    protected $fillable = ['group_id'];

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
}
