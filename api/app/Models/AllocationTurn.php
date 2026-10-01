<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نوبت چرخش کسر موجودی یک محصول.
 *
 * کلید اصلی `product_id` است، نه `id`؛ برای همین `incrementing` خاموش
 * و نوع کلید عدد است.
 *
 * @see docs/SPEC.md بخش ۱۰
 *
 * @property int $product_id
 * @property int|null $last_owner_id
 */
class AllocationTurn extends Model
{
    protected $primaryKey = 'product_id';

    public $incrementing = false;

    protected $keyType = 'int';

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'last_owner_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'last_owner_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Owner, $this>
     */
    public function lastOwner(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'last_owner_id');
    }
}
