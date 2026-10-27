<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\ReviewStatus;
use App\Domain\Inventory\AllocationStrategyType;
use App\Models\Concerns\HasPricing;
use App\Models\Concerns\VisibleToGroups;
use App\Support\Like;
use App\Support\SearchText;
use App\Support\Slug;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * محصول.
 *
 * @see docs/SPEC.md بخش ۴
 *
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $price_list_note
 * @property int|null $category_id
 * @property ProductStatus $status
 * @property OutOfStockBehavior $out_of_stock_behavior
 * @property bool $is_tax_exempt
 * @property int|null $unit_id
 * @property int $base_price_rial
 * @property int|null $credit_cap_per_unit_rial
 * @property int|null $base_cheque_price_rial
 * @property int|null $base_cheque_max_days
 * @property string|null $cheque_mode
 * @property list<array{day: int, percent: float}>|null $cheque_points
 * @property int|null $cheque_step گام انتخاب مدت؛ خالی یعنی گام تنظیمات
 * @property AllocationStrategyType $allocation_strategy
 * @property int $allocation_cursor
 * @property int $reserved_for_packages
 * @property int $low_stock_threshold
 * @property array<string, mixed> $attributes_data
 * @property list<array{title: string, body: string}> $notes
 * @property string|null $irc_code
 * @property int|null $brand_id
 * @property-read Brand|null $brand
 * @property string|null $origin_country
 * @property-read Category|null $category
 * @property-read Unit|null $unit
 * @property-read Collection<int, Media> $media
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasPricing, LogsActivity, VisibleToGroups;

    /*
     | مقدار پیش‌فرض ستون‌ها اینجا هم تکرار می‌شود، نه فقط در migration.
     | مدلی که همین حالا ساخته شده، مقدار پیش‌فرض دیتابیس را در خود ندارد
     | و پاسخ API برای همان ردیف null می‌داد — بسته به اینکه فرانت آن
     | فیلد را فرستاده باشد یا نه.
     */
    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'out_of_stock_behavior' => 'show_label',
        'is_tax_exempt' => false,
        'base_price_rial' => 0,
        'allocation_strategy' => 'equal_round_robin',
        'allocation_cursor' => 0,
        'reserved_for_packages' => 0,
        'low_stock_threshold' => 0,
        'attributes' => '{}',
        'notes' => '[]',
    ];

    /** @var list<string> */
    protected $fillable = [
        'sku',
        'name',
        'slug',
        'description',
        'price_list_note',
        'category_id',
        'status',
        'out_of_stock_behavior',
        'is_tax_exempt',
        'unit_id',
        'base_price_rial',
        'base_cheque_price_rial',
        'base_cheque_max_days',
        'cheque_mode',
        'cheque_points',
        'cheque_step',
        'credit_cap_per_unit_rial',
        'allocation_strategy',
        'reserved_for_packages',
        'low_stock_threshold',
        'attributes',
        'notes',
        'irc_code',
        'brand_id',
        'origin_country',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'out_of_stock_behavior' => OutOfStockBehavior::class,
            'allocation_strategy' => AllocationStrategyType::class,
            'is_tax_exempt' => 'boolean',
            'base_price_rial' => 'integer',
            'base_cheque_price_rial' => 'integer',
            'base_cheque_max_days' => 'integer',
            'cheque_points' => 'array',
            'cheque_step' => 'integer',
            'credit_cap_per_unit_rial' => 'integer',
            'allocation_cursor' => 'integer',
            'reserved_for_packages' => 'integer',
            'low_stock_threshold' => 'integer',
            'attributes' => 'array',
            'notes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $product): void {
            if (($product->slug ?? '') === '') {
                $product->slug = Slug::unique(
                    $product->name,
                    fn (string $slug): bool => self::query()->where('slug', $slug)->exists(),
                );
            }

            if (($product->sku ?? '') === '') {
                $product->sku = self::nextSku();
            }
        });
    }

    /**
     * کد کالای خودکار، وقتی ادمین خودش وارد نکرده است.
     *
     * از بزرگ‌ترین شناسه فعلی شمارش می‌شود و تا کد آزاد جلو می‌رود. اگر
     * دو درخواست هم‌زمان یک کد بگیرند، محدودیت یکتای دیتابیس جلوی درج
     * دوم را می‌گیرد و درخواست خطا می‌دهد — که بهتر از دو محصول با یک
     * کد کالا است.
     */
    private static function nextSku(): string
    {
        $next = (int) self::query()->max('id') + 1;

        do {
            $candidate = sprintf('P-%06d', $next);
            $next++;
        } while (self::query()->where('sku', $candidate)->exists());

        return $candidate;
    }

    /**
     * مقدار مشخصه‌ها.
     *
     * ستون دیتابیس `attributes` نام دارد، ولی Eloquent خودش صفتی به همین
     * نام دارد (`$model->attributes`). پس برای خواندن و نوشتن از این
     * متد استفاده می‌شود، نه از `$product->attributes`.
     *
     * @return array<string, mixed>
     */
    public function attributeValues(): array
    {
        $value = $this->getAttributeValue('attributes');

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setAttributeValues(array $values): void
    {
        $this->setAttribute('attributes', $values);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * واحدهای فروش اضافی، با ضریب تبدیل به واحد پایه.
     *
     * @return BelongsToMany<Unit, $this>
     */
    public function salesUnits(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'product_units')
            ->withPivot(['factor', 'sort'])
            ->orderBy('product_units.sort');
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort');
    }

    /**
     * @return MorphMany<Media, $this>
     */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable')->orderBy('sort')->orderBy('id');
    }

    /**
     * فقط تصویر اصلی.
     *
     * فهرست‌ها همین یکی را لازم دارند و نه گالری کامل؛ بار کردن `media`
     * برای یک صفحه ۲۴تایی یعنی تا ۲۴۰ ردیف برای ۲۴ بندانگشتی.
     *
     * @return MorphOne<Media, $this>
     */
    public function primaryImage(): MorphOne
    {
        return $this->morphOne(Media::class, 'mediable')->where('is_primary', true);
    }

    /**
     * @return MorphMany<Review, $this>
     */
    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    /**
     * @return MorphMany<Review, $this>
     */
    public function approvedReviews(): MorphMany
    {
        return $this->reviews()->where('status', ReviewStatus::Approved);
    }

    /**
     * مشتری‌هایی که این محصول را به علاقه‌مندی‌ها اضافه کرده‌اند.
     *
     * @return BelongsToMany<Customer, $this>
     */
    public function wishlistedBy(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'wishlist_items');
    }

    /** @param  Builder<Product>  $query */
    public function scopeVisibleInShop(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /** @param  Builder<Product>  $query */
    public function scopeNotArchived(Builder $query): void
    {
        $query->where('status', '!=', ProductStatus::Archived);
    }

    /**
     * جستجو با یکسان‌سازی «ی/ي» و «ک/ك» و اعداد فارسی و انگلیسی.
     *
     * @param  Builder<Product>  $query
     *
     * @see docs/SPEC.md بخش ۱۸
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = SearchText::normalize($term);

        if ($term === '') {
            return;
        }

        $like = Like::contains($term);
        $map = SearchText::translateBindings();

        $query->where(function (Builder $query) use ($like, $map): void {
            $query
                /*
                 | ستون‌ها هم با همان قاعده یکسان می‌شوند تا «كيف» نوشته‌شده
                 | در دیتابیس با «کیف» جستجو پیدا شود.
                 |
                 | پارامترها `?` هستند و نه نام‌دار: سازنده پرسش لاراول
                 | پارامتر ترتیبی می‌سازد و قاطی شدن این دو، پرسش را
                 | با خطای «mixed named and positional parameters»
                 | می‌شکند.
                 */
                ->whereRaw(
                    'translate(lower(name), ?, ?) LIKE ?',
                    [$map['from'], $map['to'], $like],
                )
                // نام فارسی یا انگلیسیِ برند
                ->orWhereIn('brand_id', function ($brands) use ($like, $map): void {
                    $brands->select('id')->from('brands')
                        ->whereRaw('translate(lower(name), ?, ?) LIKE ?', [$map['from'], $map['to'], $like])
                        ->orWhere('name_en', 'ILIKE', $like);
                })
                ->orWhere('sku', 'ILIKE', $like)
                ->orWhere('irc_code', 'ILIKE', $like);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'sku', 'name', 'category_id', 'status', 'is_tax_exempt',
                'base_price_rial', 'base_cheque_price_rial', 'base_cheque_max_days', 'cheque_mode', 'cheque_points', 'cheque_step', 'credit_cap_per_unit_rial',
                'allocation_strategy', 'reserved_for_packages',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('product');
    }
}
