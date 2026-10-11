<?php

declare(strict_types=1);

use App\Domain\Inventory\TransferOwnership;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Ordering\ReassignAllocation;
use App\Domain\Ordering\ReturnOrderLine;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\OrderAllocation;
use App\Models\OrderLineOwnerShare;
use App\Models\Owner;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Money;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\payTestOrderInFull;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * فاز ۲ — دفتر مالکیت: جابجایی دستی، انتقال مالکیت و مرجوعی.
 *
 * @see docs/SPEC.md بخش ۱۱ و ۱۳
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->place = app(PlaceOrder::class);

    $unit = Unit::query()->firstOrFail();
    $this->customer = Customer::factory()->create(['credit_rate_bp' => 0]);

    $this->product = Product::factory()->create([
        'unit_id' => $unit->id,
        'base_price_rial' => 1_000_000,
    ]);

    $this->ownerA = Owner::factory()->core(100)->create();
    $this->ownerB = Owner::factory()->regular(10)->create();

    $this->lotA = StockLot::factory()->of($this->product)->ownedBy($this->ownerA)
        ->holding(50)->create(['unit_cost_rial' => 600_000]);

    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => $this->product->getMorphClass(),
        'item_id' => $this->product->id,
        'qty' => 5,
    ]);

    $this->order = ($this->place)($cart, $this->customer);
    $this->line = $this->order->lines->first();
});

it('reassigns part of an allocation to another owner and recomputes money', function (): void {
    $this->lotB = StockLot::factory()->of($this->product)->ownedBy($this->ownerB)
        ->holding(50)->create(['unit_cost_rial' => 700_000]);

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    expect($allocation->qty)->toBe(5);

    app(ReassignAllocation::class)(
        from: $allocation,
        toLot: $this->lotB,
        qty: 2,
        reason: 'تصحیح دستی مالک',
    );

    $allocations = OrderAllocation::query()->where('order_line_id', $this->line->id)->orderBy('id')->get();

    expect($allocations)->toHaveCount(2)
        ->and((int) $allocations->sum('qty'))->toBe(5)
        ->and($this->lotA->refresh()->qty_reserved)->toBe(3)
        ->and($this->lotB->refresh()->qty_reserved)->toBe(2);

    // سود ردیف همیشه باید دقیقاً net منهای cost همه تخصیص‌ها بماند.
    $netSum = (int) $allocations->sum('net_share_rial');
    $costSum = (int) $allocations->sum('cost_rial');
    $profitSum = (int) $allocations->sum('profit_rial');

    expect($profitSum)->toBe($netSum - $costSum);
});

it('refuses reassignment once the order has shipped', function (): void {
    $advance = app(AdvanceStage::class);
    $advance($this->order, OrderStage::PaymentReview);
    $payment = app(RecordPayment::class)(
        $this->order->fresh(),
        PaymentMethod::Receipt,
        ['amount_rial' => $this->order->fresh()->total_rial],
    );
    app(ReviewPayment::class)->approve($payment);
    $advance($this->order, OrderStage::Picking);
    $advance($this->order, OrderStage::Packing);
    $advance($this->order, OrderStage::Shipped);

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    $otherLot = StockLot::factory()->of($this->product)->ownedBy($this->ownerB)->holding(10)->create();

    expect(fn () => app(ReassignAllocation::class)(
        from: $allocation,
        toLot: $otherLot,
        qty: 1,
        reason: 'تست',
    ))->toThrow(ApiException::class);
});

it('transfers stock ownership directly between two partners', function (): void {
    $transfer = app(TransferOwnership::class)(
        product: $this->product,
        fromLot: $this->lotA,
        toOwner: $this->ownerB,
        qty: 10,
        unitPriceRial: 650_000,
        reason: 'توافق دو طرف',
    );

    expect($transfer->qty)->toBe(10)
        ->and($this->lotA->refresh()->qty_on_hand)->toBe(40)
        ->and(StockLot::query()->find($transfer->to_stock_lot_id)->qty_on_hand)->toBe(10)
        ->and(StockLot::query()->find($transfer->to_stock_lot_id)->unit_cost_rial)->toBe(650_000)
        ->and(StockLot::query()->find($transfer->to_stock_lot_id)->owner_id)->toBe($this->ownerB->id);
});

it('returns part of a shipped line back to its owner and shrinks the allocation', function (): void {
    $advance = app(AdvanceStage::class);
    $advance($this->order, OrderStage::PaymentReview);
    $payment = app(RecordPayment::class)(
        $this->order->fresh(),
        PaymentMethod::Receipt,
        ['amount_rial' => $this->order->fresh()->total_rial],
    );
    app(ReviewPayment::class)->approve($payment);
    $advance($this->order, OrderStage::Picking);
    $advance($this->order, OrderStage::Packing);
    $advance($this->order, OrderStage::Shipped);

    $onHandBeforeReturn = $this->lotA->refresh()->qty_on_hand;

    $return = app(ReturnOrderLine::class)($this->line, 2, 'کالای معیوب');

    expect($return->qty)->toBe(2)
        ->and($this->line->refresh()->returned_qty)->toBe(2)
        ->and($this->lotA->refresh()->qty_on_hand)->toBe($onHandBeforeReturn + 2);

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    expect($allocation->qty)->toBe(3);
});

/*
|--------------------------------------------------------------------------
| سخت‌سازی جابجایی دستی و انتقال
|--------------------------------------------------------------------------
*/

it('refuses reassignment on a cancelled order', function (): void {
    app(AdvanceStage::class)($this->order, OrderStage::Cancelled, note: 'لغو آزمون');

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    $lotB = StockLot::factory()->of($this->product)->ownedBy($this->ownerB)->holding(10)->create();

    expect(fn () => app(ReassignAllocation::class)(
        from: $allocation,
        toLot: $lotB,
        qty: 1,
        reason: 'تست',
    ))->toThrow(ApiException::class);

    // رزرو آزادشده دوباره گرفته نشده است.
    expect($lotB->refresh()->qty_reserved)->toBe(0)
        ->and($this->lotA->refresh()->qty_reserved)->toBe(0);
});

it('refuses reassignment to a lot of another product', function (): void {
    $other = Product::factory()->create([
        'unit_id' => Unit::query()->firstOrFail()->id,
        'base_price_rial' => 1_000_000,
    ]);
    $foreignLot = StockLot::factory()->of($other)->ownedBy($this->ownerB)->holding(10)->create();

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();

    expect(fn () => app(ReassignAllocation::class)(
        from: $allocation,
        toLot: $foreignLot,
        qty: 1,
        reason: 'تست',
    ))->toThrow(ApiException::class);

    expect(OrderAllocation::query()->where('order_line_id', $this->line->id)->sole()->qty)->toBe(5);
});

it('zeroes the share of an owner who no longer holds any allocation of the line', function (): void {
    $lotB = StockLot::factory()->of($this->product)->ownedBy($this->ownerB)
        ->holding(50)->create(['unit_cost_rial' => 700_000]);

    $first = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    app(ReassignAllocation::class)(from: $first, toLot: $lotB, qty: 5, reason: 'به شریک دوم');

    $share = OrderLineOwnerShare::query()
        ->where('order_line_id', $this->line->id)
        ->where('owner_id', $this->ownerB->id)
        ->sole();
    expect($share->qty)->toBe(5);

    // و برگشت کامل به شریک اول: شریک دوم دیگر چیزی از این ردیف ندارد.
    $second = OrderAllocation::query()
        ->where('order_line_id', $this->line->id)
        ->where('owner_id', $this->ownerB->id)
        ->sole();
    app(ReassignAllocation::class)(from: $second, toLot: $this->lotA, qty: 5, reason: 'برگشت');

    $share = $share->fresh();

    expect($share->qty)->toBe(0)
        ->and($share->net_rial)->toBe(0)
        ->and($share->cost_rial)->toBe(0)
        ->and($share->profit_rial)->toBe(0)
        ->and($share->commission_paid_rial)->toBe(0)
        ->and($share->credit_cost_rial)->toBe(0)
        ->and($share->final_profit_rial)->toBe(0);
});

it('refuses a direct transfer to an inactive owner', function (): void {
    $this->ownerB->update(['is_active' => false]);

    expect(fn () => app(TransferOwnership::class)(
        product: $this->product,
        fromLot: $this->lotA,
        toOwner: $this->ownerB->fresh(),
        qty: 1,
        unitPriceRial: 650_000,
        reason: 'توافق دو طرف',
    ))->toThrow(ApiException::class);

    expect($this->lotA->refresh()->qty_on_hand)->toBe(50);
});

/*
|--------------------------------------------------------------------------
| مرجوعی
|--------------------------------------------------------------------------
*/

it('converts a sale-unit return into base units using the line factor', function (): void {
    $box = Unit::query()->firstOrCreate(['name' => 'جعبه']);
    ProductUnit::query()->create(['product_id' => $this->product->id, 'unit_id' => $box->id, 'factor' => 6, 'sort' => 1]);

    $cart = Cart::query()->firstOrCreate(['customer_id' => $this->customer->id], ['last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => $this->product->getMorphClass(),
        'item_id' => $this->product->id,
        'qty' => 2,
        'unit_id' => $box->id,
    ]);

    $order = app(PlaceOrder::class)($cart, $this->customer);
    $line = $order->lines->first();

    expect($line->base_qty)->toBe(12)
        ->and($line->factor)->toBe(6);

    $advance = app(AdvanceStage::class);
    $payment = app(RecordPayment::class)($order->fresh(), PaymentMethod::Receipt, ['amount_rial' => $order->fresh()->total_rial]);
    app(ReviewPayment::class)->approve($payment);
    $advance($order, OrderStage::Picking);
    $advance($order, OrderStage::Packing);
    $advance($order, OrderStage::Shipped);

    $onHand = $this->lotA->refresh()->qty_on_hand;

    $first = app(ReturnOrderLine::class)($line, 1, 'یک جعبه معیوب');

    // یک جعبه = ۶ واحد پایه، نه ۱.
    expect($this->lotA->refresh()->qty_on_hand)->toBe($onHand + 6)
        ->and(OrderAllocation::query()->where('order_line_id', $line->id)->sole()->qty)->toBe(6)
        ->and($line->refresh()->returned_qty)->toBe(1);

    $second = app(ReturnOrderLine::class)($line, 1, 'جعبه دوم');

    expect($this->lotA->refresh()->qty_on_hand)->toBe($onHand + 12)
        ->and(OrderAllocation::query()->where('order_line_id', $line->id)->count())->toBe(0)
        // جمع مرجوعی‌های متوالی دقیقاً net و vat ردیف است.
        ->and($first->net_rial + $second->net_rial)->toBe($line->net_rial)
        ->and($first->vat_rial + $second->vat_rial)->toBe($line->vat_rial);

    // و بیش از این مرجوع نمی‌شود.
    expect(fn () => app(ReturnOrderLine::class)($line->refresh(), 1, 'اضافه'))->toThrow(ApiException::class);
});

it('shrinks the regular partner commission in proportion to the returned part', function (): void {
    // فروش از شریک عادی با کارمزد ۱۰٪.
    $order = $this->order;
    $lotB = StockLot::factory()->of($this->product)->ownedBy($this->ownerB)
        ->holding(50)->create(['unit_cost_rial' => 700_000]);

    $allocation = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();
    app(ReassignAllocation::class)(from: $allocation, toLot: $lotB, qty: 5, reason: 'به شریک عادی');

    $advance = app(AdvanceStage::class);
    $payment = app(RecordPayment::class)($order->fresh(), PaymentMethod::Receipt, ['amount_rial' => $order->fresh()->total_rial]);
    app(ReviewPayment::class)->approve($payment);
    $advance($order, OrderStage::Picking);
    $advance($order, OrderStage::Packing);
    $advance($order, OrderStage::Shipped);

    $before = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();

    app(ReturnOrderLine::class)($this->line, 2, 'برگشت');

    $after = OrderAllocation::query()->where('order_line_id', $this->line->id)->sole();

    expect($after->qty)->toBe(3)
        ->and($after->commission_rial)->toBe(Money::percentFloor(max(0, $after->profit_rial), $before->commission_rate_bp))
        ->and($after->commission_rial)->toBeLessThan($before->commission_rial)
        ->and($after->owner_profit_rial)->toBe($after->profit_rial - $after->commission_rial);
});

it('records the credit delta of a return on a closed order as available', function (): void {
    $placed = placeTestOrder();
    $order = $placed['order'];
    $line = $order->lines->first();

    payTestOrderInFull($order);

    $advance = app(AdvanceStage::class);
    foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered, OrderStage::Closed] as $stage) {
        $advance($order, $stage, note: 'آزمون');
    }

    $earned = $line->refresh()->earned_credit_rial;
    expect($earned)->toBeGreaterThan(0);

    app(ReturnOrderLine::class)($line, 2, 'مرجوعی پس از بسته شدن');

    $delta = CreditEntry::query()->where('order_line_id', $line->id)->where('amount_rial', '<', 0)->sole();

    expect($delta->status)->toBe(CreditStatus::Available)
        ->and($line->refresh()->earned_credit_rial)->toBeLessThan($earned)
        ->and(CreditEntry::query()->where('status', CreditStatus::Pending)->count())->toBe(0);
});

it('uses the credit rate snapshotted on the line, not the customer current rate', function (): void {
    $placed = placeTestOrder();
    $order = $placed['order'];
    $line = $order->lines->first();

    expect($line->credit_rate_bp)->toBe(500);

    // درصد مشتری بعداً صفر می‌شود؛ حساب مجدد ردیف باید با ۵٪ روز خرید برود.
    $placed['customer']->update(['credit_rate_bp' => 0]);

    $allocation = OrderAllocation::query()->where('order_line_id', $line->id)->sole();
    $lot2 = StockLot::factory()->of($placed['product'])->ownedBy($placed['owner'])
        ->holding(10)->create(['unit_cost_rial' => 1_000_000]);

    app(ReassignAllocation::class)(from: $allocation, toLot: $lot2, qty: 1, reason: 'تست');

    expect($line->refresh()->earned_credit_rial)->toBeGreaterThan(0);
});
