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
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;
use function Tests\Feature\Ordering\setShipBeforeCheque;

/**
 * سفارش چکی: پرداخت‌ها، ارسال، فروشگاه و API، و مایگریشن داده.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
beforeEach(function (): void {
    $this->withCredentials();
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

    it('reads the permission from the customer level and ignores the group column', function (): void {
        // گروه می‌گوید آری، سطح می‌گوید نه ⟵ بسته.
        $this->order->group->update(['ship_before_cheque_clears' => true]);
        setShipBeforeCheque($this->order, false);

        try {
            ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال', allowUnclearedCheque: true);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
        }
    });

    it('lets a level that allows it ship, with explicit confirmation', function (): void {
        $this->order->group->update(['ship_before_cheque_clears' => false]);
        setShipBeforeCheque($this->order, true);

        $shipped = ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال', allowUnclearedCheque: true);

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

        $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
        CartItem::query()->create(['cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 2]);

        Sanctum::actingAs($this->customer->user);
    });

    it('quotes cash and cheque totals, eligibility and term for the customer', function (): void {
        $quote = $this->getJson('/api/v1/shop/checkout')->assertOk()->json('data.cheque');

        expect($quote['cash_total_rial'])->toBe(2_000_000)
            ->and($quote['cheque_total_rial'])->toBe(2_400_000)
            ->and($quote['eligible'])->toBeTrue()
            ->and($quote['reason'])->toBeNull()
            ->and($quote['available_limit_rial'])->toBe(10_000_000)
            ->and($quote['max_cheque_days'])->toBe(60)
            ->and($quote['max_portion_rial'])->toBe(2_400_000)
            ->and($quote['lines'][0]['cheque_available'])->toBeTrue();

        $cart = $this->getJson('/api/v1/shop/cart')->assertOk()->json('data.cart');
        expect($cart['cheque']['cheque_total_rial'])->toBe(2_400_000)
            ->and($cart['totals']['total_rial'])->toBe(2_000_000);
    });

    it('has a null cheque total when a line has no cheque price', function (): void {
        $this->product->update(['base_cheque_price_rial' => null, 'base_cheque_max_days' => null]);

        $quote = $this->getJson('/api/v1/shop/checkout')->json('data.cheque');

        expect($quote['cheque_total_rial'])->toBeNull()
            ->and($quote['lines'][0]['cheque_available'])->toBeFalse();
    });

    it('places a cheque order through the checkout endpoint', function (): void {
        $response = $this->postJson('/api/v1/shop/checkout', [
            'payment_mode' => 'cheque',
            'cheque_portion_rial' => 1_000_000,
        ])->assertCreated();

        expect($response->json('data.order.payment_mode'))->toBe('cheque')
            ->and($response->json('data.order.total_rial'))->toBe(2_400_000)
            ->and($response->json('data.order.cheque_max_days'))->toBe(60);

        $order = Order::query()->sole();
        $account = $this->getJson("/api/v1/account/orders/{$order->id}")->assertOk();

        expect($account->json('data.order.cheque_exposure_rial'))->toBe(1_000_000)
            ->and($account->json('data.order.lines.0.price_type'))->toBe('cheque');

        $after = $this->getJson('/api/v1/shop/cart')->json('data.cart.cheque');
        expect($after['available_limit_rial'])->toBe(9_000_000);
    });

    it('rejects an oversized portion at the endpoint', function (): void {
        $this->postJson('/api/v1/shop/checkout', [
            'payment_mode' => 'cheque',
            'cheque_portion_rial' => 3_000_000,
        ])->assertStatus(422)->assertJsonPath('code', ErrorCode::CHEQUE_LIMIT_EXCEEDED);
    });

    it('hides cheque prices from a customer with an unsettled bounced cheque', function (): void {
        $this->postJson('/api/v1/shop/checkout', [
            'payment_mode' => 'cheque',
            'cheque_portion_rial' => 1_000_000,
        ])->assertCreated();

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

        $cart = Cart::query()->where('customer_id', $this->customer->id)->first();
        CartItem::query()->create(['cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1]);

        $quote = $this->getJson('/api/v1/shop/cart')->json('data.cart.cheque');
        expect($quote['eligible'])->toBeFalse()
            ->and($quote['reason'])->toBe('bounced_unsettled')
            ->and($quote['cheque_total_rial'])->toBeNull();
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
