<?php

declare(strict_types=1);

use App\Domain\Inventory\ProportionalToStock;

/*
|--------------------------------------------------------------------------
| تقسیم «به نسبت موجودی»
|--------------------------------------------------------------------------
| بدون دیتابیس، مثل EqualRoundRobinTest.
|
| @see docs/SPEC.md بخش ۱۰
*/

beforeEach(function (): void {
    $this->split = fn (int $needed, array $free) => (new ProportionalToStock)
        ->split($needed, $free);
});

it('splits exactly by the ratio of free stock', function (): void {
    // مالک ۱ دو برابر مالک ۲ موجودی دارد؛ سهمش هم باید دو برابر باشد.
    $result = ($this->split)(9, [1 => 20, 2 => 10]);

    expect($result->perOwner)->toBe([1 => 6, 2 => 3])
        ->and($result->shortfall)->toBe(0);
});

it('never gives an owner more than their own free stock', function (): void {
    /*
     | ۱۰۰۰ واحد بین مالکی با ۳ تا و مالکی با ۱: نسبت دقیق به مالک اول
     | ۷۵۰ می‌دهد که از ظرفیتش خیلی بیشتر است؛ ولی نیاز از جمع ظرفیت‌ها
     | بیشتر است، پس همه ظرفیت پخش می‌شود و نه بیشتر.
     */
    $result = ($this->split)(1000, [1 => 3, 2 => 1]);

    expect($result->perOwner)->toBe([1 => 3, 2 => 1])
        ->and($result->total())->toBe(4)
        ->and($result->shortfall)->toBe(996);
});

it('gives the leftover unit to the owner with the largest rounded-off remainder', function (): void {
    // ۷ بین ۳ مالک با موجودی مساوی: ۲ و ۲ و ۲ با یک باقیمانده که باید
    // به یکی برسد؛ جمع باید دقیقاً ۷ بماند.
    $result = ($this->split)(7, [1 => 10, 2 => 10, 3 => 10]);

    expect($result->total())->toBe(7)
        ->and(array_sum($result->perOwner))->toBe(7);
});

it('excludes an owner with no stock from the split', function (): void {
    $result = ($this->split)(6, [1 => 0, 2 => 10, 3 => 10]);

    expect($result->perOwner)->not->toHaveKey(1)
        ->and($result->perOwner)->toBe([2 => 3, 3 => 3]);
});

it('reports the shortfall when no owner has any stock', function (): void {
    $result = ($this->split)(5, [1 => 0, 2 => 0]);

    expect($result->perOwner)->toBe([])
        ->and($result->shortfall)->toBe(5)
        ->and($result->isComplete())->toBeFalse();
});

it('has no turn concept: lastOwnerId is always null', function (): void {
    $result = ($this->split)(5, [1 => 10, 2 => 10]);

    expect($result->lastOwnerId)->toBeNull();
});

it('does nothing for a zero or negative quantity', function (int $needed): void {
    $result = ($this->split)($needed, [1 => 10]);

    expect($result->perOwner)->toBe([])
        ->and($result->shortfall)->toBe(0);
})->with([0, -5]);
