<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LoyaltyLevelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * سطح مشتری: پله‌ای که از مانده امتیاز درمی‌آید و سقف چک را می‌دهد.
 *
 * @see docs/LOYALTY_PLAN.md
 *
 * @property int $id
 * @property string $name
 * @property int $min_points
 * @property int $cheque_limit_rial
 * @property bool $ship_before_cheque_clears
 * @property int $sort
 */
class LoyaltyLevel extends Model
{
    /** @use HasFactory<LoyaltyLevelFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'min_points',
        'cheque_limit_rial',
        'ship_before_cheque_clears',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_points' => 'integer',
            'cheque_limit_rial' => 'integer',
            'ship_before_cheque_clears' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'level_id');
    }

    /**
     * سطح پایه: سطحی که `min_points = 0` دارد و مشتری تازه در آن است.
     *
     * نبودنش خطای پیکربندی است، نه حالت عادی؛ پس بی‌صدا رد نمی‌شود.
     * (همان رفتار `CustomerGroup::default()`.)
     */
    public static function base(): self
    {
        $level = self::query()->where('min_points', 0)->first();

        if ($level === null) {
            throw new RuntimeException(
                'سطح پایه مشتری وجود ندارد. داده اولیه را اجرا کنید: php artisan db:seed'
            );
        }

        return $level;
    }

    public function isBase(): bool
    {
        return $this->min_points === 0;
    }

    /**
     * تغییر سقف چک روی خرید چکی بعدی اثر دارد، پس ردپا می‌خواهد.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'min_points', 'cheque_limit_rial', 'ship_before_cheque_clears'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('loyalty_level');
    }
}
