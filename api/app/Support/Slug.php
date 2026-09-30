<?php

declare(strict_types=1);

namespace App\Support;

/**
 * ساخت نامک (slug) از متن فارسی.
 *
 * `Str::slug` لاراول حروف فارسی را کامل حذف می‌کند و از «دستگاه فشار
 * خون» رشته خالی می‌سازد. پس نامک خودمان را می‌سازیم: حروف فارسی و
 * عربی می‌مانند، ارقام به انگلیسی تبدیل می‌شوند و فاصله و نیم‌فاصله
 * خط تیره می‌شوند.
 *
 * نامک فارسی در آدرس مشکلی ندارد: مرورگر آن را percent-encode می‌کند و
 * موتور جستجو همان را می‌فهمد.
 *
 * @see docs/SPEC.md بخش ۳ و ۴
 */
final class Slug
{
    /** نویسه‌های عربی که شکل فارسی‌شان یکی است. */
    private const NORMALIZE = [
        'ي' => 'ی',
        'ك' => 'ک',
        'ۀ' => 'ه',
        'ة' => 'ه',
        'أ' => 'ا',
        'إ' => 'ا',
        'آ' => 'ا',
        'ؤ' => 'و',
    ];

    public static function make(string $value): string
    {
        $value = Digits::toLatin(trim($value));
        $value = strtr($value, self::NORMALIZE);
        $value = mb_strtolower($value, 'UTF-8');

        // نیم‌فاصله و فاصله و زیرخط همه جداکننده‌اند.
        $value = preg_replace('/[\s\x{200c}_]+/u', '-', $value) ?? '';

        // هر چیزی جز حرف فارسی/عربی، حرف لاتین، رقم و خط تیره می‌رود.
        $value = preg_replace('/[^\x{0621}-\x{06FF}a-z0-9-]+/u', '', $value) ?? '';

        // خط تیره‌های پشت‌سرهم و ابتدا و انتها
        $value = preg_replace('/-+/', '-', $value) ?? '';

        return trim($value, '-');
    }

    /**
     * نامک یکتا: اگر نامک ساخته‌شده تکراری باشد، شماره به آخرش اضافه
     * می‌شود. `$exists` می‌گوید یک نامک قبلاً گرفته شده است یا نه.
     *
     * @param  callable(string): bool  $exists
     */
    public static function unique(string $value, callable $exists, int $maxTries = 100): string
    {
        $base = self::make($value);

        // اگر ورودی هیچ نویسه قابل استفاده‌ای نداشت (مثلاً فقط علامت
        // بود)، نامک خالی نمی‌دهیم چون در آدرس بی‌معنی است.
        if ($base === '') {
            $base = 'item';
        }

        if (! $exists($base)) {
            return $base;
        }

        for ($i = 2; $i <= $maxTries; $i++) {
            $candidate = $base.'-'.$i;

            if (! $exists($candidate)) {
                return $candidate;
            }
        }

        // به بن‌بست خوردیم؛ پسوند تصادفی کوتاه تا حتماً یکتا شود.
        return $base.'-'.bin2hex(random_bytes(3));
    }
}
