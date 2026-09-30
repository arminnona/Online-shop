<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک جزء پکیج: یک محصول و تعداد آن در هر پکیج.
 *
 * @see docs/SPEC.md بخش ۵
 *
 * @property int $id
 * @property int $package_id
 * @property int $product_id
 * @property int $qty
 * @property int|null $manual_share_bp
 * @property int $sort
 * @property-read Product $product
 * @property-read Package $package
 */
class PackageItem extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'sort' => 0,
    ];

    /** @var list<string> */
    protected $fillable = ['product_id', 'qty', 'manual_share_bp', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'manual_share_bp' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
