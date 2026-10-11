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
 * @property-read User $user
 * @property-read CustomerGroup $group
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
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_rate_bp' => 'integer',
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
     * گروه و درصد اعتبار روی قیمت و پول اثر دارند، پس تغییرشان ثبت می‌شود.
     *
     * @see docs/SPEC.md بخش ۱۷
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // کد ملی و موبایل در لاگ ذخیره نمی‌شوند.
            ->logOnly(['group_id', 'credit_rate_bp', 'invoice_name'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('customer');
    }
}
