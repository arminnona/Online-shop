<?php

declare(strict_types=1);

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * مال مشتری دیگر همان پاسخ «نبودن» را می‌گیرد (۴۰۴)، نه ۴۲۲؛ وگرنه از فرق دو
 * پاسخ معلوم می‌شد آن شناسه وجود دارد (OPEN_ISSUES S2).
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();
    $this->order = $placed['order'];
    $this->product = $placed['product'];

    Sanctum::actingAs(Customer::factory()->create()->user);
});

it('answers 404 for another customer\'s order, invoice and reorder', function (): void {
    $this->getJson("/api/v1/account/orders/{$this->order->id}")->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    $this->getJson("/api/v1/account/orders/{$this->order->id}/invoice")->assertNotFound();
    $this->postJson("/api/v1/account/orders/{$this->order->id}/reorder")->assertNotFound();
});

it('answers 404 for another customer\'s cart line', function (): void {
    $cart = Cart::query()->where('customer_id', $this->order->customer_id)->firstOrFail();
    $item = CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    $this->putJson("/api/v1/shop/cart/items/{$item->id}", ['qty' => 3])->assertNotFound();
    $this->deleteJson("/api/v1/shop/cart/items/{$item->id}")->assertNotFound();

    expect($item->fresh()->qty)->toBe(1);
});
