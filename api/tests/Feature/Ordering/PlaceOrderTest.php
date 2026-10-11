<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\payTestOrderInFull;

/**
 * ثبت سفارش: نسخه ثابت، رزرو، و حساب شرکا و اعتبار.
 *
 * @see docs/SPEC.md بخش ۱۲ — docs/ACCOUNTING.md بخش ۳ تا ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->place = app(PlaceOrder::class);

    $this->unit = Unit::query()->firstOrFail();
    $this->customer = Customer::factory()->create(['credit_rate_bp' => 0]);

    $this->product = Product::factory()->create([
        'name' => 'نوار تست قند خون',
        'unit_id' => $this->unit->id,
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
        'is_tax_exempt' => false,
    ]);

    $this->cart = Cart::query()->create([
        'customer_id' => $this->customer->id,
        'last_activity_at' => now(),
    ]);

    $this->addToCart = function (Product|Package $item, int $qty): CartItem {
        return CartItem::query()->create([
            'cart_id' => $this->cart->id,
            'item_type' => $item->getMorphClass(),
            'item_id' => $item->id,
            'qty' => $qty,
        ]);
    };

    $this->stockFor = function (Product $product, Owner $owner, int $qty, int $cost): StockLot {
        return StockLot::factory()->of($product)->ownedBy($owner)
            ->holding($qty)->create(['unit_cost_rial' => $cost]);
    };
});

it('places an order and freezes the price onto the line', function (): void {
    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 600_000);
    ($this->addToCart)($this->product, 3);

    $order = ($this->place)($this->cart, $this->customer);

    expect($order->stage)->toBe(OrderStage::AwaitingPayment)
        ->and($order->items_gross_rial)->toBe(3_000_000)
        ->and($order->number)->toMatch('/^\d{8}-[A-Z2-9]{5}$/');

    $line = $order->lines->first();

    // نام کالا کپی شده است، نه ارجاع: نام می‌تواند عوض شود.
    expect($line->item_name)->toBe('نوار تست قند خون')
        ->and($line->unit_price_rial)->toBe(1_000_000)
        ->and($line->gross_rial)->toBe(3_000_000);

    // تغییر بعدی قیمت کالا نباید ردیف سفارش را عوض کند.
    $this->product->update(['base_price_rial' => 9_000_000]);

    expect($line->fresh()->unit_price_rial)->toBe(1_000_000);
});

it('empties the cart but keeps it for the next order', function (): void {
    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 600_000);
    ($this->addToCart)($this->product, 1);

    ($this->place)($this->cart, $this->customer);

    expect($this->cart->fresh()->items()->count())->toBe(0)
        ->and(Cart::query()->whereKey($this->cart->id)->exists())->toBeTrue();
});

it('reserves the stock instead of removing it', function (): void {
    $owner = Owner::factory()->core(100)->create();
    $lot = ($this->stockFor)($this->product, $owner, 50, 600_000);
    ($this->addToCart)($this->product, 4);

    ($this->place)($this->cart, $this->customer);

    $lot->refresh();

    // کالا هنوز در انبار است تا لحظه ارسال.
    expect($lot->qty_on_hand)->toBe(50)
        ->and($lot->qty_reserved)->toBe(4);
});

it('records which lot and owner every unit came from', function (): void {
    // دفتر مالکیت SPEC بخش ۱۱.
    $a = Owner::factory()->core(60)->create(['sort' => 1]);
    $b = Owner::factory()->core(40)->create(['sort' => 2]);

    ($this->stockFor)($this->product, $a, 10, 600_000);
    ($this->stockFor)($this->product, $b, 10, 700_000);

    ($this->addToCart)($this->product, 6);

    $order = ($this->place)($this->cart, $this->customer);

    $allocations = OrderAllocation::query()->get();

    expect($allocations)->toHaveCount(2)
        // مساوی با چرخش: ۳ و ۳
        ->and((int) $allocations->sum('qty'))->toBe(6)
        ->and($allocations->pluck('qty')->all())->toBe([3, 3])
        // قیمت خرید هر دسته کپی شده است
        ->and($allocations->pluck('unit_cost_rial')->all())->toBe([600_000, 700_000]);

    expect($order->lines->first()->ownerShares)->toHaveCount(2);
});

it('writes the profit and commission of each partner', function (): void {
    // ۱۰ عدد به ۱,۰۰۰,۰۰۰ با مالیات ۱۰٪ → net = ۹,۰۹۰,۹۰۹
    app(Settings::class)->set('tax.vat_rate_bp', 1000);

    $regular = Owner::factory()->regular(20)->create();
    ($this->stockFor)($this->product, $regular, 20, 500_000);
    ($this->addToCart)($this->product, 10);

    $order = ($this->place)($this->cart, $this->customer);

    $share = $order->lines->first()->ownerShares->first();

    expect($share->net_rial)->toBe(9_090_909)
        ->and($share->cost_rial)->toBe(5_000_000)
        ->and($share->profit_rial)->toBe(4_090_909)
        // شریک عادی ۲۰٪ از سودش کارمزد می‌دهد
        ->and($share->commission_paid_rial)->toBe(818_181)
        ->and($share->final_profit_rial)->toBe(3_272_728);
});

it('earns the customer credit and parks it as pending', function (): void {
    $this->customer->update(['credit_rate_bp' => 500]);
    $this->product->update(['credit_cap_per_unit_rial' => 20_000]);

    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 4);

    $order = ($this->place)($this->cart, $this->customer);

    // سقف ۲۰,۰۰۰ × ۴ = ۸۰,۰۰۰ و ۵٪ از net هم بیشتر از آن است.
    expect($order->earned_credit_rial)->toBe(80_000);

    // هنگام ثبت اعتباری ساخته نمی‌شود؛ با پرداخت کامل سفارش ساخته می‌شود.
    expect(CreditEntry::query()->count())->toBe(0);

    payTestOrderInFull($order);

    $entry = CreditEntry::query()->firstOrFail();

    // تا سفارش بسته نشود، قابل خرج نیست.
    expect($entry->status)->toBe(CreditStatus::Pending)
        ->and($entry->amount_rial)->toBe(80_000)
        ->and($entry->order_line_id)->toBe($order->lines->first()->id);
});

it('earns nothing when the item has no credit cap', function (): void {
    $this->customer->update(['credit_rate_bp' => 500]);

    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 4);

    $order = ($this->place)($this->cart, $this->customer);

    expect($order->earned_credit_rial)->toBe(0)
        ->and(CreditEntry::query()->count())->toBe(0);
});

it('splits a package into its components for tax and ownership', function (): void {
    /*
     | پکیج «۵ نوار معاف + ۱ دستگاه مشمول»: مالیات سرِ جزء است، نه سرِ
     | ردیف، پس یک پکیج یک نرخ ندارد.
     */
    app(Settings::class)->set('tax.vat_rate_bp', 1000);

    $strip = Product::factory()->create([
        'name' => 'نوار', 'base_price_rial' => 100_000,
        'is_tax_exempt' => true, 'status' => ProductStatus::Active,
    ]);
    $device = Product::factory()->create([
        'name' => 'دستگاه', 'base_price_rial' => 700_000,
        'is_tax_exempt' => false, 'status' => ProductStatus::Active,
    ]);

    $package = Package::factory()->create([
        'name' => 'پکیج شروع', 'base_price_rial' => 1_080_000,
        'status' => ProductStatus::Active,
    ]);
    // `package_id` به عمد در fillable نیست؛ از خود رابطه ساخته می‌شود.
    $package->items()->create(['product_id' => $strip->id, 'qty' => 5]);
    $package->items()->create(['product_id' => $device->id, 'qty' => 1]);

    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($strip, $owner, 100, 60_000);
    ($this->stockFor)($device, $owner, 10, 450_000);

    ($this->addToCart)($package, 1);

    $order = ($this->place)($this->cart, $this->customer);

    $line = $order->lines->first();
    $shares = $line->shares->keyBy('product_id');

    // سهم‌ها به نسبت قیمت پایه: ۵۰۰ و ۷۰۰ از ۱۲۰۰
    expect($shares[$strip->id]->gross_rial)->toBe(450_000)
        ->and($shares[$device->id]->gross_rial)->toBe(630_000)
        // نوار معاف است: مالیاتش صفر
        ->and($shares[$strip->id]->vat_rial)->toBe(0)
        ->and($shares[$device->id]->vat_rial)->toBe(57_273);

    // جمع کنترل سند: سهم‌ها جمعاً مبلغ ردیف
    expect($shares[$strip->id]->gross_rial + $shares[$device->id]->gross_rial)
        ->toBe($line->gross_rial);

    // هر جزء از موجودی خودش رزرو شده است
    expect(OrderAllocation::query()->count())->toBe(2);
});

it('leaves no trace when a line cannot be bought', function (): void {
    /*
     | سفارشی که نیمی از ردیف‌هایش رزرو شده باشد، موجودی را قفل می‌کرد
     | برای سفارشی که وجود ندارد.
     */
    $owner = Owner::factory()->core(100)->create();
    $lot = ($this->stockFor)($this->product, $owner, 2, 500_000);

    $other = Product::factory()->create(['status' => ProductStatus::Active, 'base_price_rial' => 100]);
    ($this->stockFor)($other, $owner, 100, 50);

    ($this->addToCart)($other, 1);
    ($this->addToCart)($this->product, 10);

    expect(fn () => ($this->place)($this->cart, $this->customer))
        ->toThrow(ApiException::class);

    expect(Order::query()->count())->toBe(0)
        ->and(OrderAllocation::query()->count())->toBe(0)
        ->and($lot->refresh()->qty_reserved)->toBe(0)
        // سبد هم دست‌نخورده می‌ماند تا مشتری بتواند درستش کند.
        ->and($this->cart->items()->count())->toBe(2);
});

it('refuses an empty cart', function (): void {
    try {
        ($this->place)($this->cart, $this->customer);
        $this->fail('سفارش از سبد خالی نباید ثبت شود.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe('CART_EMPTY');
    }
});

it('copies the address onto the order', function (): void {
    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 1);

    $address = Address::query()->create([
        'customer_id' => $this->customer->id,
        'province' => 'تهران',
        'city' => 'تهران',
        'address' => 'خیابان ولیعصر، پلاک ۱',
        'postal_code' => '1234567890',
        'phone' => '02112345678',
    ]);

    $order = ($this->place)($this->cart, $this->customer, $address);

    expect($order->ship_to_city)->toBe('تهران')
        ->and($order->ship_to_phone)->toBe('02112345678');

    // عوض شدن آدرس مشتری نباید سفارش قبلی را عوض کند.
    $address->update(['city' => 'کرج']);

    expect($order->fresh()->ship_to_city)->toBe('تهران');
});

it('sets the payment deadline from the customer group', function (): void {
    $this->customer->group->update(['payment_deadline_hours' => 48]);

    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 1);

    $order = ($this->place)($this->cart->fresh(), $this->customer->fresh());

    // ترتیب مهم است: `diffInHours` علامت‌دار است.
    expect($order->placed_at->diffInHours($order->payment_due_at))->toBe(48.0);
});

it('opens the order timeline with its first stage', function (): void {
    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 1);

    $order = ($this->place)($this->cart, $this->customer);

    $first = $order->stageChanges()->first();

    // گذار اول از جایی نیست، پس مرحله قبلی خالی است.
    expect($first->from_stage)->toBeNull()
        ->and($first->to_stage)->toBe(OrderStage::AwaitingPayment);
});

it('keeps the shipping fee out of the item totals', function (): void {
    app(Settings::class)->set('shipping.flat_rial', 300_000);

    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 50, 500_000);
    ($this->addToCart)($this->product, 2);

    $order = ($this->place)($this->cart, $this->customer);

    expect($order->items_gross_rial)->toBe(2_000_000)
        ->and($order->shipping_rial)->toBe(300_000)
        ->and($order->total_rial)->toBe(2_300_000);
});

it('will not sell the same unit to two orders at once', function (): void {
    // دو سفارش پشت سر هم روی تنها موجودی: دومی باید رد شود.
    $owner = Owner::factory()->core(100)->create();
    ($this->stockFor)($this->product, $owner, 3, 500_000);

    ($this->addToCart)($this->product, 3);
    ($this->place)($this->cart, $this->customer);

    $second = Customer::factory()->create();
    $secondCart = Cart::query()->create([
        'customer_id' => $second->id,
        'last_activity_at' => now(),
    ]);
    CartItem::query()->create([
        'cart_id' => $secondCart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    expect(fn () => ($this->place)($secondCart, $second))->toThrow(ApiException::class);

    expect(Order::query()->count())->toBe(1);
});
