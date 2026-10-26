<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\deliveryAddressId;

/**
 * صفحه پرداخت و ثبت سفارش، از دید API.
 *
 * @see docs/SPEC.md بخش ۱ و ۱۲
 */
beforeEach(function (): void {
    $this->withCredentials();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->customer = Customer::factory()->create();

    $this->product = Product::factory()->create([
        'name' => 'نوار تست قند خون',
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
    ]);

    StockLot::factory()->of($this->product)
        ->ownedBy(Owner::factory()->core(100)->create())
        ->holding(100)->create(['unit_cost_rial' => 500_000]);

    $this->fillCart = function (int $qty = 2): Cart {
        $cart = Cart::query()->firstOrCreate(
            ['customer_id' => $this->customer->id],
            ['last_activity_at' => now()],
        );

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'item_type' => 'product',
            'item_id' => $this->product->id,
            'qty' => $qty,
        ]);

        return $cart;
    };
});

it('keeps checkout behind the login', function (): void {
    // مهمان سبد دارد، ولی برای نهایی کردن خرید باید وارد شود.
    $this->getJson('/api/v1/shop/checkout')->assertUnauthorized();
    $this->postJson('/api/v1/shop/checkout')->assertUnauthorized();
});

it('shows the totals, addresses and the group payment rules', function (): void {
    ($this->fillCart)();

    Address::query()->create([
        'customer_id' => $this->customer->id,
        'province' => 'تهران', 'city' => 'تهران',
        'address' => 'خیابان ولیعصر', 'is_default' => true,
    ]);

    $response = $this->actingAs($this->customer->user)->getJson('/api/v1/shop/checkout');

    $response->assertOk();

    expect($response->json('data.totals.total_rial'))->toBe(2_000_000)
        ->and($response->json('data.addresses'))->toHaveCount(1)
        ->and($response->json('data.group.payment_deadline_hours'))->toBe(72)
        // گروه عمومی به‌صورت پیش‌فرض اجازه چک ندارد.
        ->and($response->json('data.group.allow_cheque'))->toBeFalse();
});

it('warns about a blocked line before the button is pressed', function (): void {
    ($this->fillCart)(500);

    $response = $this->actingAs($this->customer->user)->getJson('/api/v1/shop/checkout');

    expect($response->json('data.blocked_lines'))->toHaveCount(1)
        ->and($response->json('data.blocked_lines.0.problem'))->toContain('100');
});

it('places the order and returns its number', function (): void {
    ($this->fillCart)(3);

    $response = $this->actingAs($this->customer->user)->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)]);

    $response->assertCreated();

    expect($response->json('data.order.number'))->toMatch('/^\d{8}-[A-Z2-9]{5}$/')
        ->and($response->json('data.order.total_rial'))->toBe(3_000_000)
        ->and($response->json('data.order.stage'))->toBe('awaiting_payment')
        ->and(Order::query()->count())->toBe(1);
});

it('refuses an address that belongs to someone else', function (): void {
    /*
     | بدون این بررسی، شناسه دلخواه آدرس غریبه را روی سفارش کپی می‌کرد
     | — و آن کپی در فاکتور می‌نشست.
     */
    ($this->fillCart)();

    $stranger = Customer::factory()->create();
    $theirs = Address::query()->create([
        'customer_id' => $stranger->id,
        'province' => 'فارس', 'city' => 'شیراز', 'address' => 'جایی',
    ]);

    $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['address_id' => $theirs->id])
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

it('refuses an order from an account with no buying profile', function (): void {
    // کارمند پروفایل خرید ندارد؛ پیام روشن بهتر از خطای ۵۰۰ است.
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->postJson('/api/v1/shop/checkout')
        ->assertForbidden();
});

it('refuses to place an order from an empty cart', function (): void {
    $response = $this->actingAs($this->customer->user)->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)]);

    expect($response)->toBeApiError('CART_EMPTY', 422);
});

it('keeps the customer note on the order', function (): void {
    ($this->fillCart)();

    $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['note' => 'لطفاً صبح تحویل دهید', 'address_id' => deliveryAddressId($this->customer)])
        ->assertCreated();

    expect(Order::query()->value('customer_note'))->toBe('لطفاً صبح تحویل دهید');
});

it('requires a name at checkout for a nameless account', function (): void {
    $this->customer->user->forceFill(['name' => null])->save();
    ($this->fillCart)();

    $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_name');

    expect(Order::query()->count())->toBe(0);
});

it('saves the checkout name on the account and the order', function (): void {
    $this->customer->user->forceFill(['name' => null])->save();
    ($this->fillCart)();

    $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['customer_name' => 'علی رضایی', 'address_id' => deliveryAddressId($this->customer)])
        ->assertCreated();

    expect($this->customer->user->fresh()->name)->toBe('علی رضایی')
        ->and(Order::query()->value('ship_to_name'))->toBe('علی رضایی');
});
