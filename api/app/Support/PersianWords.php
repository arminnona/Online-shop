<?php

declare(strict_types=1);

namespace App\Support;

/**
 * عدد به حروف فارسی («۱٬۲۰۰٬۰۰۰» ← «یک میلیون و دویست هزار»)، برای مبلغ
 * روی فاکتور. فقط عدد صحیح نامنفی؛ واحد (تومان) را فراخوان می‌گذارد.
 */
final class PersianWords
{
    private const ONES = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده',
        'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];

    private const TENS = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];

    private const HUNDREDS = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];

    private const SCALES = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد'];

    public static function number(int $value): string
    {
        if ($value <= 0) {
            return 'صفر';
        }

        $groups = [];
        $scale = 0;

        while ($value > 0 && $scale < count(self::SCALES)) {
            $chunk = $value % 1000;
            $value = intdiv($value, 1000);

            if ($chunk > 0) {
                $words = ($chunk === 1 && $scale === 1) ? '' : self::triple($chunk);
                $groups[] = self::SCALES[$scale] === '' ? $words : trim($words.' '.self::SCALES[$scale]);
            }

            $scale++;
        }

        return implode(' و ', array_reverse($groups));
    }

    /** یک تا ۹۹۹. */
    private static function triple(int $n): string
    {
        $parts = [];

        if ($n >= 100) {
            $parts[] = self::HUNDREDS[intdiv($n, 100)];
            $n %= 100;
        }

        if ($n >= 20) {
            $parts[] = self::TENS[intdiv($n, 10)];
            $n %= 10;
        }

        if ($n > 0) {
            $parts[] = self::ONES[$n];
        }

        return implode(' و ', $parts);
    }
}
