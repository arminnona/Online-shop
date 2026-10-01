<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Morilog\Jalali\Jalalian;

/**
 * مرز ماه شمسی، به UTC.
 *
 * سقف ماهانه «جمع سفارش‌های ماه جاری» است و ماه جاری **شمسی** است، نه
 * میلادی. اگر با ماه میلادی حساب شود، سهمیه مشتری وسط ماه خودش صفر
 * می‌شود — و این را مشتری به عنوان باگ گزارش می‌کند، نه تنظیم.
 *
 * دو نکته که اشتباه کردنشان آسان است:
 *
 *   • **منطقه زمانی:** مرز ماه با `shop.timezone` (آسیا/تهران) حساب
 *     می‌شود، نه با `APP_TIMEZONE` که UTC است. ساعت ۲۱:۰۰ آخرین روز
 *     ماه در تهران، در UTC هنوز همان روز است ولی ۰۳:۰۰ اول ماه بعد در
 *     تهران، در UTC روز قبل است.
 *   • **نتیجه در UTC:** مقایسه با ستون‌های دیتابیس باید در UTC باشد،
 *     چون تاریخ‌ها همه UTC ذخیره می‌شوند.
 *
 * بازه نیم‌باز است: `[start, end)`. با بازه بسته، سفارشِ لحظه نیمه‌شب
 * در دو ماه شمرده می‌شد.
 *
 * @see docs/SPEC.md بخش ۸ — docs/DECISIONS.md تصمیم ۵۸
 */
final readonly class JalaliMonth
{
    private function __construct(
        public int $year,
        public int $month,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    /** ماه شمسیِ شامل این لحظه. */
    public static function containing(?CarbonImmutable $moment = null): self
    {
        $timezone = self::timezone();
        $local = ($moment ?? CarbonImmutable::now())->setTimezone($timezone);

        $jalali = Jalalian::fromCarbon($local->toMutable());

        return self::of($jalali->getYear(), $jalali->getMonth());
    }

    /** یک ماه شمسی مشخص، مثلاً مهر ۱۴۰۵. */
    public static function of(int $year, int $month): self
    {
        $timezone = self::timezone();

        $start = Jalalian::fromFormat('Y-m-d H:i:s', sprintf('%04d-%02d-01 00:00:00', $year, $month))
            ->toCarbon()
            ->setTimezone($timezone)
            ->startOfDay();

        // ماه بعد: دی به فروردین سال بعد می‌رسد.
        $nextMonth = $month === 12 ? 1 : $month + 1;
        $nextYear = $month === 12 ? $year + 1 : $year;

        $end = Jalalian::fromFormat('Y-m-d H:i:s', sprintf('%04d-%02d-01 00:00:00', $nextYear, $nextMonth))
            ->toCarbon()
            ->setTimezone($timezone)
            ->startOfDay();

        return new self(
            year: $year,
            month: $month,
            startsAt: CarbonImmutable::instance($start)->utc(),
            endsAt: CarbonImmutable::instance($end)->utc(),
        );
    }

    /**
     * مثل «مهر 1405»، برای پیام خطای سقف.
     *
     * رقم‌ها لاتین می‌مانند: تبدیل به رقم فارسی کار فرانت است
     * (`toPersianDigits`)، و اگر هر دو طرف انجامش دهند عدد دو بار
     * تبدیل می‌شود.
     */
    public function label(): string
    {
        return self::MONTH_NAMES[$this->month].' '.$this->year;
    }

    /** @var array<int, string> */
    private const MONTH_NAMES = [
        1 => 'فروردین',
        2 => 'اردیبهشت',
        3 => 'خرداد',
        4 => 'تیر',
        5 => 'مرداد',
        6 => 'شهریور',
        7 => 'مهر',
        8 => 'آبان',
        9 => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    ];

    private static function timezone(): string
    {
        return (string) config('shop.timezone');
    }
}
