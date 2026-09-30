<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * یک واحد فروش: عدد، جعبه، کارتن و…
 *
 * ضریب تبدیل اینجا نیست، چون «جعبه» برای هر محصول تعداد متفاوتی است.
 *
 * @see docs/SPEC.md بخش ۴
 *
 * @property int $id
 * @property string $name
 * @property string|null $symbol
 * @property int $sort
 */
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'symbol', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /**
     * محصولاتی که واحد پایه‌شان این است.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * ردیف‌های ضریب تبدیل که به این واحد ارجاع دارند.
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }
}
