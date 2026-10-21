<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\PackageShareMode;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\ReviewStatus;
use App\Models\Concerns\HasPricing;
use App\Models\Concerns\VisibleToGroups;
use App\Support\Like;
use App\Support\SearchText;
use App\Support\Slug;
use Database\Factories\PackageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * پکیج: مجموعه‌ای از محصولات با یک قیمت.
 *
 * ظرفیت صفتی روی این مدل نیست، چون ذخیره نمی‌شود:
 * `App\Domain\Catalog\PackageCapacity` هر بار حسابش می‌کند.
 *
 * @see docs/SPEC.md بخش ۵
 *
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property ProductStatus $status
 * @property OutOfStockBehavior $out_of_stock_behavior
 * @property int $base_price_rial
 * @property int|null $credit_cap_per_unit_rial
 * @property int|null $base_cheque_price_rial
 * @property int|null $base_cheque_max_days
 * @property string|null $cheque_mode
 * @property list<array{day: int, percent: float}>|null $cheque_points
 * @property int|null $cheque_step گام انتخاب مدت؛ خالی یعنی گام تنظیمات
 * @property PackageShareMode $share_mode
 * @property list<array{title: string, body: string}> $notes
 * @property-read Collection<int, PackageItem> $items
 */
class Package extends Model
{
    /** @use HasFactory<PackageFactory> */
    use HasFactory, HasPricing, LogsActivity, VisibleToGroups;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'out_of_stock_behavior' => 'show_label',
        'base_price_rial' => 0,
        'share_mode' => 'auto',
        'notes' => '[]',
    ];

    /** @var list<string> */
    protected $fillable = [
        'sku',
        'name',
        'slug',
        'description',
        'status',
        'out_of_stock_behavior',
        'base_price_rial',
        'base_cheque_price_rial',
        'base_cheque_max_days',
        'cheque_mode',
        'cheque_points',
        'cheque_step',
        'credit_cap_per_unit_rial',
        'share_mode',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'out_of_stock_behavior' => OutOfStockBehavior::class,
            'share_mode' => PackageShareMode::class,
            'base_price_rial' => 'integer',
            'base_cheque_price_rial' => 'integer',
            'base_cheque_max_days' => 'integer',
            'cheque_points' => 'array',
            'cheque_step' => 'integer',
            'credit_cap_per_unit_rial' => 'integer',
            'notes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $package): void {
            if (($package->slug ?? '') === '') {
                $package->slug = Slug::unique(
                    $package->name,
                    fn (string $slug): bool => self::query()->where('slug', $slug)->exists(),
                );
            }

            if (($package->sku ?? '') === '') {
                $package->sku = self::nextSku();
            }
        });
    }

    /**
     * کد پکیج خودکار. پیشوند «PK-» تا در فاکتور و اکسل از محصول («P-»)
     * قابل تشخیص باشد.
     */
    private static function nextSku(): string
    {
        $next = (int) self::query()->max('id') + 1;

        do {
            $candidate = sprintf('PK-%06d', $next);
            $next++;
        } while (self::query()->where('sku', $candidate)->exists());

        return $candidate;
    }

    /**
     * @return HasMany<PackageItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PackageItem::class)->orderBy('sort')->orderBy('id');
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

    /** @param  Builder<Package>  $query */
    public function scopeVisibleInShop(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /** @param  Builder<Package>  $query */
    public function scopeNotArchived(Builder $query): void
    {
        $query->where('status', '!=', ProductStatus::Archived);
    }

    /**
     * جستجو با همان یکسان‌سازی «ی/ي» و «ک/ك» و ارقام که محصول دارد.
     *
     * پکیج برند و کد IRC ندارد، پس فقط نام و کد پکیج جستجو می‌شوند.
     *
     * @param  Builder<Package>  $query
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
                ->whereRaw(
                    'translate(lower(name), ?, ?) LIKE ?',
                    [$map['from'], $map['to'], $like],
                )
                ->orWhere('sku', 'ILIKE', $like);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['sku', 'name', 'status', 'base_price_rial', 'base_cheque_price_rial', 'base_cheque_max_days', 'cheque_mode', 'cheque_points', 'cheque_step', 'share_mode', 'credit_cap_per_unit_rial'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('package');
    }
}
