<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\CalendarUtils;

/**
 * بازه تاریخ شمسی برای فیلتر گزارش‌ها (SPEC بخش ۱۹).
 *
 * ورودی رشته `Y-m-d` شمسی است (مثلاً «۱۴۰۵-۰۱-۰۱»، با رقم فارسی یا
 * لاتین)؛ خروجی بازه UTC نیم‌باز `[from, to)` برای مقایسه مستقیم با
 * ستون‌های دیتابیس — همان قرارداد `JalaliMonth`.
 */
final readonly class JalaliDateRange
{
    private function __construct(
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
    ) {}

    public static function fromRequest(?string $from, ?string $to): self
    {
        $timezone = (string) config('shop.timezone');

        $start = self::parse($from, $timezone, 'from');
        $end = self::parse($to, $timezone, 'to');

        if ($start !== null && $end !== null && $start->greaterThan($end)) {
            throw ValidationException::withMessages([
                'from' => 'تاریخ شروع نباید بعد از تاریخ پایان باشد.',
            ]);
        }

        return new self(
            from: $start,
            // «تا» شامل همان روز است، پس مرز پایان روز بعدی (به وقت تهران) گرفته می‌شود.
            to: $end?->setTimezone($timezone)->addDay()->startOfDay()->utc(),
        );
    }

    /**
     * مرز روز تهران به‌صورت رشته `Y-m-d` برای مقایسه با ستون‌های «date»
     * (مثل سررسید چک) که منطقه زمانی ندارند.
     */
    public function fromDate(): ?string
    {
        return $this->from?->setTimezone((string) config('shop.timezone'))->toDateString();
    }

    /** آخرین روز **شامل** بازه، به‌صورت `Y-m-d` تهران. */
    public function toDateInclusive(): ?string
    {
        return $this->to?->setTimezone((string) config('shop.timezone'))->subDay()->toDateString();
    }

    /**
     * ورودی خالی یعنی «بدون فیلتر»؛ ولی ورودی ناقص یا نادرست (مثل
     * «۱۴۰۵-۱۲-۳۰» در سال کبیسه‌نشده) خطای اعتبارسنجی ۴۲۲ است، نه
     * بی‌صدا نادیده گرفته شدن — گزارشی که فیلترش را بی‌خبر رها کند
     * ادمین را به عدد اشتباه می‌رساند.
     */
    private static function parse(?string $value, string $timezone, string $field): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $latin = Digits::toLatin($value);

        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $latin, $m) !== 1
            || ! CalendarUtils::checkDate((int) $m[1], (int) $m[2], (int) $m[3])) {
            throw ValidationException::withMessages([
                $field => 'تاریخ معتبر نیست؛ قالب درست مثل ۱۴۰۵-۰۱-۱۵ است.',
            ]);
        }

        [$gy, $gm, $gd] = CalendarUtils::toGregorian((int) $m[1], (int) $m[2], (int) $m[3]);

        // ابتدا ساعت ۰۰:۰۰ همان روز در منطقه فروشگاه، بعد UTC.
        return CarbonImmutable::create($gy, $gm, $gd, 0, 0, 0, $timezone)->utc();
    }
}
