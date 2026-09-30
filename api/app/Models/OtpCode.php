<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * یک کد یک‌بارمصرف ورود. کد خودش ذخیره نمی‌شود، فقط هش آن.
 *
 * @see docs/SPEC.md بخش ۱
 *
 * @property int $id
 * @property string $mobile
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property int $attempts
 * @property Carbon|null $consumed_at
 * @property string|null $request_ip
 * @property Carbon $created_at
 */
class OtpCode extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'mobile',
        'code_hash',
        'expires_at',
        'attempts',
        'consumed_at',
        'request_ip',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * کدی که هنوز مصرف نشده و منقضی هم نشده است.
     *
     * @param  Builder<OtpCode>  $query
     * @return Builder<OtpCode>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    /**
     * تلاش‌های اشتباه از سقف گذشته است، پس این کد سوخته است.
     */
    public function isLocked(): bool
    {
        return $this->attempts >= (int) config('shop.otp.max_attempts');
    }
}
