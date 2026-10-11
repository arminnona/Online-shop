<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * عبارت جستجو حداکثر ۱۰۰ نویسه (معادل `max:100`).
 *
 * اعتبارسنجی در کنترلر کاتالوگ نیست، پس اینجا و سطح مسیر اعمال می‌شود.
 */
final class LimitSearchTerm
{
    public const MAX = 100;

    public function handle(Request $request, Closure $next): Response
    {
        $term = $request->query('q');

        if (is_array($term) || (is_string($term) && mb_strlen($term) > self::MAX)) {
            return ApiResponse::error(
                ErrorCode::VALIDATION_FAILED,
                'عبارت جستجو حداکثر ۱۰۰ نویسه می‌تواند باشد.',
                422,
                ['q' => ['عبارت جستجو حداکثر ۱۰۰ نویسه می‌تواند باشد.']],
            );
        }

        return $next($request);
    }
}
