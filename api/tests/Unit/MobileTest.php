<?php

declare(strict_types=1);

use App\Domain\Identity\Mobile;

it('normalizes every shape a user might type', function (string $input): void {
    // همه این شکل‌ها یک شماره‌اند و باید به یک ردیف کاربر برسند، وگرنه
    // یک نفر می‌تواند چند حساب بسازد.
    expect(Mobile::normalize($input))->toBe('09123456789');
})->with([
    '09123456789',
    '9123456789',
    '+989123456789',
    '00989123456789',
    '989123456789',
    '0912 345 6789',
    '0912-345-6789',
    ' 09123456789 ',
    '۰۹۱۲۳۴۵۶۷۸۹',
    '٠٩١٢٣٤٥٦٧٨٩',
    '+۹۸۹۱۲۳۴۵۶۷۸۹',
]);

it('rejects anything that is not an Iranian mobile number', function (?string $input): void {
    expect(Mobile::normalize($input))->toBeNull();
})->with([
    null,
    '',
    '08123456789',   // با 09 شروع نمی‌شود
    '0912345678',    // یک رقم کم
    '091234567890',  // یک رقم زیاد
    '02112345678',   // تلفن ثابت
    'not-a-number',
]);

it('masks the middle of the number for messages and logs', function (): void {
    expect(Mobile::mask('09123456789'))->toBe('0912***6789');
});

it('leaves an invalid number untouched when masking', function (): void {
    // ماسک نباید خودش اعتبارسنجی کند؛ فقط نمایش را امن می‌کند.
    expect(Mobile::mask('bad'))->toBe('bad');
});
