<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\CartSession;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\deliveryAddressId;
use function Tests\Feature\Ordering\placeTestOrder;

beforeEach(function (): void {
    $this->withCredentials();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->customer = Customer::factory()->create();

    $this->product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
    ]);

    StockLot::factory()->of($this->product)
        ->ownedBy(Owner::factory()->core(100)->create())
        ->holding(100)->create(['unit_cost_rial' => 500_000]);

    $this->cart = Cart::query()->create([
        'customer_id' => $this->customer->id,
        'last_activity_at' => now(),
    ]);
});

it('returns the same order for a repeated Idempotency-Key', function (): void {
    CartItem::query()->create([
        'cart_id' => $this->cart->id, 'item_type' => 'product',
        'item_id' => $this->product->id, 'qty' => 2,
    ]);

    $first = $this->actingAs($this->customer->user)
        ->withHeader('Idempotency-Key', 'abc-123')
        ->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])
        ->assertCreated();

    $second = $this->actingAs($this->customer->user)
        ->withHeader('Idempotency-Key', 'abc-123')
        ->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])
        ->assertOk();

    expect($second->json('data.order.id'))->toBe($first->json('data.order.id'))
        ->and(Order::query()->count())->toBe(1);
});

it('sums quantities across cart rows before checking the per-order limit', function (): void {
    $this->product->purchaseLimits()->create([
        'group_id' => $this->customer->group_id,
        'max_per_order' => 5,
    ]);

    $unitId = Unit::query()->value('id');

    // دو ردیف جدا (با واحد و بدون واحد)، هرکدام ۳ → جمع ۶ > ۵.
    CartItem::query()->create([
        'cart_id' => $this->cart->id, 'item_type' => 'product',
        'item_id' => $this->product->id, 'qty' => 3,
    ]);
    CartItem::query()->create([
        'cart_id' => $this->cart->id, 'item_type' => 'product',
        'item_id' => $this->product->id, 'qty' => 3, 'unit_id' => $unitId,
    ]);

    $this->actingAs($this->customer->user)
        ->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])
        ->assertUnprocessable();
});

it('merges null-unit rows into one row when adding to the cart', function (): void {
    $session = app(CartSession::class);

    $session->addItem($this->cart, 'product', $this->product->id, null, 2);
    $session->addItem($this->cart, 'product', $this->product->id, null, 3);

    expect(CartItem::query()->where('cart_id', $this->cart->id)->count())->toBe(1)
        ->and((int) CartItem::query()->where('cart_id', $this->cart->id)->value('qty'))->toBe(5);

    $session->addItem($this->cart, 'product', $this->product->id, null, 999999);

    expect((int) CartItem::query()->where('cart_id', $this->cart->id)->value('qty'))->toBe(999999);
});

it('returns the order to awaiting payment when the last pending payment is rejected', function (): void {
    ['order' => $order] = placeTestOrder();

    $payment = app(RecordPayment::class)($order, PaymentMethod::CardTransfer, [
        'amount_rial' => $order->total_rial, 'card_last4' => '1234',
    ]);

    expect($order->fresh()->stage)->toBe(OrderStage::PaymentReview);

    app(ReviewPayment::class)->reject($payment, 'فیش ناخوانا');

    expect($order->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});
