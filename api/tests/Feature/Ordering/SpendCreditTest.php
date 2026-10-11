<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Ordering\SpendCredit;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * خرج اعتبار مشتری — جدا از مسیر HTTP.
 *
 * مسیر کامل (پرداخت واقعی از پنل مشتری) در OrderApiTest است؛ اینجا
 * خودِ قاعده خرج تست می‌شود: مانده، سقف بدهی، و شکل ردیف ساخته‌شده.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->spend = app(SpendCredit::class);
    $this->customer = Customer::factory()->create();

    $product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
    ]);

    StockLot::factory()->of($product)->ownedBy(Owner::factory()->core(100)->create())
        ->holding(10)->create();

    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $product->id,
        'qty' => 2,
    ]);

    $this->order = app(PlaceOrder::class)($cart, $this->customer);

    // منبع غرق در این فایل مهم نیست، فقط مانده قابل‌خرج؛ اعتبار دستی
    // حذف شده، پس یک ردیف خرید آماده (available) دست‌ساز به جایش.
    $this->grant = fn (int $amount) => CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'order_id' => $this->order->id,
        'order_line_id' => $this->order->lines->first()->id,
        'source' => CreditSource::Purchase,
        'status' => CreditStatus::Available,
        'amount_rial' => $amount,
    ]);
});

it('creates a negative, immediately-available spend entry', function (): void {
    ($this->grant)(1_000_000);

    $entry = ($this->spend)($this->customer, $this->order, 400_000);

    expect($entry->source)->toBe(CreditSource::Spend)
        ->and($entry->status)->toBe(CreditStatus::Available)
        ->and($entry->amount_rial)->toBe(-400_000)
        ->and($entry->order_id)->toBe($this->order->id)
        ->and($entry->order_line_id)->toBeNull();
});

it('refuses to spend more than the available balance', function (): void {
    ($this->grant)(200_000);

    try {
        ($this->spend)($this->customer, $this->order, 300_000);
        $this->fail('باید رد می‌شد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CREDIT_INSUFFICIENT)
            ->and($exception->meta['available_rial'])->toBe(200_000);
    }

    // چیزی ثبت نشده باشد.
    expect(CreditEntry::query()->where('source', CreditSource::Spend)->count())->toBe(0);
});

it('refuses to spend more than the order actually owes', function (): void {
    ($this->grant)(999_000_000);

    expect(fn () => ($this->spend)($this->customer, $this->order, $this->order->total_rial + 1))
        ->toThrow(ApiException::class);
});

it('accounts for earlier spends before allowing the next one', function (): void {
    ($this->grant)(1_000_000);

    ($this->spend)($this->customer, $this->order, 700_000);

    // فقط ۳۰۰ هزار مانده؛ خرج ۴۰۰ هزار باید رد شود.
    expect(fn () => ($this->spend)($this->customer, $this->order, 400_000))
        ->toThrow(ApiException::class);

    $balance = (int) $this->customer->creditEntries()->where('status', 'available')->sum('amount_rial');
    expect($balance)->toBe(300_000);
});

it('refuses a zero or negative amount', function (int $amount): void {
    ($this->grant)(1_000_000);

    expect(fn () => ($this->spend)($this->customer, $this->order, $amount))
        ->toThrow(ApiException::class);
})->with([0, -1]);
