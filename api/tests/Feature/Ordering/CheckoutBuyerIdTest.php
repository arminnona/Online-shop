<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\IranId;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\deliveryAddressId;

/**
 * کد ملی یا کد اقتصادی خریدار هنگام ثبت سفارش: اجباری است و روی فاکتور می‌آید.
 * اگر قبلاً در حساب ثبت شده باشد دوباره خواسته نمی‌شود.
 */
beforeEach(function (): void {
    $this->withCredentials();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    // مشتری بدون کد: فرم باید آن را بخواهد.
    $this->customer = Customer::factory()->create(['national_id' => null]);

    $product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
    ]);

    StockLot::factory()->of($product)
        ->ownedBy(Owner::factory()->core(100)->create())
        ->holding(100)->create(['unit_cost_rial' => 500_000]);

    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    CartItem::query()->create(['cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $product->id, 'qty' => 2]);

    $this->place = fn (array $body = []) => $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer), ...$body]);
});

it('knows valid national and economic codes', function (): void {
    expect(IranId::isNationalCode('0499370899'))->toBeTrue()
        ->and(IranId::isNationalCode('0499370890'))->toBeFalse()
        ->and(IranId::isNationalCode('1111111111'))->toBeFalse()
        ->and(IranId::isNationalCode('123'))->toBeFalse()
        ->and(IranId::isEconomicCode('411111111111'))->toBeTrue()
        ->and(IranId::isEconomicCode('4111'))->toBeFalse();
});

it('tells the checkout page that the code is required when none is on file', function (): void {
    $this->actingAs($this->customer->user)->getJson('/api/v1/shop/checkout')
        ->assertOk()
        ->assertJsonPath('data.buyer_id.required', true);
});

it('refuses an order without a national or economic code', function (): void {
    ($this->place)()->assertUnprocessable()->assertJsonValidationErrors(['buyer_id', 'buyer_id_type']);

    expect(Order::query()->count())->toBe(0);
});

it('refuses a bad national code and a bad economic code', function (): void {
    ($this->place)(['buyer_id_type' => 'national', 'buyer_id' => '0499370890'])->assertUnprocessable();
    ($this->place)(['buyer_id_type' => 'economic', 'buyer_id' => '123'])->assertUnprocessable();

    expect(Order::query()->count())->toBe(0);
});

it('saves a national code (persian digits accepted) on the customer and orders', function (): void {
    ($this->place)(['buyer_id_type' => 'national', 'buyer_id' => '۰۴۹۹۳۷۰۸۹۹'])->assertCreated();

    expect($this->customer->fresh()->national_id)->toBe('0499370899')
        ->and($this->customer->fresh()->economic_code)->toBeNull()
        ->and(Order::query()->count())->toBe(1);
});

it('saves an economic code', function (): void {
    ($this->place)(['buyer_id_type' => 'economic', 'buyer_id' => '411111111111'])->assertCreated();

    expect($this->customer->fresh()->economic_code)->toBe('411111111111');
});

it('does not ask again once a code is on file', function (): void {
    $this->customer->update(['economic_code' => '411111111111']);

    $this->actingAs($this->customer->user)->getJson('/api/v1/shop/checkout')
        ->assertJsonPath('data.buyer_id.required', false);

    ($this->place)()->assertCreated();
});
