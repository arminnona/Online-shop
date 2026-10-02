<?php

declare(strict_types=1);

use App\Domain\Inventory\FirstInFirstOutAcrossOwners;
use App\Domain\Inventory\LotStock;

/*
|--------------------------------------------------------------------------
| تقسیم «اول‌ورود» (بین همه مالک‌ها، نه فقط داخل سهم یکی)
|--------------------------------------------------------------------------
| بدون دیتابیس، مثل EqualRoundRobinTest. شناسه دسته در این تست همان
| ترتیب ورود را نشان می‌دهد: عدد کوچک‌تر یعنی قدیمی‌تر.
|
| @see docs/SPEC.md بخش ۱۰
*/

beforeEach(function (): void {
    $this->split = fn (int $needed, array $lots) => (new FirstInFirstOutAcrossOwners)
        ->split($needed, $lots);
});

it('drains the oldest lot across owners first, ignoring owner boundaries', function (): void {
    /*
     | دسته مالک ۱ (شناسه ۱، قدیمی‌تر) باید کامل مصرف شود، بعد از آن
     | دسته مالک ۲ (شناسه ۲) — با اینکه مالک ۲ می‌تواند راحت کل نیاز را
     | تنها بدهد، چرخش به ترتیب نوبت یا نسبت هیچ نقشی اینجا ندارد.
     */
    $result = ($this->split)(8, [
        new LotStock(lotId: 1, ownerId: 1, free: 5),
        new LotStock(lotId: 2, ownerId: 2, free: 20),
    ]);

    expect($result->perOwner)->toBe([1 => 5, 2 => 3]);
});

it('is indifferent to the order lots are given in: it sorts by lotId itself', function (): void {
    // همان مثال بالا، ولی دسته‌ها برعکس داده شده‌اند.
    $result = ($this->split)(8, [
        new LotStock(lotId: 2, ownerId: 2, free: 20),
        new LotStock(lotId: 1, ownerId: 1, free: 5),
    ]);

    expect($result->perOwner)->toBe([1 => 5, 2 => 3]);
});

it('can let an older lot of one owner precede a newer lot of the same owner', function (): void {
    // مالک ۱ دو دسته دارد (۱ و ۳) و مالک ۲ یک دسته میانی (۲). ترتیب
    // واقعی مصرف باید ۱ → ۲ → ۳ باشد، نه گروه‌بندی‌شده بر اساس مالک.
    $result = ($this->split)(7, [
        new LotStock(lotId: 1, ownerId: 1, free: 3),
        new LotStock(lotId: 2, ownerId: 2, free: 2),
        new LotStock(lotId: 3, ownerId: 1, free: 10),
    ]);

    // از دسته ۱ همه ۳ تا، از دسته ۲ همه ۲ تا، و ۲ تای باقی از دسته ۳.
    expect($result->perOwner)->toBe([1 => 5, 2 => 2]);
});

it('skips an empty lot without breaking the age order', function (): void {
    $result = ($this->split)(3, [
        new LotStock(lotId: 1, ownerId: 1, free: 0),
        new LotStock(lotId: 2, ownerId: 2, free: 10),
    ]);

    expect($result->perOwner)->toBe([2 => 3])
        ->and($result->perOwner)->not->toHaveKey(1);
});

it('reports the shortfall instead of throwing', function (): void {
    $result = ($this->split)(100, [
        new LotStock(lotId: 1, ownerId: 1, free: 3),
        new LotStock(lotId: 2, ownerId: 2, free: 4),
    ]);

    expect($result->total())->toBe(7)
        ->and($result->shortfall)->toBe(93)
        ->and($result->isComplete())->toBeFalse();
});

it('has no turn concept: lastOwnerId is always null', function (): void {
    $result = ($this->split)(5, [new LotStock(lotId: 1, ownerId: 1, free: 10)]);

    expect($result->lastOwnerId)->toBeNull();
});

it('does nothing for a zero or negative quantity', function (int $needed): void {
    $result = ($this->split)($needed, [new LotStock(lotId: 1, ownerId: 1, free: 10)]);

    expect($result->perOwner)->toBe([])
        ->and($result->shortfall)->toBe(0);
})->with([0, -5]);
