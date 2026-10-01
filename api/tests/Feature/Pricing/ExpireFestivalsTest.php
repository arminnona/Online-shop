<?php

declare(strict_types=1);

use App\Domain\Pricing\DiscountType;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;

/**
 * غیرفعال شدن خودکار جشنواره تمام‌شده.
 *
 * @see docs/SPEC.md بخش ۷
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
});

/** @param array<string, mixed> $attributes */
function festivalOn(array $attributes): Product
{
    $product = Product::factory()->create();

    $product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 1000,
        ...$attributes,
    ]);

    return $product;
}

it('switches off a festival whose end date has passed', function (): void {
    $product = festivalOn(['ends_at' => CarbonImmutable::now()->subHour()]);

    $this->artisan('shop:expire-festivals')->assertSuccessful();

    expect($product->festival()->firstOrFail()->is_active)->toBeFalse();
});

it('leaves a running festival alone', function (): void {
    $product = festivalOn(['ends_at' => CarbonImmutable::now()->addDay()]);

    $this->artisan('shop:expire-festivals')->assertSuccessful();

    expect($product->festival()->firstOrFail()->is_active)->toBeTrue();
});

it('leaves an open ended festival alone', function (): void {
    $product = festivalOn(['ends_at' => null]);

    $this->artisan('shop:expire-festivals')->assertSuccessful();

    expect($product->festival()->firstOrFail()->is_active)->toBeTrue();
});

/**
 * دستور برای **درستی قیمت** لازم نیست؛ `isRunningAt` خودش بازه را
 * بررسی می‌کند. این تست همان را تثبیت می‌کند، تا اگر روزی زمان‌بند
 * نچرخید، تخفیف تمام‌شده روی قیمت اثر نگذارد.
 */
it('does not apply an expired festival even before the command runs', function (): void {
    $product = festivalOn(['ends_at' => CarbonImmutable::now()->subHour()]);

    expect($product->festival()->firstOrFail()->isRunningAt())->toBeFalse();
});
