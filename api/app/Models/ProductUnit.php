<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * ضریب تبدیل یک واحد فروش به واحد پایه یک محصول.
 *
 * @see docs/SPEC.md بخش ۴
 *
 * @property int $id
 * @property int $product_id
 * @property int $unit_id
 * @property int $factor
 * @property int $sort
 */
class ProductUnit extends Model
{
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['product_id', 'unit_id', 'factor', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['factor' => 'integer', 'sort' => 'integer'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['unit_id', 'factor', 'sort'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('product_unit');
    }
}
