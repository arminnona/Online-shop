<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Roles;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use App\Support\ErrorCode;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\deliveryAddressId;
use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * سفارش چکی: پرداخت‌ها، ارسال، فروشگاه و API، و مایگریشن داده.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
beforeEach(function (): void {
    $this->withCredentials();
    // این فایل قاعدهٔ «فقط مشتری مجاز قیمت چکی را می‌بیند» را می‌سنجد (حالت `eligible`)؛
    // پیش‌فرض سامانه حالا `public` است و در `PriceListTest` سنجیده می‌شود.
    app(Settings::class)->set('cheque.price_visibility', 'eligible');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->record = app(RecordPayment::class);
    $this->review = app(ReviewPayment::class);

    $this->cheque = fn (Order $order, int $amount, int $dueInDays = 30) => ($this->record)(
        $order->fresh(),
        PaymentMethod::Cheque,
        [
            'amount_rial' => $amount,
            'cheque_number' => (string) random_int(1000, 999999),
            'cheque_due_date' => now()->addDays($dueInDays)->toDateString(),
        ],
    );
});

describe('recording payments', function (): void {
    beforeEach(function (): void {
        $this->order = placeTestOrder()['order'];
        $this->order->group->update(['allow_cheque' => true]);
    });

    it('refuses a cheque on a cash order', function (): void {
        try {
            ($this->cheque)($this->order, 1_000_000);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
        }
    });

    it('refuses cheques beyond the cheque portion, counting rejected ones out', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);

        $first = ($this->cheque)($order, 3_000_000);

        expect(fn () => ($this->cheque)($order, 1_000_001))->toThrow(ApiException::class);

        // چک ردشده از جمع بیرون می‌رود.
        $this->review->reject($first, 'آزمون');
        ($this->cheque)($order, 4_000_000);

        expect(Payment::query()->where('status', '<>', PaymentStatus::Rejected->value)->sum('amount_rial'))->toEqual(4_000_000);
    });

    it('refuses a due date beyond placed date plus the order cheque term', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000, 45);

        expect(fn () => ($this->cheque)($order, 1_000_000, 46))->toThrow(ApiException::class);

        expect(($this->cheque)($order, 1_000_000, 45)->exists)->toBeTrue();
    });

    it('requires a due date for a cheque', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);

        expect(fn () => ($this->record)($order, PaymentMethod::Cheque, [
            'amount_rial' => 1_000_000,
            'cheque_number' => '9',
        ]))->toThrow(ApiException::class);
    });

    it('still refuses a cheque for a group that does not allow it', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);
        $order->group->update(['allow_cheque' => false]);

        expect(fn () => ($this->cheque)($order, 1_000_000))->toThrow(ApiException::class);
    });

    it('completes a mixed cheque and receipt order', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);

        $cheque = ($this->cheque)($order, 4_000_000);
        $this->review->approve($cheque);

        $receipt = ($this->record)($order->fresh(), PaymentMethod::Receipt, [
            'amount_rial' => $order->fresh()->outstandingRial(),
        ]);
        $this->review->approve($receipt);

        expect($order->fresh()->outstandingRial())->toBe(0)
            ->and($order->fresh()->stage)->toBe(OrderStage::Confirmed);
    });

    it('hides the cheque method on a cash order and shows it on a cheque order', function (): void {
        $admin = User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        Sanctum::actingAs($admin);

        $cash = $this->getJson("/api/v1/admin/orders/{$this->order->id}")->assertOk();
        expect($cash->json('data.order.allowed_methods'))->not->toContain('cheque')
            ->and($cash->json('data.order.payment_mode'))->toBe('cash')
            ->and($cash->json('data.order.cheque_exposure_rial'))->toBe(0);

        makeChequeOrder($this->order, 4_000_000, 60);

        $cheque = $this->getJson("/api/v1/admin/orders/{$this->order->id}")->assertOk();
        expect($cheque->json('data.order.allowed_methods'))->toContain('cheque')
            ->and($cheque->json('data.order.payment_mode'))->toBe('cheque')
            ->and($cheque->json('data.order.cheque_portion_rial'))->toBe(4_000_000)
            ->and($cheque->json('data.order.cheque_max_days'))->toBe(60)
            ->and($cheque->json('data.order.cheque_exposure_rial'))->toBe(4_000_000);
    });
});

describe('cash side of a cheque order', function (): void {
    beforeEach(function (): void {
        $this->order = placeTestOrder()['order'];
        $this->order->group->update(['allow_cheque' => true]);
        $this->cash = fn (Order $order, int $amount, PaymentMethod $method = PaymentMethod::Receipt) => ($this->record)(
            $order->fresh(),
            $method,
            ['amount_rial' => $amount, 'card_last4' => '1234'],
        );
    });

    it('cannot pay the whole mixed order in cash', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000); // سهم نقدی ۶ میلیون

        try {
            ($this->cash)($order, 6_000_001);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::PAYMENT_AMOUNT_MISMATCH);
        }

        ($this->cash)($order, 4_000_000);
        ($this->cash)($order, 2_000_000, PaymentMethod::CardTransfer);

        // سهم نقدی پر شد؛ هیچ فیش و کارتی دیگر نمی‌رود.
        expect(fn () => ($this->cash)($order, 1))->toThrow(ApiException::class);
        expect($order->fresh()->cashDueRial())->toBe(0)
            ->and($order->fresh()->chequeDueRial())->toBe(4_000_000);
    });

    it('counts a rejected receipt out of the cash cap', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);

        $receipt = ($this->cash)($order, 6_000_000);
        $this->review->reject($receipt, 'آزمون');

        expect(($this->cash)($order, 6_000_000)->exists)->toBeTrue();
    });

    it('lets a bounced cheque be repaid in cash, but only up to the bounced amount', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);

        $cheque = ($this->cheque)($order, 4_000_000);
        $this->review->approve($cheque);
        app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Deposited);
        app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Bounced);

        expect($order->fresh()->nonChequeCapRial())->toBe(10_000_000);

        ($this->cash)($order, 6_000_000);
        ($this->cash)($order, 4_000_000);

        expect($order->fresh()->outstandingRial())->toBe(10_000_000);
        $this->review->approve(Payment::query()->where('method', 'receipt')->where('status', 'pending')->orderBy('id')->first());
        $this->review->approve(Payment::query()->where('method', 'receipt')->where('status', 'pending')->first());

        expect($order->fresh()->outstandingRial())->toBe(0);
    });

    it('pays only the cash due from the customer panel, and refuses cash on a cheque-only order', function (): void {
        $order = makeChequeOrder($this->order, 4_000_000);
        Sanctum::actingAs($order->customer->user);

        $this->postJson("/api/v1/account/orders/{$order->id}/payments", [
            'method' => 'card_transfer',
            'card_last4' => '1234',
        ])->assertCreated();

        $payment = Payment::query()->where('method', 'card_transfer')->sole();
        expect($payment->amount_rial)->toBe(6_000_000)
            ->and($order->fresh()->cashDueRial())->toBe(0);

        $this->postJson("/api/v1/account/orders/{$order->id}/payments", [
            'method' => 'card_transfer',
            'card_last4' => '1234',
        ])->assertStatus(422);

        $only = makeChequeOrder(placeTestOrder()['order']);
        Sanctum::actingAs($only->customer->user);

        $this->postJson("/api/v1/account/orders/{$only->id}/payments", [
            'method' => 'card_transfer',
            'card_last4' => '1234',
        ])->assertStatus(422);
    });

    it('rejects receipt and card on a cheque-only order', function (): void {
        $order = makeChequeOrder($this->order); // سهم چکی = کل مبلغ

        expect($order->isChequeOnly())->toBeTrue();

        foreach ([PaymentMethod::Receipt, PaymentMethod::CardTransfer] as $method) {
            try {
                ($this->cash)($order, 1_000_000, $method);
                $this->fail('should be refused');
            } catch (ApiException $e) {
                expect($e->errorCode)->toBe(ErrorCode::PAYMENT_AMOUNT_MISMATCH)
                    ->and($e->getMessage())->toContain('فقط با چک');
            }
        }

        // چک خودش کامل می‌رود.
        expect(($this->cheque)($order, $order->total_rial)->exists)->toBeTrue();
    });
});

describe('both sides before leaving the payment stages', function (): void {
    beforeEach(function (): void {
        $this->advance = app(AdvanceStage::class);
        $order = placeTestOrder()['order'];
        $order->group->update(['allow_cheque' => true]);
        $this->order = makeChequeOrder($order, 4_000_000);
    });

    it('names the cheque as missing when only cash is approved', function (): void {
        $receipt = ($this->record)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 6_000_000]);
        $this->review->approve($receipt);

        try {
            ($this->advance)($this->order->fresh(), OrderStage::Confirmed);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->getMessage())->toContain('چک هنوز ثبت یا تأیید نشده')
                ->and($e->getMessage())->not->toContain('پرداخت نقدی هنوز تأیید نشده');
        }

        // چک ثبت‌شده ولی در انتظار بررسی هم کافی نیست.
        ($this->cheque)($this->order, 4_000_000);

        expect(fn () => ($this->advance)($this->order->fresh(), OrderStage::Confirmed))->toThrow(ApiException::class);
    });

    it('names the cash as missing when only the cheque is approved', function (): void {
        $this->review->approve(($this->cheque)($this->order, 4_000_000));

        try {
            ($this->advance)($this->order->fresh(), OrderStage::Confirmed);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->getMessage())->toContain('پرداخت نقدی هنوز تأیید نشده')
                ->and($e->getMessage())->not->toContain('چک هنوز ثبت یا تأیید نشده');
        }
    });

    it('confirms by itself once both sides are approved, with the cheque still uncleared', function (): void {
        $this->review->approve(($this->cheque)($this->order, 4_000_000));
        $this->review->approve(($this->record)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 6_000_000]));

        expect($this->order->fresh()->stage)->toBe(OrderStage::Confirmed);
    });

    it('does not let a stage jump past the payment stages with a missing side', function (): void {
        $this->review->approve(($this->record)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 6_000_000]));
        Order::query()->whereKey($this->order->id)->update(['stage' => OrderStage::Confirmed]);

        expect(fn () => ($this->advance)($this->order->fresh(), OrderStage::Picking))->toThrow(ApiException::class);
    });
});

describe('payment sides on the order resource', function (): void {
    beforeEach(function (): void {
        $admin = User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        Sanctum::actingAs($admin);

        $this->order = placeTestOrder()['order'];
        $this->order->group->update(['allow_cheque' => true]);
        $this->show = fn () => $this->getJson("/api/v1/admin/orders/{$this->order->id}")->assertOk()->json('data.order');
    });

    it('shows the due and approved amounts of a mixed order', function (): void {
        makeChequeOrder($this->order, 4_000_000);

        $o = ($this->show)();
        expect($o['cheque_due_rial'])->toBe(4_000_000)
            ->and($o['cash_due_rial'])->toBe(6_000_000)
            ->and($o['cash_portion_rial'])->toBe(6_000_000)
            ->and($o['cheque_only'])->toBeFalse()
            ->and($o['allowed_methods'])->toContain('cheque', 'receipt', 'card_transfer');

        $this->review->approve(($this->record)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 2_500_000]));
        ($this->cheque)($this->order, 1_000_000);

        $o = ($this->show)();
        expect($o['cash_due_rial'])->toBe(3_500_000)
            ->and($o['cheque_due_rial'])->toBe(3_000_000)
            ->and($o['cash_approved_rial'])->toBe(2_500_000)
            ->and($o['cheque_approved_rial'])->toBe(0);
    });

    it('offers only the cheque method on a cheque-only order and no cash due', function (): void {
        makeChequeOrder($this->order);

        $o = ($this->show)();
        expect($o['cheque_only'])->toBeTrue()
            ->and($o['allowed_methods'])->toBe(['cheque'])
            ->and($o['cash_due_rial'])->toBe(0)
            ->and($o['cheque_due_rial'])->toBe(10_000_000)
            ->and(collect($o['payment_info']['methods'])->pluck('method')->all())->not->toContain('receipt', 'card_transfer');
    });

    it('keeps the cash flow of a cash order unchanged', function (): void {
        $o = ($this->show)();

        expect($o['cheque_due_rial'])->toBe(0)
            ->and($o['cash_due_rial'])->toBe(10_000_000)
            ->and($o['allowed_methods'])->not->toContain('cheque');
    });
});

describe('shipping before the cheque clears', function (): void {
    beforeEach(function (): void {
        $this->advance = app(AdvanceStage::class);
        $order = placeTestOrder()['order'];
        $order->group->update(['allow_cheque' => true]);
        $this->order = makeChequeOrder($order);

        $cheque = ($this->cheque)($this->order, $this->order->total_rial);
        $this->review->approve($cheque);

        foreach ([OrderStage::Picking, OrderStage::Packing] as $stage) {
            $this->order = ($this->advance)($this->order->fresh(), $stage, note: 'آزمون');
        }
    });

    it('ships on an uncleared cheque for any level, without confirmation', function (): void {
        $shipped = ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال');

        expect($shipped->stage)->toBe(OrderStage::Shipped);
    });
});

describe('shop read side', function (): void {
    beforeEach(function (): void {
        $this->group = CustomerGroup::factory()->allowingCheque()->create();
        $level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(10_000_000)->create();
        $this->customer = Customer::factory()->inGroup($this->group)->create([
            'level_id' => $level->id,
            'level_locked' => true,
        ]);

        $owner = Owner::factory()->core(100)->create();
        $this->product = Product::factory()->create([
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'slug' => 'chequey',
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 60,
        ]);
        StockLot::factory()->of($this->product)->ownedBy($owner)->holding(50)->create();

        // ۲ عدد، چکی در سقف ۶۰ روز (۲۰٪): ۲٫۴ میلیون
        $this->cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
        $this->row = CartItem::query()->create([
            'cart_id' => $this->cart->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 2,
            'payment_type' => 'cheque', 'cheque_days' => 60,
        ]);

        Sanctum::actingAs($this->customer->user);
    });

    it('quotes the cheque line at its own day, with eligibility and term', function (): void {
        $quote = $this->getJson('/api/v1/shop/checkout')->assertOk()->json('data.cheque');

        expect($quote['has_cheque'])->toBeTrue()
            ->and($quote['total_rial'])->toBe(2_400_000)
            ->and($quote['cheque_portion_rial'])->toBe(2_400_000)
            ->and($quote['cash_portion_rial'])->toBe(0)
            ->and($quote['term_days'])->toBe(60)
            ->and($quote['eligible'])->toBeTrue()
            ->and($quote['reason'])->toBeNull()
            ->and($quote['available_limit_rial'])->toBe(10_000_000);

        $cart = $this->getJson('/api/v1/shop/cart')->assertOk()->json('data.cart');
        expect($cart['cheque']['total_rial'])->toBe(2_400_000)
            ->and($cart['totals']['total_rial'])->toBe(2_400_000)
            ->and($cart['lines'][0]['priced_as'])->toBe('cheque');
    });

    it('prices a cash line and a cheque line of the same product side by side', function (): void {
        $this->postJson('/api/v1/shop/cart/items', [
            'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1, 'payment_type' => 'cash',
        ])->assertCreated();

        $cart = $this->getJson('/api/v1/shop/cart')->json('data.cart');

        expect($cart['lines'])->toHaveCount(2)
            ->and(collect($cart['lines'])->pluck('priced_as')->sort()->values()->all())->toBe(['cash', 'cheque'])
            ->and($cart['cheque']['total_rial'])->toBe(3_400_000)
            ->and($cart['cheque']['cheque_portion_rial'])->toBe(2_400_000)
            ->and($cart['cheque']['cash_portion_rial'])->toBe(1_000_000);
    });

    it('prices a cheque line as cash, with a notice, once the product has no cheque plan', function (): void {
        $this->product->update(['base_cheque_price_rial' => null, 'base_cheque_max_days' => null]);

        $cart = $this->getJson('/api/v1/shop/cart')->json('data.cart');

        expect($cart['lines'][0]['payment_type'])->toBe('cheque')
            ->and($cart['lines'][0]['priced_as'])->toBe('cash')
            ->and($cart['lines'][0]['cheque_notice'])->not->toBeNull()
            ->and($cart['cheque']['has_cheque'])->toBeFalse()
            ->and($cart['cheque']['total_rial'])->toBe(2_000_000);
    });

    it('places a cheque order through the checkout endpoint and replays it idempotently', function (): void {
        $headers = ['Idempotency-Key' => 'k-auto'];

        $first = $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)], $headers)->assertCreated();

        expect($first->json('data.order.payment_mode'))->toBe('cheque')
            ->and($first->json('data.order.total_rial'))->toBe(2_400_000)
            ->and($first->json('data.order.cheque_portion_rial'))->toBe(2_400_000)
            ->and($first->json('data.order.cash_portion_rial'))->toBe(0)
            ->and($first->json('data.order.cheque_only'))->toBeTrue()
            ->and($first->json('data.order.cheque_term_days'))->toBe(60)
            ->and($first->json('data.order.cheque_max_days'))->toBe(60);

        $replay = $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)], $headers)->assertOk();

        expect($replay->json('data.order.id'))->toBe($first->json('data.order.id'))
            ->and(Order::query()->count())->toBe(1);

        $order = Order::query()->sole();
        $account = $this->getJson("/api/v1/account/orders/{$order->id}")->assertOk();

        expect($account->json('data.order.cheque_exposure_rial'))->toBe(2_400_000)
            ->and($account->json('data.order.lines.0.price_type'))->toBe('cheque');

        expect($this->getJson('/api/v1/shop/cart')->json('data.cart.cheque.available_limit_rial'))->toBe(7_600_000);
    });

    it('takes the part above the limit from every cheque line as cash, at the cash price', function (): void {
        $this->row->update(['qty' => 10]);

        $quote = $this->getJson('/api/v1/shop/checkout')->json('data.cheque');

        // ۱۲ میلیون چکی، سقف ۱۰: سود فقط روی ۱۰ از ۱۲ → ۱۱٬۶۶۶٬۶۷۰
        expect($quote['full_cheque_rial'])->toBe(12_000_000)
            ->and($quote['total_rial'])->toBe(11_666_670)
            ->and($quote['cheque_portion_rial'])->toBe(10_000_000)
            ->and($quote['cash_portion_rial'])->toBe(1_666_670)
            ->and($quote['interest_waived_rial'])->toBe(333_330)
            ->and($quote['term_days'])->toBe(60);

        $order = $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])->assertCreated();

        expect($order->json('data.order.cheque_portion_rial'))->toBe(10_000_000)
            ->and($order->json('data.order.cash_portion_rial'))->toBe(1_666_670)
            ->and($order->json('data.order.cheque_only'))->toBeFalse();
    });

    it('places a cash order when the cart has only cash lines', function (): void {
        $this->row->update(['payment_type' => 'cash', 'cheque_days' => null]);

        $order = $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])->assertCreated();

        expect($order->json('data.order.payment_mode'))->toBe('cash')
            ->and($order->json('data.order.total_rial'))->toBe(2_000_000)
            ->and($order->json('data.order.cheque_portion_rial'))->toBe(0);
    });

    it('prices cheque lines as cash for a customer with an unsettled bounced cheque', function (): void {
        $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])->assertCreated();

        $order = Order::query()->sole();
        $payment = ($this->record)($order, PaymentMethod::Cheque, [
            'amount_rial' => 1_000_000,
            'cheque_number' => '77',
            'cheque_due_date' => now()->addDays(10)->toDateString(),
        ]);
        $this->review->approve($payment);

        expect($this->getJson('/api/v1/shop/products/chequey')->json('data.product.cheque_price'))->not->toBeNull();

        app(UpdateChequeStatus::class)($payment->fresh(), ChequeStatus::Deposited);
        app(UpdateChequeStatus::class)($payment->fresh(), ChequeStatus::Bounced);

        expect($this->getJson('/api/v1/shop/products/chequey')->json('data.product.cheque_price'))->toBeNull()
            ->and($this->getJson('/api/v1/shop/home')->json('data.newest.0.cheque_price'))->toBeNull();

        CartItem::query()->create([
            'cart_id' => $this->cart->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1,
            'payment_type' => 'cheque', 'cheque_days' => 60,
        ]);

        $cart = $this->getJson('/api/v1/shop/cart')->json('data.cart');
        expect($cart['cheque']['eligible'])->toBeFalse()
            ->and($cart['cheque']['reason'])->toBe('bounced_unsettled')
            ->and($cart['cheque']['has_cheque'])->toBeFalse()
            ->and($cart['lines'][0]['priced_as'])->toBe('cash')
            ->and($cart['lines'][0]['cheque_notice'])->toContain('نقدی حساب شد');
    });
});

describe('choosing cash or cheque per cart line', function (): void {
    beforeEach(function (): void {
        $group = CustomerGroup::factory()->allowingCheque()->create();
        $level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(100_000_000)->create();
        $this->customer = Customer::factory()->inGroup($group)->create(['level_id' => $level->id, 'level_locked' => true]);

        $owner = Owner::factory()->core(100)->create();
        $this->product = Product::factory()->create([
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => 1_000_000,
            'cheque_mode' => 'manual',
            'cheque_points' => [['day' => 90, 'percent' => 9]],
        ]);
        StockLot::factory()->of($this->product)->ownedBy($owner)->holding(50)->create();

        $this->add = fn (array $data) => $this->postJson('/api/v1/shop/cart/items', [
            'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1, ...$data,
        ]);

        Sanctum::actingAs($this->customer->user);
    });

    it('adds a cheque line at the chosen day and keeps the latest day when added again', function (): void {
        $first = ($this->add)(['payment_type' => 'cheque', 'cheque_days' => 45])->assertCreated();

        expect($first->json('data.cart.lines.0.cheque_days'))->toBe(45)
            // ۹٪ در ۹۰ روز ← ۴٫۵٪ در ۴۵ روز
            ->and($first->json('data.cart.lines.0.gross_rial'))->toBe(1_045_000);

        $again = ($this->add)(['payment_type' => 'cheque', 'cheque_days' => 30, 'qty' => 2])->assertCreated();

        expect($again->json('data.cart.lines'))->toHaveCount(1)
            ->and($again->json('data.cart.lines.0.qty'))->toBe(3)
            ->and($again->json('data.cart.lines.0.cheque_days'))->toBe(30);
    });

    it('keeps cash as the default and as a separate line', function (): void {
        ($this->add)(['payment_type' => 'cheque', 'cheque_days' => 90])->assertCreated();
        $both = ($this->add)([])->assertCreated();

        expect(collect($both->json('data.cart.lines'))->pluck('payment_type')->sort()->values()->all())->toBe(['cash', 'cheque']);
    });

    it('switches a line between cash and cheque and merges it into a twin line', function (): void {
        ($this->add)(['payment_type' => 'cheque', 'cheque_days' => 90])->assertCreated();
        $cash = ($this->add)(['qty' => 2])->json('data.cart.lines');
        $cashId = collect($cash)->firstWhere('payment_type', 'cash')['id'];

        $merged = $this->putJson("/api/v1/shop/cart/items/{$cashId}", ['payment_type' => 'cheque', 'cheque_days' => 60])->assertOk();

        expect($merged->json('data.cart.lines'))->toHaveCount(1)
            ->and($merged->json('data.cart.lines.0.qty'))->toBe(3)
            ->and($merged->json('data.cart.lines.0.cheque_days'))->toBe(60);

        $back = $this->putJson('/api/v1/shop/cart/items/'.$merged->json('data.cart.lines.0.id'), ['payment_type' => 'cash'])->assertOk();

        expect($back->json('data.cart.lines.0.priced_as'))->toBe('cash')
            ->and($back->json('data.cart.lines.0.cheque_days'))->toBeNull()
            ->and($back->json('data.cart.lines.0.qty'))->toBe(3);
    });

    it('refuses a cheque line for a product sold only for cash', function (): void {
        $this->product->update(['cheque_mode' => 'off']);

        ($this->add)(['payment_type' => 'cheque', 'cheque_days' => 30])
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment_type.0', 'این کالا فقط نقدی فروخته می‌شود.');
    });

    it('folds an older account line of the same product into the guest choice on sign-in', function (): void {
        $mine = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
        CartItem::query()->create(['cart_id' => $mine->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 5]);

        app()->forgetInstance('auth');
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/shop/cart/items', [
            'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1,
            'payment_type' => 'cheque', 'cheque_days' => 30,
        ])->assertCreated();
        $token = Cart::query()->whereNotNull('token')->value('token');

        Sanctum::actingAs($this->customer->user);
        $adopted = $this->withCookie('cart_token', $token)->postJson('/api/v1/shop/cart/adopt')->assertOk();

        expect($adopted->json('data.cart.lines'))->toHaveCount(1)
            ->and($adopted->json('data.cart.lines.0.payment_type'))->toBe('cheque')
            ->and($adopted->json('data.cart.lines.0.qty'))->toBe(6)
            ->and($adopted->json('data.cart.lines.0.cheque_days'))->toBe(30);
    });

    it('keeps the cheque choice of a guest cart after signing in', function (): void {
        app()->forgetInstance('auth');
        $this->app['auth']->forgetGuards();

        $guest = $this->postJson('/api/v1/shop/cart/items', [
            'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1,
            'payment_type' => 'cheque', 'cheque_days' => 30,
        ])->assertCreated();

        $token = Cart::query()->whereNotNull('token')->value('token');
        expect($guest->json('data.cart.lines.0.payment_type'))->toBe('cheque');

        Sanctum::actingAs($this->customer->user);
        $adopted = $this->withCookie('cart_token', $token)->postJson('/api/v1/shop/cart/adopt')->assertOk();

        expect($adopted->json('data.cart.lines.0.priced_as'))->toBe('cheque')
            ->and($adopted->json('data.cart.lines.0.cheque_days'))->toBe(30);
    });
});

describe('legacy order data migration', function (): void {
    beforeEach(function (): void {
        $this->run = fn () => (require database_path('migrations/2026_10_11_300100_convert_legacy_cheque_orders.php'))->up();

        $this->legacy = function (Order $order, int $amount, PaymentStatus $status, ?ChequeStatus $chequeStatus = ChequeStatus::Received): Payment {
            return Payment::query()->create([
                'order_id' => $order->id,
                'method' => PaymentMethod::Cheque,
                'status' => $status,
                'amount_rial' => $amount,
                'cheque_number' => (string) random_int(1000, 999999),
                'cheque_due_date' => now()->addMonth()->toDateString(),
                'cheque_status' => $chequeStatus,
                'reject_reason' => $status === PaymentStatus::Rejected ? 'x' : null,
                'reviewed_at' => $status === PaymentStatus::Pending ? null : now(),
            ]);
        };
    });

    it('turns an order with live cheque payments into a cheque order, capped at its total', function (): void {
        $order = placeTestOrder()['order'];
        ($this->legacy)($order, 3_000_000, PaymentStatus::Approved);
        ($this->legacy)($order, 2_000_000, PaymentStatus::Pending);
        ($this->legacy)($order, 9_000_000, PaymentStatus::Rejected, ChequeStatus::Bounced);

        ($this->run)();

        $fresh = $order->fresh()->load('lines');

        expect($fresh->payment_mode->value)->toBe('cheque')
            ->and($fresh->cheque_portion_rial)->toBe(5_000_000)
            ->and($fresh->cheque_max_days)->toBe(365)
            ->and($fresh->lines->first()->price_type->value)->toBe('cash');
    });

    it('caps the portion at the order total and leaves other orders alone', function (): void {
        $over = placeTestOrder()['order'];
        ($this->legacy)($over, $over->total_rial, PaymentStatus::Approved);
        ($this->legacy)($over, 500_000, PaymentStatus::Pending);

        $plain = placeTestOrder()['order'];
        ($this->legacy)($plain, 1_000_000, PaymentStatus::Rejected, ChequeStatus::Bounced);

        $untouched = placeTestOrder()['order'];

        ($this->run)();

        expect($over->fresh()->cheque_portion_rial)->toBe($over->total_rial)
            ->and($plain->fresh()->payment_mode->value)->toBe('cash')
            ->and($untouched->fresh()->payment_mode->value)->toBe('cash');
    });

    it('is safe to run twice and on an empty database', function (): void {
        ($this->run)();

        $order = placeTestOrder()['order'];
        ($this->legacy)($order, 1_000_000, PaymentStatus::Approved);

        ($this->run)();
        ($this->run)();

        expect($order->fresh()->cheque_portion_rial)->toBe(1_000_000);
    });
});

describe('cheques as open work', function (): void {
    it('counts an uncleared cheque only from a few days before its due date', function (): void {
        $admin = User::factory()->staff()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $this->actingAs($admin);
        app(Settings::class)->set('cheque.due_soon_days', 7);

        $order = placeTestOrder()['order'];
        $order->group->update(['allow_cheque' => true]);
        $order = makeChequeOrder($order, 4_000_000, 60);

        $far = ($this->cheque)($order, 2_000_000, 40);
        $this->review->approve($far);

        $soon = fn () => $this->getJson('/api/v1/admin/orders?cheque_due_soon=1')->assertOk()->json('meta.total');

        // ۴۰ روز مانده: هنوز کاری نیست، ولی «چک نقد نشده» هست.
        expect($soon())->toBe(0)
            ->and($this->getJson('/api/v1/admin/orders?uncleared_cheque=1')->json('meta.total'))->toBe(1);

        $near = ($this->cheque)($order, 2_000_000, 5);
        $this->review->approve($near);

        expect($soon())->toBe(1);
    });
});
