<?php

declare(strict_types=1);

use App\Support\JalaliMonth;
use Carbon\CarbonImmutable;

/**
 * مرز ماه شمسی.
 *
 * عددهای مرجع از تقویم گرفته شده‌اند: اول مهر ۱۴۰۵ برابر ۲۳ سپتامبر
 * ۲۰۲۶ است و تهران +۰۳:۳۰ (بدون ساعت تابستانی از ۲۰۲۲).
 *
 * @see docs/SPEC.md بخش ۸
 */
it('starts and ends a jalali month at midnight tehran, expressed in utc', function (): void {
    $month = JalaliMonth::of(1405, 7);

    // ۲۳ سپتامبر ۰۰:۰۰ تهران = ۲۲ سپتامبر ۲۰:۳۰ UTC
    expect($month->startsAt->toIso8601String())->toBe('2026-09-22T20:30:00+00:00');
    expect($month->endsAt->toIso8601String())->toBe('2026-10-22T20:30:00+00:00');
});

it('rolls esfand over into farvardin of the next year', function (): void {
    $esfand = JalaliMonth::of(1404, 12);
    $farvardin = JalaliMonth::of(1405, 1);

    // پایان اسفند دقیقاً شروع فروردین است؛ بین دو ماه شکافی نیست.
    expect($esfand->endsAt->toIso8601String())->toBe($farvardin->startsAt->toIso8601String());
});

it('finds the month containing a moment', function (): void {
    $month = JalaliMonth::containing(CarbonImmutable::parse('2026-10-01T12:00:00Z'));

    expect($month->year)->toBe(1405);
    expect($month->month)->toBe(7);
    expect($month->label())->toBe('مهر 1405');
});

/**
 * این همان حالتی است که با ماه میلادی اشتباه می‌شد.
 *
 * ساعت ۲۱:۰۰ به وقت UTC در ۲۲ سپتامبر، در تهران ۰۰:۳۰ بامداد ۲۳ سپتامبر
 * است — یعنی **اول مهر**. اگر مرز با UTC حساب شود، این لحظه در شهریور
 * می‌افتد و سهمیه ماه مشتری یک شبانه‌روز جابجا می‌شود.
 */
it('uses the shop timezone for the boundary, not utc', function (): void {
    $justAfterTehranMidnight = JalaliMonth::containing(
        CarbonImmutable::parse('2026-09-22T21:00:00Z'),
    );

    expect($justAfterTehranMidnight->month)->toBe(7);

    $justBefore = JalaliMonth::containing(
        CarbonImmutable::parse('2026-09-22T20:00:00Z'),
    );

    expect($justBefore->month)->toBe(6);
});

it('treats the boundary as half open', function (): void {
    $month = JalaliMonth::of(1405, 7);

    // لحظه شروع داخل بازه است و لحظه پایان بیرون آن، وگرنه سفارشِ
    // نیمه‌شب در دو ماه شمرده می‌شد.
    expect($month->startsAt->lessThan($month->endsAt))->toBeTrue();
    expect(JalaliMonth::containing($month->startsAt)->month)->toBe(7);
    expect(JalaliMonth::containing($month->endsAt)->month)->toBe(8);
});
