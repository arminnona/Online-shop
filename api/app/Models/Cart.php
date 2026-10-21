<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * سبد خرید یک مشتری یا یک مهمان.
 *
 * @see docs/SPEC.md بخش ۱۲
 *
 * @property int $id
 * @property int|null $customer_id
 * @property string|null $token
 * @property CarbonImmutable $last_activity_at
 */
class Cart extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'customer_id',
        'token',
        'last_activity_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_activity_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        // ترتیب صریح: بدون `ORDER BY` پایگاه داده ردیف‌ها را به ترتیب فیزیکی
        // می‌دهد و هر `UPDATE` (تغییر تعداد) ردیف را به انتهای فهرست می‌برد.
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * شناسه تصادفی سبد مهمان.
     *
     * ۴۸ کاراکتر: حدس زدنش یعنی دسترسی به سبد یک غریبه. کوکی HttpOnly
     * است، پس اسکریپت صفحه هم نمی‌تواند بخواندش.
     */
    public static function newToken(): string
    {
        return Str::random(48);
    }

    /** مهر «تازه دست خورد»؛ برای پاک کردن سبدهای رهاشده مهمان. */
    public function touchActivity(): void
    {
        $this->update(['last_activity_at' => now()]);
    }
}
