<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * همه نشست‌ها و توکن‌های یک کاربر را باطل می‌کند — هنگام غیرفعال‌شدن
 * یا عوض‌شدن رمز.
 *
 * فقط نشست درایور `database` فهرست‌پذیر است؛ با redis (که docker استفاده
 * می‌کند) راهی برای شمردن نشست‌های یک کاربر نیست، و میان‌افزار
 * `EnsureUserIsActive` است که کاربر غیرفعال را در درخواست بعدی بیرون
 * می‌اندازد.
 */
final class SessionRevoker
{
    public static function revoke(User $user): void
    {
        $user->tokens()->delete();

        if (config('session.driver') === 'database'
            && Schema::hasTable((string) config('session.table', 'sessions'))) {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
