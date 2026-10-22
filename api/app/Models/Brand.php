<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Slug;
use Database\Factories\BrandFactory;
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
 * برند کالا: نام فارسی یکتا، نام انگلیسی برای جستجو، کشور و لوگو.
 *
 * لوگو تصویر اصلیِ همین برند در جدول چندریختی `media` است، مثل تصویر دسته.
 *
 * @property int $id
 * @property string $name
 * @property string|null $name_en
 * @property string $slug
 * @property string|null $country
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort
 * @property-read Collection<int, Media> $media
 * @property-read Media|null $primaryImage
 * @property-read int|null $products_count
 */
class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory, LogsActivity;

    /** @var array<string, mixed> */
    protected $attributes = [
        'sort' => 0,
        'is_active' => true,
    ];

    /** @var list<string> */
    protected $fillable = [
        'name',
        'name_en',
        'slug',
        'country',
        'description',
        'is_active',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $brand): void {
            if (($brand->slug ?? '') === '') {
                $brand->slug = Slug::unique(
                    $brand->name_en !== null && trim($brand->name_en) !== '' ? $brand->name_en : $brand->name,
                    fn (string $slug): bool => self::query()->where('slug', $slug)->exists(),
                );
            }
        });
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return MorphMany<Media, $this>
     */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable')->orderBy('sort')->orderBy('id');
    }

    /**
     * لوگو: تصویر اصلی.
     *
     * @return MorphOne<Media, $this>
     */
    public function primaryImage(): MorphOne
    {
        return $this->morphOne(Media::class, 'mediable')->where('is_primary', true);
    }

    /** @param  Builder<Brand>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * لوگو برای پاسخ API؛ null اگر لوگویی نیست یا رابطه بار نشده.
     *
     * @return array{url: string, thumb_url: string}|null
     */
    public function logoPayload(): ?array
    {
        $image = $this->relationLoaded('primaryImage') ? $this->primaryImage : null;

        return $image === null ? null : [
            'url' => $image->url(),
            'thumb_url' => $image->thumbUrl(),
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'name_en', 'slug', 'country', 'is_active', 'sort'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('brand');
    }
}
