<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Slug;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * یک دسته در درخت دسته‌بندی.
 *
 * @see docs/SPEC.md بخش ۳
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $sort
 * @property bool $is_active
 * @property-read Category|null $parent
 * @property-read Collection<int, Category> $children
 * @property-read Collection<int, AttributeDefinition> $attributeDefinitions
 * @property-read Collection<int, Media> $media
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, LogsActivity;

    /*
     | مقدار پیش‌فرض ستون‌ها اینجا هم تکرار می‌شود، نه فقط در migration.
     | مدلی که همین حالا ساخته شده، مقدار پیش‌فرض دیتابیس را در خود ندارد
     | و پاسخ API برای همان ردیف null می‌داد — بسته به اینکه فرانت آن
     | فیلد را فرستاده باشد یا نه.
     */
    /** @var array<string, mixed> */
    protected $attributes = [
        'sort' => 0,
        'is_active' => true,
    ];

    /** @var list<string> */
    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'description',
        'sort',
        'is_active',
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
        static::creating(function (self $category): void {
            if (($category->slug ?? '') === '') {
                $category->slug = Slug::unique(
                    $category->name,
                    fn (string $slug): bool => self::query()->where('slug', $slug)->exists(),
                );
            }
        });
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<AttributeDefinition, $this>
     */
    public function attributeDefinitions(): HasMany
    {
        return $this->hasMany(AttributeDefinition::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * تصویرهای دسته — همان جدول `media` که محصول و پکیج از آن استفاده
     * می‌کنند. دسته معمولاً یک تصویر دارد (بنر فهرست)، ولی ساختار
     * محدودش نمی‌کند.
     *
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

    /** @param  Builder<Category>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<Category>  $query */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * شناسه این دسته و همه اجدادش، از خودش تا ریشه.
     *
     * با یک پرسش بازگشتی انجام می‌شود، نه با پیمایش رابطه در حلقه — که
     * برای درخت ۵ سطحی ۵ پرسش می‌برد.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        $rows = DB::select(<<<'SQL'
            WITH RECURSIVE chain AS (
                SELECT id, parent_id, 0 AS depth
                FROM categories
                WHERE id = ?

                UNION ALL

                SELECT c.id, c.parent_id, chain.depth + 1
                FROM categories c
                JOIN chain ON c.id = chain.parent_id
            )
            SELECT id FROM chain ORDER BY depth DESC
        SQL, [$this->id]);

        return array_map(static fn (object $row): int => (int) $row->id, $rows);
    }

    /**
     * شناسه این دسته و همه زیرمجموعه‌هایش.
     *
     * فهرست محصولات یک دسته باید محصولات زیرمجموعه‌ها را هم نشان بدهد.
     *
     * @return list<int>
     */
    public function descendantIds(): array
    {
        $rows = DB::select(<<<'SQL'
            WITH RECURSIVE subtree AS (
                SELECT id
                FROM categories
                WHERE id = ?

                UNION ALL

                SELECT c.id
                FROM categories c
                JOIN subtree ON c.parent_id = subtree.id
            )
            SELECT id FROM subtree
        SQL, [$this->id]);

        return array_map(static fn (object $row): int => (int) $row->id, $rows);
    }

    /**
     * مشخصه‌های این دسته به‌همراه مشخصه‌های به‌ارث‌رسیده از اجداد.
     *
     * ترتیب از ریشه به پایین است تا در فرم، مشخصه‌های عمومی‌تر بالاتر
     * بیایند. اگر دسته فرزند مشخصه‌ای با همان کلید تعریف کند، تعریف
     * نزدیک‌تر برنده است.
     *
     * @return Collection<int, AttributeDefinition>
     */
    public function inheritedAttributeDefinitions(): Collection
    {
        $ancestorIds = $this->ancestorIds();

        if ($ancestorIds === []) {
            return new Collection;
        }

        $order = array_flip($ancestorIds);

        /** @var Collection<int, AttributeDefinition> $definitions */
        $definitions = AttributeDefinition::query()
            ->whereIn('category_id', $ancestorIds)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (AttributeDefinition $definition): array => [
                $order[$definition->category_id] ?? 0,
                $definition->sort,
                $definition->id,
            ])
            ->values();

        // تعریف نزدیک‌تر به این دسته برنده است، پس از انتها نگه می‌داریم.
        return $definitions
            ->reverse()
            ->unique('key')
            ->reverse()
            ->values();
    }

    /**
     * جابجایی دسته زیر پدر تازه. دسته نمی‌تواند زیر خودش یا زیر یکی از
     * زیرمجموعه‌هایش برود، وگرنه آن شاخه از درخت جدا می‌شود و در هیچ
     * پرسشی دیده نمی‌شود.
     */
    public function canMoveUnder(?int $parentId): bool
    {
        if ($parentId === null) {
            return true;
        }

        if ($parentId === $this->id) {
            return false;
        }

        return ! in_array($parentId, $this->descendantIds(), true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['parent_id', 'name', 'slug', 'sort', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('category');
    }
}
