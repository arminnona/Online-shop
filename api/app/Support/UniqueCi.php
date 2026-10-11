<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * یکتایی بی‌توجه به حروف بزرگ و کوچک (برای کد کالا: «ab-1» و «AB-1» یکی‌اند).
 */
final class UniqueCi
{
    public static function rule(string $table, string $column, ?int $ignoreId = null, string $message = 'این مقدار قبلاً استفاده شده است.'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($table, $column, $ignoreId, $message): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $query = DB::table($table)->whereRaw("lower({$column}) = ?", [mb_strtolower($value)]);

            if ($ignoreId !== null) {
                $query->where('id', '!=', $ignoreId);
            }

            if ($query->exists()) {
                $fail($message);
            }
        };
    }
}
