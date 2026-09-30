<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Catalog\AttributeType;
use App\Support\Slug;
use Database\Factories\AttributeDefinitionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * تعریف یک مشخصه برای یک دسته.
 *
 * @see docs/SPEC.md بخش ۳
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string $key
 * @property AttributeType $type
 * @property list<string>|null $options
 * @property string|null $unit_label
 * @property bool $is_required
 * @property bool $is_filterable
 * @property int $sort
 * @property-read Category $category
 */
class AttributeDefinition extends Model
{
    /** @use HasFactory<AttributeDefinitionFactory> */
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
        'is_required' => false,
        'is_filterable' => false,
    ];

    /** @var list<string> */
    protected $fillable = [
        'category_id',
        'name',
        'key',
        'type',
        'options',
        'unit_label',
        'is_required',
        'is_filterable',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $definition): void {
            if (($definition->key ?? '') === '') {
                $definition->key = Slug::unique(
                    $definition->name,
                    fn (string $key): bool => self::query()
                        ->where('category_id', $definition->category_id)
                        ->where('key', $key)
                        ->exists(),
                );
            }
        });
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * قاعده اعتبارسنجی مقدار این مشخصه روی یک محصول.
     *
     * @return list<mixed>
     */
    public function validationRules(): array
    {
        $rules = $this->is_required ? ['required'] : ['nullable'];

        return array_merge($rules, $this->type->validationRules($this->options ?? []));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'key', 'type', 'options', 'is_required', 'is_filterable'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('attribute_definition');
    }
}
