<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * یکسان‌سازی شماره موبایل.
 *
 * کاربر ممکن است شماره را با اعداد فارسی، با +98، با 0098 یا بدون صفر
 * اول بنویسد. همه این شکل‌ها یک شماره‌اند و باید به یک ردیف کاربر برسند،
 * وگرنه یک نفر می‌تواند چند حساب بسازد.
 *
 * شکل ذخیره‌شده همیشه ۱۱ رقم با صفر ابتدا است: 09123456789
 *
 * @see docs/SPEC.md بخش ۱
 */
final class Mobile
{
    /** ارقام فارسی و عربی، به ترتیب صفر تا نه. */
    private const NON_LATIN_DIGITS = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /**
     * شماره را به شکل یکسان ۱۱ رقمی برمی‌گرداند، یا null اگر شماره موبایل
     * ایران نباشد.
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = strtr(trim($input), self::NON_LATIN_DIGITS);

        // جداکننده‌هایی که کاربر می‌گذارد: فاصله، خط تیره، پرانتز
        $digits = preg_replace('/[^0-9+]/', '', $digits) ?? '';

        // +989123456789 و 00989123456789 و 989123456789 → 9123456789
        $digits = preg_replace('/^(?:\+98|0098|98)/', '', $digits) ?? '';

        // 9123456789 → 09123456789
        if (preg_match('/^9\d{9}$/', $digits) === 1) {
            $digits = '0'.$digits;
        }

        return self::isValid($digits) ? $digits : null;
    }

    /** شماره موبایل ایران: ۱۱ رقم که با 09 شروع می‌شود. */
    public static function isValid(string $mobile): bool
    {
        return preg_match('/^09\d{9}$/', $mobile) === 1;
    }

    /**
     * شکل نمایشی برای پیام و لاگ، با چهار رقم آخر باز.
     * مثال: 09123456789 → 0912***6789
     */
    public static function mask(string $mobile): string
    {
        if (! self::isValid($mobile)) {
            return $mobile;
        }

        return substr($mobile, 0, 4).'***'.substr($mobile, -4);
    }
}
