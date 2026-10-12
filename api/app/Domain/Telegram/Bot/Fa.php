<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Bot;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Morilog\Jalali\Jalalian;

/**
 * قالب‌بندی فارسی برای پیام‌های بات: رقم، تومان و تاریخ شمسی.
 */
final class Fa
{
    public static function digits(string|int $value): string
    {
        return strtr((string) $value, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬',
        ]);
    }

    /** ریال → «۱٬۲۵۰٬۰۰۰ تومان». */
    public static function toman(int $rial): string
    {
        return self::digits(number_format(intdiv($rial, 10))).' تومان';
    }

    /** تاریخ شمسی: «۱۴۰۵/۰۷/۲۱». */
    public static function date(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return self::digits(Jalalian::fromCarbon(Carbon::instance($date))->format('Y/m/d'));
    }

    public static function dateTime(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return self::digits(Jalalian::fromCarbon(Carbon::instance($date))->format('Y/m/d H:i'));
    }
}
