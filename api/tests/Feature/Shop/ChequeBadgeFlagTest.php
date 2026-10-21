<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * نشان «چک» روی کالا: همه‌جا (کارت، پیشنهاد جستجو، علاقه‌مندی‌ها) فقط برای کسی
 * که قیمت چکی را می‌بیند و فقط برای کالایی که طرح چک دارد.
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->customer = Customer::factory()->inGroup(CustomerGroup::factory()->allowingCheque()->create())->create();

    $owner = Owner::factory()->core(100)->create();

    $this->make = function (string $name, bool $cheque) use ($owner): Product {
        $product = Product::factory()->create([
            'name' => $name,
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => 1_000_000,
            'cheque_mode' => $cheque ? 'default' : 'off',
        ]);

        StockLot::factory()->of($product)->ownedBy($owner)->holding(50)->create(['unit_cost_rial' => 500_000]);

        return $product;
    };

    $this->withCheque = ($this->make)('کالای چکی‌دار', true);
    $this->cashOnly = ($this->make)('کالای فقط نقدی', false);
});

it('flags cheque-able products in the search suggestions', function (): void {
    $products = collect($this->actingAs($this->customer->user)->getJson('/api/v1/shop/search/suggest?q=کالای')
        ->json('data.products'))->keyBy('name');

    expect($products['کالای چکی‌دار']['cheque'])->toBeTrue()
        ->and($products['کالای فقط نقدی']['cheque'])->toBeFalse();
});

it('shows the cheque flag to a guest too, without a price when prices are limited to eligible customers', function (): void {
    app(Settings::class)->set('cheque.price_visibility', 'eligible');

    $products = collect($this->getJson('/api/v1/shop/search/suggest?q=کالای')->json('data.products'))->keyBy('name');

    expect($products['کالای چکی‌دار']['cheque'])->toBeTrue()
        ->and($products['کالای فقط نقدی']['cheque'])->toBeFalse();

    $cards = collect($this->getJson('/api/v1/shop/search?q=کالای')->json('data.items'))->keyBy('name');

    expect($cards['کالای چکی‌دار']['cheque_available'])->toBeTrue()
        ->and($cards['کالای چکی‌دار']['cheque_price'])->toBeNull()
        ->and($cards['کالای فقط نقدی']['cheque_available'])->toBeFalse();
});

it('shows the cheque flag to a customer whose group has no cheques, without a price when limited to eligible', function (): void {
    app(Settings::class)->set('cheque.price_visibility', 'eligible');

    $plain = Customer::factory()->inGroup(CustomerGroup::factory()->create(['allow_cheque' => false]))->create();

    $cards = collect($this->actingAs($plain->user)->getJson('/api/v1/shop/search?q=کالای')->json('data.items'))->keyBy('name');

    expect($cards['کالای چکی‌دار']['cheque_available'])->toBeTrue()
        ->and($cards['کالای چکی‌دار']['cheque_price'])->toBeNull();
});

it('flags the product page for everyone', function (): void {
    app(Settings::class)->set('cheque.price_visibility', 'eligible');

    $this->getJson("/api/v1/shop/products/{$this->withCheque->slug}")
        ->assertOk()
        ->assertJsonPath('data.product.cheque_available', true)
        ->assertJsonPath('data.product.cheque_price', null);

    $this->getJson("/api/v1/shop/products/{$this->cashOnly->slug}")
        ->assertJsonPath('data.product.cheque_available', false);
});

it('flags cheque-able products in the wishlist', function (): void {
    $this->customer->wishlistProducts()->attach([
        $this->withCheque->id => ['created_at' => now()],
        $this->cashOnly->id => ['created_at' => now()],
    ]);

    $items = collect($this->actingAs($this->customer->user)->getJson('/api/v1/account/wishlist')->json('data.items'))
        ->keyBy('name');

    expect($items['کالای چکی‌دار']['cheque'])->toBeTrue()
        ->and($items['کالای فقط نقدی']['cheque'])->toBeFalse();
});

it('carries cheque_price on the cards of an eligible customer only for cheque-able products', function (): void {
    $items = collect($this->actingAs($this->customer->user)->getJson('/api/v1/shop/search?q=کالای')->json('data.items'))
        ->keyBy('name');

    expect($items['کالای چکی‌دار']['cheque_price'])->not->toBeNull()
        ->and($items['کالای فقط نقدی']['cheque_price'])->toBeNull();
});
