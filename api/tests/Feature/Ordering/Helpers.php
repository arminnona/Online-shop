<?php

declare(strict_types=1);

namespace Tests\Feature\Ordering;

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\PlaceOrder;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;

/**
 * یک سفارش آماده، برای تست‌هایی که موضوعشان **ثبت** سفارش نیست.
 *
 * مراحل، پرداخت و معوق همه به یک سفارش موجود نیاز دارند و ساختنش در
 * هر فایل، ده خط تکراری بود. اعدادش ثابت‌اند تا تست‌ها بتوانند رویشان
 * ادعا بزنند:
 *
 *   • ۵ عدد از کالایی به قیمت ۲,۰۰۰,۰۰۰ ریال ⟵ جمع ۱۰,۰۰۰,۰۰۰
 *   • یک دسته با ۲۰ عدد موجودی و قیمت خرید ۱,۰۰۰,۰۰۰
 *   • مالک **اصلی** با سهم ۱۰۰٪ و مشتری با درصد اعتبار ۵٪ و سقف
 *     ۱۰,۰۰۰ ریال، پس سفارش اعتبار «در انتظار» می‌سازد
 *
 * @return array{order: Order, lot: StockLot, product: Product, customer: Customer, owner: Owner}
 */
function placeTestOrder(): array
{
    $customer = Customer::factory()->create(['credit_rate_bp' => 500]);

    $product = Product::factory()->create([
        'name' => 'کالای آزمون سفارش',
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 2_000_000,
        'status' => ProductStatus::Active,
        'credit_cap_per_unit_rial' => 10_000,
    ]);

    $owner = Owner::factory()->core(100)->create();

    $lot = StockLot::factory()->of($product)->ownedBy($owner)
        ->holding(20)->create(['unit_cost_rial' => 1_000_000]);

    $cart = Cart::query()->create([
        'customer_id' => $customer->id,
        'last_activity_at' => now(),
    ]);

    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $product->id,
        'qty' => 5,
    ]);

    $order = app(PlaceOrder::class)($cart, $customer);

    return [
        'order' => $order,
        'lot' => $lot,
        'product' => $product,
        'customer' => $customer,
        'owner' => $owner,
    ];
}
