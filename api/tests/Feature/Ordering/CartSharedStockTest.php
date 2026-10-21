<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\CartContents;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * موجودیِ مشترک بین ردیف‌های سبد.
 *
 * محصولی که هم تکی در سبد است و هم جزء پکیج، هر ردیف جدا «موجود» است ولی
 * جمعشان نه. سبد باید همین را بگوید، نه اینکه ثبت سفارش با «این کالا موجود
 * نیست» رد شود.
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $owner = Owner::factory()->core(100)->create();

    $stocked = function (int $qty) use ($owner): Product {
        $product = Product::factory()->create([
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
        ]);
        StockLot::factory()->of($product)->ownedBy($owner)->holding($qty)->create();

        return $product;
    };

    // ۶ پالس، پکیج = ۲ پالس + ۱ نوار
    $this->pulse = $stocked(6);
    $strip = $stocked(100);

    $this->package = Package::factory()->create(['status' => ProductStatus::Active]);
    $this->package->items()->create(['product_id' => $this->pulse->id, 'qty' => 2]);
    $this->package->items()->create(['product_id' => $strip->id, 'qty' => 1]);

    $this->customer = Customer::factory()->create();
    $this->cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);

    $this->fill = function (int $singles, int $packages): array {
        $this->cart->items()->delete();
        CartItem::query()->create(['cart_id' => $this->cart->id, 'item_type' => 'product', 'item_id' => $this->pulse->id, 'qty' => $singles]);
        CartItem::query()->create(['cart_id' => $this->cart->id, 'item_type' => 'package', 'item_id' => $this->package->id, 'qty' => $packages]);

        return app(CartContents::class)->lines($this->cart->fresh(), $this->customer);
    };
});

it('flags a product shared by single lines and packages when together they exceed stock', function (): void {
    // ۶ تکی + ۳ پکیج × ۲ = ۱۲ از ۶
    $lines = ($this->fill)(6, 3);

    expect($lines[0]->problem)->toContain('برای کل سبد کافی نیست')
        ->and($lines[1]->problem)->toContain('برای کل سبد کافی نیست');
});

it('accepts the same products when together they fit', function (): void {
    // ۲ تکی + ۲ پکیج × ۲ = ۶ از ۶
    $lines = ($this->fill)(2, 2);

    expect($lines[0]->problem)->toBeNull()
        ->and($lines[1]->problem)->toBeNull();
});
