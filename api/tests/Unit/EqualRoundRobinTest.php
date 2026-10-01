<?php

declare(strict_types=1);

use App\Domain\Inventory\EqualRoundRobin;

/*
|--------------------------------------------------------------------------
| تقسیم «مساوی با چرخش»
|--------------------------------------------------------------------------
| بدون دیتابیس: الگوریتم چیزی نمی‌خواند و نمی‌نویسد، پس تستش هم نباید
| به جدول نیاز داشته باشد. شناسه‌های مالک در این تست عدد دلخواه‌اند.
|
| @see docs/SPEC.md بخش ۱۰
*/

beforeEach(function (): void {
    $this->split = fn (int $needed, array $free, ?int $last = null) => (new EqualRoundRobin)
        ->split($needed, $free, $last);
});

it('splits evenly when it divides exactly', function (): void {
    $result = ($this->split)(9, [1 => 10, 2 => 10, 3 => 10]);

    expect($result->perOwner)->toBe([1 => 3, 2 => 3, 3 => 3])
        ->and($result->shortfall)->toBe(0)
        // تقسیم کاملاً مساوی باقیمانده‌ای ندارد، پس نوبت جابجا نمی‌شود.
        ->and($result->lastOwnerId)->toBeNull();
});

it('gives the leftover units to the first owners and records the turn', function (): void {
    // ۷ بین ۳ مالک: ۲ و ۲ و ۲، و یک واحد باقی به اولی.
    $result = ($this->split)(7, [1 => 10, 2 => 10, 3 => 10]);

    expect($result->perOwner)->toBe([1 => 3, 2 => 2, 3 => 2])
        ->and($result->lastOwnerId)->toBe(1);
});

it('starts the leftover after the owner who got it last time', function (): void {
    // همان ۷ واحد، ولی نوبت قبلی مالک ۱ بود، پس این بار ۲ می‌گیرد.
    $result = ($this->split)(7, [1 => 10, 2 => 10, 3 => 10], last: 1);

    expect($result->perOwner)->toBe([1 => 2, 2 => 3, 3 => 2])
        ->and($result->lastOwnerId)->toBe(2);
});

it('keeps the round-robin fair over many small orders', function (): void {
    /*
     | همین قاعده دلیل وجود `lastOwnerId` است: ۹ سفارش یک‌واحدی باید
     | دقیقاً ۳ تا به هر مالک بدهد. بدون ذخیره نوبت، هر ۹ واحد به مالک
     | اول می‌رسید.
     */
    $totals = [1 => 0, 2 => 0, 3 => 0];
    $turn = null;

    for ($i = 0; $i < 9; $i++) {
        $result = ($this->split)(1, [1 => 10, 2 => 10, 3 => 10], last: $turn);
        $turn = $result->lastOwnerId;

        foreach ($result->perOwner as $ownerId => $qty) {
            $totals[$ownerId] += $qty;
        }
    }

    expect($totals)->toBe([1 => 3, 2 => 3, 3 => 3]);
});

it('makes up one owner shortage from the others', function (): void {
    /*
     | سهم مساوی ۵ است ولی مالک ۲ فقط ۲ تا دارد. آن ۳ واحد کم‌آمده
     | نباید گم شود: بین بقیه پخش می‌شود.
     */
    $result = ($this->split)(15, [1 => 100, 2 => 2, 3 => 100]);

    expect($result->total())->toBe(15)
        ->and($result->perOwner[2])->toBe(2)
        ->and($result->shortfall)->toBe(0);
});

it('skips an owner with no stock without losing its place in the order', function (): void {
    $result = ($this->split)(4, [1 => 0, 2 => 10, 3 => 10]);

    expect($result->perOwner)->not->toHaveKey(1)
        ->and($result->perOwner)->toBe([2 => 2, 3 => 2]);
});

it('reports the shortfall instead of throwing', function (): void {
    /*
     | تصمیم «سفارش رد شود یا تا همین حد پذیرفته شود» کار لایه بالاتر
     | است، نه کار تقسیم‌کننده.
     */
    $result = ($this->split)(100, [1 => 3, 2 => 4]);

    expect($result->total())->toBe(7)
        ->and($result->shortfall)->toBe(93)
        ->and($result->isComplete())->toBeFalse();
});

it('allocates nothing when no owner has stock', function (): void {
    $result = ($this->split)(5, [1 => 0, 2 => 0]);

    expect($result->perOwner)->toBe([])
        ->and($result->shortfall)->toBe(5);
});

it('gives everything to the only owner that has stock', function (): void {
    $result = ($this->split)(6, [1 => 0, 2 => 50, 3 => 0]);

    expect($result->perOwner)->toBe([2 => 6]);
});

it('starts from the beginning when the turn owner ran out', function (): void {
    // نوبت مالک ۳ بود ولی موجودی ندارد؛ پخش از اول فهرست شروع می‌شود.
    $result = ($this->split)(1, [1 => 10, 2 => 10, 3 => 0], last: 3);

    expect($result->perOwner)->toBe([1 => 1]);
});

it('does nothing for a zero or negative quantity', function (int $needed): void {
    $result = ($this->split)($needed, [1 => 10]);

    expect($result->perOwner)->toBe([])
        ->and($result->shortfall)->toBe(0);
})->with([0, -5]);
