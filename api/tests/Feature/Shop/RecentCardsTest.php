<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Category;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * کارت‌های «بازدیدهای اخیر»: فهرست در مرورگر است، قیمت و موجودی از سرور.
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $owner = Owner::factory()->core(100)->create();
    $this->make = function (string $name, array $overrides = []) use ($owner): Product {
        $product = Product::factory()->create([
            'name' => $name,
            'category_id' => Category::factory()->create()->id,
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => 2_000_000,
            ...$overrides,
        ]);
        StockLot::factory()->of($product)->ownedBy($owner)->holding(5)->create();

        return $product;
    };
});

it('returns live cards in the asked order and drops hidden or unknown items', function (): void {
    $a = ($this->make)('کالای اول');
    $b = ($this->make)('کالای دوم', ['base_price_rial' => 3_000_000]);
    $hidden = ($this->make)('کالای پیش‌نویس', ['status' => ProductStatus::Draft]);
    $package = Package::factory()->create(['name' => 'پکیج', 'status' => ProductStatus::Active, 'base_price_rial' => 5_000_000]);
    $package->items()->create(['product_id' => $a->id, 'qty' => 1]);

    $items = $this->getJson("/api/v1/shop/cards?items=product:{$b->id},package:{$package->id},product:{$hidden->id},product:999999,product:{$a->id},bad")
        ->assertOk()
        ->json('data.items');

    expect(collect($items)->map(fn (array $card): string => $card['type'].':'.$card['name'])->all())
        ->toBe(['product:کالای دوم', 'package:پکیج', 'product:کالای اول'])
        ->and($items[0]['unit_price_rial'])->toBe(3_000_000);
});

it('returns nothing for an empty list', function (): void {
    $this->getJson('/api/v1/shop/cards')->assertOk()->assertJsonPath('data.items', []);
});
