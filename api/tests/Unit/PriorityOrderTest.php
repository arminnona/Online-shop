<?php

declare(strict_types=1);

use App\Domain\Inventory\PriorityOrder;

/*
|--------------------------------------------------------------------------
| تقسیم «اولویت‌دار»
|--------------------------------------------------------------------------
| بدون دیتابیس، مثل EqualRoundRobinTest.
|
| @see docs/SPEC.md بخش ۱۰
*/

beforeEach(function (): void {
    $this->split = fn (int $needed, array $free) => (new PriorityOrder)
        ->split($needed, $free);
});

it('drains the first owner completely before touching the second', function (): void {
    $result = ($this->split)(7, [1 => 5, 2 => 10, 3 => 10]);

    // برخلاف «مساوی با چرخش»، اینجا تقسیم مساوی نیست: مالک اول تا ته
    // موجودی‌اش (۵) می‌دهد، باقی (۲) از مالک دوم می‌آید.
    expect($result->perOwner)->toBe([1 => 5, 2 => 2])
        ->and($result->perOwner)->not->toHaveKey(3);
});

it('gives everything to the first owner when they have enough alone', function (): void {
    $result = ($this->split)(4, [1 => 10, 2 => 10]);

    expect($result->perOwner)->toBe([1 => 4])
        ->and($result->perOwner)->not->toHaveKey(2);
});

it('follows the given array order as the priority order, not the owner id', function (): void {
    // ترتیب آرایه، ترتیب اولویت است؛ شناسه مالک بی‌ربط است.
    $result = ($this->split)(3, [9 => 2, 2 => 10]);

    expect($result->perOwner)->toBe([9 => 2, 2 => 1]);
});

it('skips an owner with no stock and moves to the next in priority', function (): void {
    $result = ($this->split)(4, [1 => 0, 2 => 10]);

    expect($result->perOwner)->toBe([2 => 4]);
});

it('reports the shortfall instead of throwing', function (): void {
    $result = ($this->split)(100, [1 => 3, 2 => 4]);

    expect($result->total())->toBe(7)
        ->and($result->shortfall)->toBe(93)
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
