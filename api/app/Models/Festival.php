<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pricing\DiscountType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * تخفیف جشنواره یک کالا.
 *
 * @see docs/SPEC.md بخش ۷
 *
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property DiscountType $discount_type
 * @property int|null $percent_bp
 * @property int|null $amount_rial
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 */
class Festival extends Model
{
    use LogsActivity;

    /*
     | مثل بقیه مدل‌ها: پیش‌فرض دیتابیس اینجا هم تکرار می‌شود، وگرنه
     | مدلِ تازه‌ساخته `is_active` را null می‌داد.
     */
    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    /** @var list<string> */
    protected $fillable = [
        'discount_type',
        'percent_bp',
        'amount_rial',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'percent_bp' => 'integer',
            'amount_rial' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function priceable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * جشنواره همین حالا در جریان است.
     *
     * بازه نیم‌باز است: لحظه شروع داخل بازه است و لحظه پایان بیرون آن.
     * با بازه بسته، جشنواره‌ای که از ساعت ۱۲ تمام می‌شود و بعدی از ساعت
     * ۱۲ شروع می‌شود، یک لحظه هر دو فعال بودند.
     */
    public function isRunningAt(?CarbonImmutable $now = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now ??= CarbonImmutable::now();

        if ($this->starts_at !== null && $now->lessThan($this->starts_at)) {
            return false;
        }

        return $this->ends_at === null || $now->lessThan($this->ends_at);
    }

    /**
     * قیمت جشنواره، از **قیمت پایه**.
     *
     * نتیجه هیچ‌وقت منفی نیست: تخفیف ثابتِ بیشتر از قیمت، قیمت را صفر
     * می‌کند نه منفی. قاعده CHECK دیتابیس جلوی درصد بیش از ۱۰۰ را
     * می‌گیرد، ولی مبلغ ثابت چنین سقفی ندارد و نمی‌تواند داشته باشد —
     * قیمت پایه بعد از ثبت جشنواره هم عوض می‌شود.
     */
    public function priceFrom(int $basePriceRial): int
    {
        $discount = match ($this->discount_type) {
            DiscountType::Percent => Money::percent($basePriceRial, (int) $this->percent_bp),
            DiscountType::Fixed => (int) $this->amount_rial,
        };

        return max(0, $basePriceRial - $discount);
    }

    /**
     * جشنواره‌هایی که در این لحظه در جریان‌اند.
     *
     * @param  Builder<Festival>  $query
     */
    public function scopeRunning(Builder $query, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['discount_type', 'percent_bp', 'amount_rial', 'starts_at', 'ends_at', 'is_active'])
            ->logOnlyDirty();
    }
}
