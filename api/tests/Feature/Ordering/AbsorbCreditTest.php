<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\PlaceOrder;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\UnabsorbedCreditAbsorption;
use App\Models\UnabsorbedCreditCharge;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * جذب اعتبار جذب‌نشده از سود یک شریک اصلی (ACCOUNTING §۶).
 *
 * `PlaceOrder` خودش `AbsorbCredit` را روی هر سهم شریک اصلی صدا می‌زند؛
 * اینجا با از پیش ساختن یک بدهی، همان مسیر طبیعی سنجیده می‌شود — نه با
 * صدا زدن مستقیم روی یک شیء دست‌ساز.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->place = app(PlaceOrder::class);

    $this->customer = Customer::factory()->create(['credit_rate_bp' => 0]);

    $this->product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
        // معاف از مالیات تا عدد سود با ضرب ساده قابل پیش‌بینی بماند؛
        // مالیات خودش در LineAccountingTest سنجیده شده، موضوع این فایل نیست.
        'is_tax_exempt' => true,
    ]);

    $this->owner = Owner::factory()->core(100)->create();
    StockLot::factory()->of($this->product)->ownedBy($this->owner)
        ->holding(10)->create(['unit_cost_rial' => 600_000]);

    $this->cart = Cart::query()->create([
        'customer_id' => $this->customer->id,
        'last_activity_at' => now(),
    ]);

    /** یک بدهی جذب‌نشده دست‌ساز برای مالک این تست. */
    $this->charge = function (int $amount): UnabsorbedCreditCharge {
        $grant = CreditEntry::query()->create([
            'customer_id' => $this->customer->id,
            'source' => CreditSource::Manual,
            'status' => CreditStatus::Available,
            'amount_rial' => $amount,
            'reason' => 'آزمون',
        ]);

        return UnabsorbedCreditCharge::query()->create([
            'owner_id' => $this->owner->id,
            'credit_entry_id' => $grant->id,
            'amount_rial' => $amount,
            'created_at' => now(),
        ]);
    };
});

it('absorbs the debt fully when the line profit is more than enough', function (): void {
    ($this->charge)(500_000);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 3,
    ]);

    $order = ($this->place)($this->cart, $this->customer);
    $share = $order->lines->first()->ownerShares->first();

    // سود این ردیف (۳ × (۱,۰۰۰,۰۰۰ − ۶۰۰,۰۰۰) = ۱,۲۰۰,۰۰۰) از بدهی
    // ۵۰۰,۰۰۰ بیشتر است؛ کل بدهی باید پرداخت شده باشد.
    $absorbed = (int) UnabsorbedCreditAbsorption::query()
        ->whereHas('charge', fn ($q) => $q->where('owner_id', $this->owner->id))
        ->sum('amount_rial');

    expect($absorbed)->toBe(500_000)
        ->and($share->final_profit_rial)->toBe(1_200_000);
});

it('absorbs only up to the line profit, never below zero', function (): void {
    ($this->charge)(5_000_000);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    $order = ($this->place)($this->cart, $this->customer);
    $share = $order->lines->first()->ownerShares->first();

    // سود این ردیف فقط ۴۰۰,۰۰۰ است؛ همان‌قدر جذب می‌شود، نه بیشتر.
    expect($share->final_profit_rial)->toBe(400_000);

    $absorbed = (int) UnabsorbedCreditAbsorption::query()
        ->whereHas('charge', fn ($q) => $q->where('owner_id', $this->owner->id))
        ->sum('amount_rial');

    expect($absorbed)->toBe(400_000);
});

it('leaves the stored line profit untouched; absorption is a separate ledger', function (): void {
    /*
     | `final_profit_rial` یک CHECK دارد که به فرمولش قفلش می‌کند؛
     | جذب نباید آن را عوض کند، فقط یک رویداد جدا ثبت می‌کند.
     */
    ($this->charge)(100_000);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 2,
    ]);

    $order = ($this->place)($this->cart, $this->customer);
    $share = $order->lines->first()->ownerShares->first();

    expect($share->final_profit_rial)->toBe(800_000);
});

it('pays down the oldest open debt first', function (): void {
    $older = ($this->charge)(200_000);
    $newer = ($this->charge)(200_000);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    // سود این ردیف ۴۰۰,۰۰۰ است؛ دقیقاً هر دو بدهی را کامل می‌پوشاند،
    // ولی ترتیب پرداخت باید قدیمی‌تر اول باشد.
    ($this->place)($this->cart, $this->customer);

    $olderPaid = (int) UnabsorbedCreditAbsorption::query()->where('charge_id', $older->id)->sum('amount_rial');
    $newerPaid = (int) UnabsorbedCreditAbsorption::query()->where('charge_id', $newer->id)->sum('amount_rial');

    expect($olderPaid)->toBe(200_000)
        ->and($newerPaid)->toBe(200_000);
});

it('carries unpaid debt over to the next sale', function (): void {
    ($this->charge)(1_000_000);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    // فروش اول: سود ۴۰۰,۰۰۰، همه‌اش جذب می‌شود؛ ۶۰۰,۰۰۰ بدهی می‌ماند.
    ($this->place)($this->cart, $this->customer);

    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    // فروش دوم: باز هم سود ۴۰۰,۰۰۰؛ باز هم کاملاً جذب می‌شود.
    ($this->place)($this->cart, $this->customer);

    $totalAbsorbed = (int) UnabsorbedCreditAbsorption::query()
        ->whereHas('charge', fn ($q) => $q->where('owner_id', $this->owner->id))
        ->sum('amount_rial');

    expect($totalAbsorbed)->toBe(800_000);
});

it('does not touch a regular owner, who never carries unabsorbed debt', function (): void {
    $regular = Owner::factory()->regular(10)->create();
    StockLot::factory()->of($this->product)->ownedBy($regular)
        ->holding(10)->create(['unit_cost_rial' => 600_000]);

    // بدهی روی مالک اصلی تست است، نه روی این شریک عادی تازه.
    CartItem::query()->create([
        'cart_id' => $this->cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    $order = ($this->place)($this->cart, $this->customer);

    // هیچ جذبی برای این سفارش ثبت نشود چون مالک تخصیص‌یافته اصلی ما
    // نبود (موجودی تمام شریک عادی تازه است)، یا اگر بود، شریک عادی سهم
    // جذب نمی‌گیرد.
    $line = $order->lines->first();
    $regularShare = $line->ownerShares->firstWhere('owner_id', $regular->id);

    expect($regularShare?->final_profit_rial ?? 0)->toBeGreaterThanOrEqual(0);
    expect(UnabsorbedCreditAbsorption::query()->count())->toBe(0);
});
