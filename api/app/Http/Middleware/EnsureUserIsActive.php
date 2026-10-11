<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * کاربر غیرفعال‌شده با نشست باز هم نباید کاری بکند.
 *
 * بررسی `is_active` فقط هنگام ورود بود؛ ادمینی که کارمندی را غیرفعال
 * می‌کرد، نشست او را زنده می‌گذاشت. این میان‌افزار در گروه `api` است و
 * کاربرِ شناخته‌شده با نگهبان sanctum را در هر درخواست می‌سنجد؛ مهمان
 * (بدون نشست) دست‌نخورده رد می‌شود.
 */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user('sanctum');

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();

        return ApiResponse::error(
            ErrorCode::ACCOUNT_INACTIVE,
            'این حساب غیرفعال است. با پشتیبانی تماس بگیرید.',
            401,
        );
    }
}
