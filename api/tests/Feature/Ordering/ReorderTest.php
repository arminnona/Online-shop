<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * سفارش مجدد: اقلام سفارش قبلی دوباره در سبد می‌نشیند.
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();
    $this->order = $placed['order'];
    $this->customer = $placed['customer'];
    $this->product = $placed['product'];
});

it('puts the lines of a previous order back in the cart', function (): void {
    expect(Cart::query()->where('customer_id', $this->customer->id)->first()->items)->toHaveCount(0);

    $response = $this->actingAs($this->customer->user)
        ->postJson("/api/v1/account/orders/{$this->order->id}/reorder")
        ->assertOk();

    expect($response->json('data.added'))->toBe(1)
        ->and($response->json('data.skipped'))->toBe([]);

    $item = CartItem::query()->firstOrFail();

    expect($item->item_id)->toBe($this->product->id)
        ->and($item->qty)->toBe(5);
});

it('adds to what is already in the cart', function (): void {
    $this->actingAs($this->customer->user)->postJson("/api/v1/account/orders/{$this->order->id}/reorder")->assertOk();
    $this->actingAs($this->customer->user)->postJson("/api/v1/account/orders/{$this->order->id}/reorder")->assertOk();

    expect(CartItem::query()->count())->toBe(1)
        ->and(CartItem::query()->first()->qty)->toBe(10);
});

it('skips what is no longer sold and says why', function (): void {
    $this->product->update(['status' => ProductStatus::Archived]);

    $response = $this->actingAs($this->customer->user)
        ->postJson("/api/v1/account/orders/{$this->order->id}/reorder")
        ->assertOk();

    expect($response->json('data.added'))->toBe(0)
        ->and($response->json('data.skipped.0.name'))->toBe($this->order->lines->first()->item_name)
        ->and($response->json('data.skipped.0.reason'))->not->toBe('')
        ->and(CartItem::query()->count())->toBe(0);
});

it('will not reorder another customers order', function (): void {
    $stranger = Customer::factory()->create();

    $this->actingAs($stranger->user)
        ->postJson("/api/v1/account/orders/{$this->order->id}/reorder")
        ->assertUnprocessable();

    expect(Order::query()->count())->toBe(1)
        ->and(CartItem::query()->count())->toBe(0);
});

it('keeps reorder behind the login', function (): void {
    $this->postJson("/api/v1/account/orders/{$this->order->id}/reorder")->assertUnauthorized();
});
