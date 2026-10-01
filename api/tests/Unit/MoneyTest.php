<?php

declare(strict_types=1);

use App\Support\Money;

it('splits evenly when it divides exactly', function (): void {
    expect(Money::split(300, [1, 1, 1]))->toBe([100, 100, 100]);
});

it('never loses or invents a rial', function (array $weights, int $total): void {
    // جمع سهم‌ها همیشه دقیقاً برابر کل است — همین قاعده کل روش است.
    expect(array_sum(Money::split($total, $weights)))->toBe($total);
})->with([
    [[1, 1, 1], 100],
    [[1, 1, 1], 1],
    [[1, 1, 1], 2],
    [[2, 3, 5], 999],
    [[7, 11, 13, 17], 1_000_003],
    [[1], 12_345_679],
    [[1, 0, 1], 7],
    [[5, 5, 5, 5, 5, 5, 5], 123_456_789],
]);

it('gives the leftover rials to the largest fractions first', function (): void {
    // 100 بر 3 → هر کدام 33 و یک ریال باقی؛ کسرها برابرند پس اولی
    // می‌گیرد.
    expect(Money::split(100, [1, 1, 1]))->toBe([34, 33, 33]);
});

it('prefers the larger fraction over the earlier position', function (): void {
    // وزن‌ها 1 و 2: سهم دقیق 3.33 و 6.66 → کسر دومی بزرگ‌تر است، پس
    // ریال باقیمانده به او می‌رسد، نه به اولی.
    expect(Money::split(10, [1, 2]))->toBe([3, 7]);
});

it('gives nothing to a zero weight', function (): void {
    expect(Money::split(100, [1, 0, 1]))->toBe([50, 0, 50]);
});

it('returns all zeros when every weight is zero', function (): void {
    // مبلغ جایی برای رفتن ندارد؛ در گزارش باید دیده شود که تقسیم نشده.
    expect(Money::split(100, [0, 0]))->toBe([0, 0]);
});

it('handles a negative total the same way, for returns', function (): void {
    $shares = Money::split(-100, [1, 1, 1]);

    expect($shares)->toBe([-34, -33, -33]);
    expect(array_sum($shares))->toBe(-100);
});

it('returns an empty list for no weights', function (): void {
    expect(Money::split(100, []))->toBe([]);
});

it('refuses a negative weight', function (): void {
    expect(fn () => Money::split(100, [1, -1]))
        ->toThrow(InvalidArgumentException::class);
});

it('splits a tax-inclusive price into net and vat', function (): void {
    // نرخ ۱۰٪: 1,100,000 شامل مالیات → 1,000,000 + 100,000
    expect(Money::splitVat(1_100_000, 1000))
        ->toBe(['net' => 1_000_000, 'vat' => 100_000]);
});

it('keeps net plus vat exactly equal to gross', function (int $gross, int $rateBp): void {
    $parts = Money::splitVat($gross, $rateBp);

    expect($parts['net'] + $parts['vat'])->toBe($gross);
})->with([
    [1_100_000, 1000],
    [1, 1000],
    [3, 900],
    [999_999, 900],
    [12_345_679, 1000],
    [7, 1],
]);

it('charges no tax on an exempt item', function (): void {
    expect(Money::splitVat(1_100_000, 1000, isExempt: true))
        ->toBe(['net' => 1_100_000, 'vat' => 0]);
});

it('charges no tax when the rate is zero', function (): void {
    expect(Money::splitVat(1_100_000, 0))
        ->toBe(['net' => 1_100_000, 'vat' => 0]);
});

/*
|--------------------------------------------------------------------------
| درصد گرفتن — تخفیف جشنواره
|--------------------------------------------------------------------------
*/

it('takes a percentage with integer rounding to the nearest rial', function (): void {
    expect(Money::percent(1_000_000, 1500))->toBe(150_000);   // ۱۵٪
    expect(Money::percent(2_500_000, 900))->toBe(225_000);    // ۹٪
    expect(Money::percent(1_000_000, 0))->toBe(0);
    expect(Money::percent(1_000_000, 10_000))->toBe(1_000_000); // ۱۰۰٪
});

it('rounds half up, the same way on every machine', function (): void {
    // ۵٪ از ۱۰۱ ریال = ۵٬۰۵ → ۵
    expect(Money::percent(101, 500))->toBe(5);

    // ۵٪ از ۱۱۰ ریال = ۵٬۵ → ۶ (نیم به بالا)
    expect(Money::percent(110, 500))->toBe(6);
});

it('refuses a negative rate', function (): void {
    expect(fn () => Money::percent(1000, -100))->toThrow(InvalidArgumentException::class);
});

/*
|--------------------------------------------------------------------------
| درصد: گرد کردن در برابر کف گرفتن
|--------------------------------------------------------------------------
| دو تابع داریم چون دو سند دو قاعده دارند، و قاطی کردنشان در هزار ردیف
| سفارش، حساب شریک را از سند جدا می‌کند.
|
| @see docs/SPEC.md بخش ۷ — docs/ACCOUNTING.md بخش ۵ و ۶
*/

it('rounds a discount to the nearest rial', function (): void {
    // ۲۰٪ از ۴,۰۹۰,۹۰۹ = ۸۱۸,۱۸۱٫۸ → گرد به ۸۱۸,۱۸۲
    expect(Money::percent(4_090_909, 2000))->toBe(818_182);
});

it('floors a commission so the partner is never overcharged', function (): void {
    // همان عدد، ولی قاعده ACCOUNTING §۵ کف است: ۸۱۸,۱۸۱
    expect(Money::percentFloor(4_090_909, 2000))->toBe(818_181);
});

it('agrees with rounding when the percentage divides exactly', function (): void {
    expect(Money::percentFloor(1_000_000, 2000))->toBe(200_000)
        ->and(Money::percent(1_000_000, 2000))->toBe(200_000);
});

it('floors a negative amount downwards, not towards zero', function (): void {
    /*
     | `intdiv` به سمت صفر می‌برد، که برای عدد منفی «کف» نیست.
     | فراخوان‌های ما همیشه اول `max(0, …)` می‌زنند، ولی تابعی که اسمش
     | floor است باید floor باشد.
     */
    expect(Money::percentFloor(-1001, 1000))->toBe(-101);
});

it('refuses a negative rate in both variants', function (): void {
    expect(fn () => Money::percentFloor(1000, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::percent(1000, -1))->toThrow(InvalidArgumentException::class);
});
