<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Domain\Inventory\OwnerType;
use Database\Factories\OwnerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * شریک (مالک کالا).
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property string $name
 * @property OwnerType $type
 * @property int $commission_rate_bp
 * @property int $core_share_bp
 * @property int|null $user_id
 * @property bool $is_active
 */
class Owner extends Model
{
    use LogsActivity;

    /** @use HasFactory<OwnerFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'commission_rate_bp' => 0,
        'core_share_bp' => 0,
        'is_active' => true,
        'sort' => 0,
    ];

    /** @var list<string> */
    protected $fillable = [
        'name',
        'type',
        'commission_rate_bp',
        'core_share_bp',
        'user_id',
        'is_active',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OwnerType::class,
            'commission_rate_bp' => 'integer',
            'core_share_bp' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StockLot, $this>
     */
    public function stockLots(): HasMany
    {
        return $this->hasMany(StockLot::class);
    }

    /**
     * @return HasMany<Settlement, $this>
     */
    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'type', 'commission_rate_bp', 'core_share_bp', 'is_active', 'sort'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('owner');
    }
}
