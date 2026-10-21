<?php

declare(strict_types=1);

namespace App\Support;

/**
 * اعتبارسنجی کد ملی و کد اقتصادی خریدار برای فاکتور.
 */
final class IranId
{
    /** کد ملی ۱۰ رقمی با رقم کنترل (الگوریتم استاندارد ثبت احوال). */
    public static function isNationalCode(string $code): bool
    {
        if (preg_match('/^\d{10}$/', $code) !== 1) {
            return false;
        }

        // «۰۰۰۰۰۰۰۰۰۰» و هر ده رقم یکسان، از الگوریتم رد می‌شوند ولی معتبر نیستند.
        if (preg_match('/^(\d)\1{9}$/', $code) === 1) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }

        $rest = $sum % 11;
        $check = (int) $code[9];

        return $rest < 2 ? $check === $rest : $check === 11 - $rest;
    }

    /** کد اقتصادی: ۱۱ تا ۱۴ رقم (۱۱ رقمی شناسهٔ ملی شخص حقوقی، ۱۲ و ۱۴ رقمی کد اقتصادی). */
    public static function isEconomicCode(string $code): bool
    {
        return preg_match('/^\d{11,14}$/', $code) === 1;
    }
}
