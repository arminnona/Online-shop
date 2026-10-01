<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderMonthlyTally;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Pricing\CheckPurchaseLimits;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\ErrorCode;
use App\Support\JalaliMonth;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * سقف ماهانه، روی خرید **واقعی**.
 *
 * قاعده‌اش از بخش «قیمت و سقف» کامل نوشته و تست شده بود، ولی سابقه خرید
 * همیشه صفر برمی‌گشت چون جدول سفارش نبود (تصمیم ۵۹). این فایل همان
 * درزِ بسته‌شده را می‌سنجد.
 *
 * @see docs/SPEC.md بخش ۸ — docs/DECISIONS.md تصمیم ۵۸ و ۵۹
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->tally = app(OrderMonthlyTally::class);
    $this->limits = app(CheckPurchaseLimits::class);
    $this->place = app(PlaceOrder::class);

    $this->customer = Customer::factory()->create();

    $this->product = Product::factory()->create([
        'name' => 'کالای سقف‌دار',
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 500_000,
        'status' => ProductStatus::Active,
    ]);

    StockLot::factory()->of($this->product)
        ->ownedBy(Owner::factory()->core(100)->create())
        ->holding(1000)->create(['unit_cost_rial' => 200_000]);

    // سقف ماهانه ۱۰ عدد برای گروه این مشتری.
    $this->product->purchaseLimits()->create([
        'group_id' => $this->customer->group_id,
        'max_per_month' => 10,
    ]);

    $this->buy = function (int $qty, ?Customer $customer = null): void {
        $customer ??= $this->customer;

        $cart = Cart::query()->firstOrCreate(
            ['customer_id' => $customer->id],
            ['last_activity_at' => now()],
        );
        $cart->items()->delete();

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'item_type' => 'product',
            'item_id' => $this->product->id,
            'qty' => $qty,
        ]);

        ($this->place)($cart->fresh(), $customer);
    };
});

it('counts nothing before the first order', function (): void {
    expect($this->tally->quantityFor(
        $this->product,
        $this->customer->id,
        JalaliMonth::containing(),
    ))->toBe(0);
});

it('counts what the customer actually bought this month', function (): void {
    ($this->buy)(4);

    expect($this->tally->quantityFor(
        $this->product,
        $this->customer->id,
        JalaliMonth::containing(),
    ))->toBe(4);
});

it('stops the next order once the monthly cap is used up', function (): void {
    ($this->buy)(7);

    // ۷ خریده و سقف ۱۰ است، پس ۳ باقی مانده.
    try {
        ($this->buy)(5);
        $this->fail('خرید بیش از سقف ماهانه باید رد شود.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::ITEM_NOT_PURCHASABLE)
            // پیام خطا باید عدد باقیمانده را بگوید.
            ->and($exception->getMessage())->toContain('3');
    }

    // و همان ۳ عدد قابل خرید است.
    ($this->buy)(3);

    expect($this->tally->quantityFor(
        $this->product,
        $this->customer->id,
        JalaliMonth::containing(),
    ))->toBe(10);
});

it('forgets a cancelled order', function (): void {
    /*
     | مشتری آن کالا را نگرفته است، پس سهمیه‌اش نباید سوخته باشد.
     */
    ($this->buy)(10);

    $order = $this->customer->orders()->firstOrFail();

    app(AdvanceStage::class)(
        $order,
        OrderStage::Cancelled,
        note: 'مشتری منصرف شد',
    );

    expect($this->tally->quantityFor(
        $this->product,
        $this->customer->id,
        JalaliMonth::containing(),
    ))->toBe(0);

    // و سهمیه آزاد شده است.
    ($this->buy)(10);
});

it('still counts an order that has not been paid for', function (): void {
    // موجودی برایش رزرو شده و سهمیه هم همان‌جا مصرف شده است.
    ($this->buy)(6);

    $order = $this->customer->orders()->firstOrFail();

    expect($order->stage)->toBe(OrderStage::AwaitingPayment)
        ->and($this->tally->quantityFor(
            $this->product,
            $this->customer->id,
            JalaliMonth::containing(),
        ))->toBe(6);
});

it('keeps one customer quota away from another', function (): void {
    $other = Customer::factory()->create();

    ($this->buy)(10);
    ($this->buy)(10, $other);

    expect($this->tally->quantityFor($this->product, $other->id, JalaliMonth::containing()))
        ->toBe(10);
});

it('counts the base quantity, not the chosen sales unit', function (): void {
    /*
     | سقف ماهانه عددی از جنس «۳۶ عدد» است، نه «۳ جعبه». شمردن واحد
     | انتخابی یعنی مشتری با خرید جعبه‌ای، دوازده برابر سقف بخرد.
     */
    $box = Unit::query()->where('name', 'جعبه')->firstOrFail();
    ProductUnit::query()->create([
        'product_id' => $this->product->id,
        'unit_id' => $box->id,
        'factor' => 4,
    ]);

    $cart = Cart::query()->create([
        'customer_id' => $this->customer->id,
        'last_activity_at' => now(),
    ]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'unit_id' => $box->id,
        'qty' => 2,
    ]);

    ($this->place)($cart, $this->customer);

    // ۲ جعبه × ۴ = ۸ عدد
    expect($this->tally->quantityFor(
        $this->product,
        $this->customer->id,
        JalaliMonth::containing(),
    ))->toBe(8);
});

it('ignores an order from another month', function (): void {
    ($this->buy)(10);

    $month = JalaliMonth::containing();

    // سفارش را به ماه قبل می‌بریم.
    $this->customer->orders()->update([
        'placed_at' => $month->startsAt->subDay(),
    ]);

    expect($this->tally->quantityFor($this->product, $this->customer->id, $month))
        ->toBe(0);

    // و خرید تازه در این ماه بی‌مشکل است.
    ($this->buy)(10);
});

it('reports the remaining allowance for the customer', function (): void {
    ($this->buy)(4);

    expect($this->limits->remainingFor(
        $this->product,
        $this->customer->group_id,
        $this->customer->id,
    ))->toBe(6);
});
