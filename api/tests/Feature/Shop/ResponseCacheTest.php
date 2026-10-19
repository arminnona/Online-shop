<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * کش کوتاه‌مدت پاسخ کاتالوگ (CacheShopResponse).
 *
 * چیزی که باید تضمین شود، سرعت نیست؛ **نشت‌نکردن**: قیمت یک گروه به
 * گروه دیگر، یا داده‌ی شخصی یک مشتری به مهمان نرسد.
 */
beforeEach(function (): void {
    config(['shop.response_cache.enabled' => true]);

    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $unit = Unit::query()->where('name', 'عدد')->firstOrFail();
    $category = Category::factory()->create(['name' => 'مصرفی', 'slug' => 'masrafi']);
    $owner = Owner::factory()->core(100)->create();

    $this->product = Product::factory()->create([
        'name' => 'سرنگ',
        'category_id' => $category->id,
        'unit_id' => $unit->id,
        'status' => ProductStatus::Active,
        'base_price_rial' => 10_000_000,
    ]);
    StockLot::factory()->of($this->product)->ownedBy($owner)->holding(20)->create();
});

it('serves the second guest request from cache', function (): void {
    $first = $this->getJson('/api/v1/shop/home')->assertOk();
    $second = $this->getJson('/api/v1/shop/home')->assertOk();

    expect($first->headers->get('X-Shop-Cache'))->toBe('MISS')
        ->and($second->headers->get('X-Shop-Cache'))->toBe('HIT')
        ->and($second->json())->toEqual($first->json());
});

it('treats the same query in a different order as one key', function (): void {
    $this->getJson('/api/v1/shop/categories/masrafi?sort=name&page=1')->assertOk();

    $this->getJson('/api/v1/shop/categories/masrafi?page=1&sort=name')
        ->assertOk()
        ->assertHeader('X-Shop-Cache', 'HIT');
});

it('shows a changed product right away because a save bumps the cache version', function (): void {
    $this->getJson('/api/v1/shop/home')->assertOk();

    $this->product->update(['name' => 'سرنگ دو']);

    $response = $this->getJson('/api/v1/shop/home')->assertOk();

    expect($response->headers->get('X-Shop-Cache'))->toBe('MISS')
        ->and(collect($response->json('data.newest'))->pluck('name')->all())->toContain('سرنگ دو');
});

it('never mixes prices of two customer groups', function (): void {
    $default = CustomerGroup::query()->where('is_default', true)->firstOrFail();
    $other = CustomerGroup::factory()->create(['name' => 'ویژه']);

    $a = Customer::factory()->inGroup($default)->create();
    $b = Customer::factory()->inGroup($other)->create();

    Sanctum::actingAs($a->user);
    $this->getJson('/api/v1/shop/home')->assertOk()->assertHeader('X-Shop-Cache', 'MISS');

    // گروه دیگر نباید پاسخ گروه اول را بگیرد.
    $this->app['auth']->forgetGuards();
    Sanctum::actingAs($b->user);
    $this->getJson('/api/v1/shop/home')->assertOk()->assertHeader('X-Shop-Cache', 'MISS');
});

it('does not cache the product page for a logged in customer', function (): void {
    $customer = Customer::factory()->create();

    // مهمان کش را پر می‌کند...
    $this->getJson('/api/v1/shop/products/'.rawurlencode($this->product->slug))->assertOk();

    // ...ولی مشتری وارد‌شده (سقف خرید و علاقه‌مندی شخصی دارد) از آن نمی‌خواند.
    $this->app['auth']->forgetGuards();
    Sanctum::actingAs($customer->user);
    $this->getJson('/api/v1/shop/products/'.rawurlencode($this->product->slug))
        ->assertOk()
        ->assertHeader('X-Shop-Cache', 'BYPASS');
});

it('does not cache missing pages', function (): void {
    $this->getJson('/api/v1/shop/products/no-such-product')->assertNotFound();
    $this->getJson('/api/v1/shop/products/no-such-product')->assertNotFound();
});

it('is off when disabled in config', function (): void {
    config(['shop.response_cache.enabled' => false]);

    $response = $this->getJson('/api/v1/shop/home')->assertOk();

    expect($response->headers->has('X-Shop-Cache'))->toBeFalse();
});
