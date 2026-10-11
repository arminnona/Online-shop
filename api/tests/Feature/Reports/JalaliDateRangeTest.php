<?php

declare(strict_types=1);

use App\Support\JalaliDateRange;
use Illuminate\Validation\ValidationException;

it('converts a Jalali range to a half-open UTC range on Tehran day boundaries', function (): void {
    $range = JalaliDateRange::fromRequest('1405-01-01', '۱۴۰۵-۰۱-۰۲');

    // ۱۴۰۵/۰۱/۰۱ = ۲۰۲۶-۰۳-۲۱ تهران (UTC+3:30) → ۲۰ مارس ۲۰:۳۰ UTC؛ «تا» شامل همان روز است.
    expect($range->from?->toIso8601String())->toBe('2026-03-20T20:30:00+00:00')
        ->and($range->to?->toIso8601String())->toBe('2026-03-22T20:30:00+00:00')
        ->and($range->fromDate())->toBe('2026-03-21')
        ->and($range->toDateInclusive())->toBe('2026-03-22');
});

it('treats empty input as no filter', function (): void {
    $range = JalaliDateRange::fromRequest('', null);

    expect($range->from)->toBeNull()->and($range->to)->toBeNull();
});

it('rejects malformed dates and impossible days with a validation error', function (string $bad): void {
    expect(fn () => JalaliDateRange::fromRequest($bad, null))->toThrow(ValidationException::class);
})->with(['abc', '1405-13-01', '1405-12-30', '1405-07-31', '1405-1', '2026-03-21x']);

it('accepts the leap-year last day of Esfand', function (): void {
    expect(JalaliDateRange::fromRequest('1403-12-30', null)->from)->not->toBeNull();
});

it('rejects from after to', function (): void {
    expect(fn () => JalaliDateRange::fromRequest('1405-02-01', '1405-01-01'))->toThrow(ValidationException::class);
});
