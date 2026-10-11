<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * پروفایل خرید یک کاربر: گروه، درصد اعتبار و اطلاعات فاکتور.
 *
 * @see docs/SPEC.md بخش ۲
 *
 * @property int $id
 * @property int $user_id
 * @property int $group_id
 * @property int $credit_rate_bp
 * @property string|null $invoice_name
 * @property string|null $national_id
 * @property string|null $economic_code
 * @property string|null $note
 * @property int|null $level_id
 * @property bool $level_locked
 * @property int|null $cheque_limit_override_rial
 * @property-read User $user
 * @property-read CustomerGroup $group
 * @property-read LoyaltyLevel|null $level
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'group_id',
        'credit_rate_bp',
        'invoice_name',
        'national_id',
        'economic_code',
        'note',
        'level_id',
        'level_locked',
        'cheque_limit_override_rial',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_rate_bp' => 'integer',
            'level_id' => 'integer',
            'level_locked' => 'boolean',
            'cheque_limit_override_rial' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<LoyaltyLevel, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(LoyaltyLevel::class, 'level_id');
    }

    /**
     * @return HasMany<PointsEntry, $this>
     */
    public function pointsEntries(): HasMany
    {
        return $this->hasMany(PointsEntry::class)->orderByDesc('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('placed_at');
    }

    /**
     * @return HasMany<CreditEntry, $this>
     */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CreditEntry::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function defaultAddress(): HasMany
    {
        return $this->addresses()->where('is_default', true);
    }

    /**
     * محصول‌های علاقه‌مندی (لایک‌شده).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function wishlistProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'wishlist_items')->withPivot('created_at');
    }

    /**
     * درصد اعتبار برای نمایش. ذخیره به واحد صدم درصد است.
     */
    public function creditRatePercent(): float
    {
        return $this->credit_rate_bp / config('shop.basis_points_per_percent');
    }

    /**
     * گروه و درصد اعتبار روی قیمت و پول اثر دارند، و سطح و سقف چک روی
     * اعتماد مالی؛ پس تغییرشان ثبت می‌شود.
     *
     * @see docs/SPEC.md بخش ۱۷
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // کد ملی و موبایل در لاگ ذخیره نمی‌شوند.
            ->logOnly([
                'group_id', 'credit_rate_bp', 'invoice_name',
                'level_id', 'level_locked', 'cheque_limit_override_rial',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('customer');
    }
}
