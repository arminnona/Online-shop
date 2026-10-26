<?php

declare(strict_types=1);

use App\Support\Fa;
use Carbon\CarbonImmutable;

it('formats rial as toman with Persian digits and separators', function (): void {
    expect(Fa::toman(12_500_000))->toBe('۱٬۲۵۰٬۰۰۰ تومان')
        // کسر زیر یک تومان به پایین: «حداکثر X» از واقعیت بیشتر نمی‌شود.
        ->and(Fa::toman(19))->toBe('۱ تومان')
        ->and(Fa::toman(0))->toBe('۰ تومان');
});

it('formats dates in the Jalali calendar', function (): void {
    expect(Fa::date(CarbonImmutable::parse('2026-10-26 12:00', 'Asia/Tehran')))->toBe('۱۴۰۵/۰۸/۰۴')
        ->and(Fa::date(null))->toBe('—');
});
