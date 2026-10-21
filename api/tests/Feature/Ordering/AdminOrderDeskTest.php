<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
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

/**
 * ثبت سفارش توسط ادمین به‌جای مشتری — روی سبد و سفارش خود مشتری.
 *
 * قیمت نقد ۱,۰۰۰,۰۰۰ و قیمت چکی ۱,۲۰۰,۰۰۰ در ۶۰ روز (۲۰٪)؛ سبد ۲ عدد.
 * پس سقف سبد ۶۰ روز است و مدت ۹۰ روز یعنی ۳۰٪ به‌عنوان نرخ پیشنهادی.
 *
 * @see docs/ADMIN_ORDER_DESK.md
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $group = CustomerGroup::factory()->allowingCheque()->create();
    $level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(10_000_000)->create();

    $this->customer = Customer::factory()->inGroup($group)->create([
        'level_id' => $level->id,
        'level_locked' => true,
    ]);

    $owner = Owner::factory()->core(100)->create();

    $this->product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'status' => ProductStatus::Active,
        'base_price_rial' => 1_000_000,
        'base_cheque_price_rial' => 1_200_000,
        'base_cheque_max_days' => 60,
    ]);

    StockLot::factory()->of($this->product)->ownedBy($owner)->holding(500)->create(['unit_cost_rial' => 500_000]);

    $this->base = "/api/v1/admin/order-desk/{$this->customer->id}";

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    };

    $this->fillCart = function (int $qty = 2): Cart {
        $cart = Cart::query()->firstOrCreate(
            ['customer_id' => $this->customer->id],
            ['last_activity_at' => now()],
        );
        $cart->items()->delete();

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'item_type' => 'product',
            'item_id' => $this->product->id,
            'qty' => $qty,
        ]);

        return $cart;
    };

    $this->cheques = fn (int $total, int $firstDays, int $secondDays): array => [
        ['amount_rial' => intdiv($total, 2), 'due_date' => now()->addDays($firstDays)->toDateString(), 'sayad_id' => '1000000000000001', 'bank' => 'ملی'],
        ['amount_rial' => $total - intdiv($total, 2), 'due_date' => now()->addDays($secondDays)->toDateString(), 'sayad_id' => '1000000000000002', 'bank' => 'ملی'],
    ];
});

describe('access', function (): void {
    it('keeps the desk behind orders.create_for_customer', function (): void {
        ($this->asRole)(Roles::ACCOUNTANT);

        $this->getJson($this->base)->assertForbidden();
    });

    it('lets a sales manager in but not past the cheque limits', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $this->getJson($this->base)->assertOk()->assertJsonPath('data.can_exceed', false);

        $this->postJson("{$this->base}/preview", ['payment_mode' => 'cheque', 'exceed' => true])->assertForbidden();
    });
});

describe('the customer cart', function (): void {
    it('continues the cart the customer left half-filled', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)(3);

        $response = $this->getJson($this->base)->assertOk();

        expect($response->json('data.cart.lines'))->toHaveCount(1)
            ->and($response->json('data.cart.lines.0.qty'))->toBe(3)
            ->and($response->json('data.customer.id'))->toBe($this->customer->id);
    });

    it('builds a cart from nothing, priced for the customer group', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);

        expect(Cart::query()->where('customer_id', $this->customer->id)->exists())->toBeFalse();

        $response = $this->postJson("{$this->base}/cart/items", [
            'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 2,
        ])->assertOk();

        expect($response->json('data.cart.lines.0.qty'))->toBe(2)
            ->and(Cart::query()->where('customer_id', $this->customer->id)->first()->items)->toHaveCount(1);

        $itemId = $response->json('data.cart.lines.0.id');

        $this->putJson("{$this->base}/cart/items/{$itemId}", ['qty' => 5])
            ->assertOk()->assertJsonPath('data.cart.lines.0.qty', 5);

        $this->deleteJson("{$this->base}/cart/items/{$itemId}")
            ->assertOk()->assertJsonPath('data.cart.lines', []);
    });

    it('refuses to touch a row that belongs to another customers cart', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);

        $other = Customer::factory()->create();
        $otherCart = Cart::query()->create(['customer_id' => $other->id, 'last_activity_at' => now()]);
        $row = CartItem::query()->create([
            'cart_id' => $otherCart->id, 'item_type' => 'product', 'item_id' => $this->product->id, 'qty' => 1,
        ]);

        ($this->fillCart)();

        $this->deleteJson("{$this->base}/cart/items/{$row->id}")->assertUnprocessable();
        expect(CartItem::query()->whereKey($row->id)->exists())->toBeTrue();
    });

    it('finds items for the customer with their own price', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);

        $response = $this->getJson("{$this->base}/items?q=".urlencode($this->product->name))->assertOk();

        expect($response->json('data.items.0.item_id'))->toBe($this->product->id)
            ->and($response->json('data.items.0.unit_price_rial'))->toBe(1_000_000);
    });
});

describe('placing an order for the customer', function (): void {
    it('places a cash order from the customers cart and records who did it', function (): void {
        $admin = ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $response = $this->postJson("{$this->base}/orders", ['payment_mode' => 'cash'])->assertCreated();

        $order = Order::query()->firstOrFail();

        expect($order->customer_id)->toBe($this->customer->id)
            ->and($order->placed_by_user_id)->toBe($admin->id)
            ->and($order->beyond_standard)->toBeFalse()
            ->and($order->stage)->toBe(OrderStage::AwaitingPayment)
            ->and($response->json('data.order.number'))->toBe($order->number)
            ->and(Cart::query()->where('customer_id', $this->customer->id)->first()->items)->toHaveCount(0);
    });

    it('places a standard cheque order with cheques inside the limits and needs no confirmation', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $preview = $this->postJson("{$this->base}/preview", ['payment_mode' => 'cheque'])->assertOk();

        expect($preview->json('data.preview.ok'))->toBeTrue()
            ->and($preview->json('data.preview.notes'))->toBe([])
            ->and($preview->json('data.preview.term_days'))->toBe(60);

        $portion = $preview->json('data.preview.cheque_portion_rial');

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque',
            'cheque_portion_rial' => $portion,
            'cheques' => ($this->cheques)($portion, 30, 60),
        ])->assertCreated();

        $order = Order::query()->firstOrFail();

        expect($order->beyond_standard)->toBeFalse()
            ->and($order->cheque_term_days)->toBe(60)
            ->and($order->stage)->toBe(OrderStage::PaymentReview)
            ->and(Payment::query()->where('order_id', $order->id)->count())->toBe(2);
    });

    it('refuses a term past the ceiling without the exceed permission', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'cheque_term_days' => 90,
        ])->assertOk();

        expect($preview->json('data.preview.ok'))->toBeFalse()
            ->and($preview->json('data.preview.error'))->toContain('حداکثر');

        $this->postJson("{$this->base}/orders", ['payment_mode' => 'cheque', 'cheque_term_days' => 90])
            ->assertUnprocessable();
    });
});

describe('going past the standard', function (): void {
    beforeEach(function (): void {
        ($this->asRole)(Roles::SUPER_ADMIN);
        ($this->fillCart)();
    });

    it('suggests a markup in proportion to the longer term and warns', function (): void {
        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'cheque_term_days' => 90, 'exceed' => true,
        ])->assertOk();

        expect($preview->json('data.preview.ok'))->toBeTrue()
            ->and($preview->json('data.preview.needs_confirmation'))->toBeTrue()
            ->and($preview->json('data.preview.term_days'))->toBe(90)
            // ۲۰٪ در ۶۰ روز ⟵ ۳۰٪ در ۹۰ روز
            ->and(round((float) $preview->json('data.preview.markup_percent'), 2))->toBe(30.0)
            ->and($preview->json('data.preview.notes.0'))->toContain('90')
            ->and($preview->json('data.preview.total_rial'))->toBeGreaterThan(2_400_000);
    });

    it('does not place a beyond-standard order until the admin confirms', function (): void {
        $response = $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'cheque_term_days' => 90, 'exceed' => true,
        ])->assertUnprocessable();

        expect($response)->toBeApiError(ErrorCode::BEYOND_STANDARD_UNCONFIRMED, 422);
        expect($response->json('meta.notes'))->not->toBeEmpty()
            ->and(Order::query()->count())->toBe(0);
    });

    it('places it once confirmed and stamps the order with the warnings', function (): void {
        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'cheque_term_days' => 90, 'exceed' => true,
        ])->json('data.preview');

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque',
            'cheque_term_days' => 90,
            'cheque_portion_rial' => $preview['cheque_portion_rial'],
            'exceed' => true,
            'confirmed' => true,
            'cheques' => ($this->cheques)($preview['cheque_portion_rial'], 45, 90),
        ])->assertCreated()->assertJsonPath('data.order.beyond_standard', true);

        $order = Order::query()->firstOrFail();

        expect($order->cheque_term_days)->toBe(90)
            ->and($order->cheque_max_days)->toBe(90)
            ->and($order->beyond_standard)->toBeTrue()
            ->and($order->beyond_notes)->not->toBeEmpty()
            ->and($order->total_rial)->toBe($preview['total_rial']);
    });

    it('lets the admin set the markup by hand and says so', function (): void {
        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true, 'markup_percent' => 25,
        ])->assertOk()->json('data.preview');

        expect($preview['needs_confirmation'])->toBeTrue()
            ->and((float) $preview['markup_percent'])->toBe(25.0)
            // ۲ عدد ۱,۰۰۰,۰۰۰ با ۲۵٪ افزوده
            ->and($preview['items_gross_rial'])->toBeGreaterThanOrEqual(2_500_000)
            ->and(implode(' ', $preview['notes']))->toContain('25');
    });

    it('lets the portion go past the cheque credit and names the excess', function (): void {
        $this->customer->level->update(['cheque_limit_rial' => 1_000_000]);

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true, 'cheque_portion_rial' => 2_400_000,
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeTrue()
            ->and($preview['cheque_portion_rial'])->toBe(2_400_000)
            ->and(implode(' ', $preview['notes']))->toContain('بالاتر از اعتبار چکی');

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'exceed' => true, 'confirmed' => true, 'cheque_portion_rial' => 2_400_000,
        ])->assertCreated();

        expect(Order::query()->firstOrFail()->cheque_portion_rial)->toBe(2_400_000);
    });

    it('warns about cheque dates past the standard even before the details are typed', function (): void {
        $portion = $this->postJson("{$this->base}/preview", ['payment_mode' => 'cheque'])
            ->json('data.preview.cheque_portion_rial');

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque',
            'exceed' => true,
            'cheque_portion_rial' => $portion,
            'cheques' => [
                ['amount_rial' => intdiv($portion, 2), 'due_date' => now()->addDays(30)->toDateString()],
                ['amount_rial' => $portion - intdiv($portion, 2), 'due_date' => now()->addDays(120)->toDateString()],
            ],
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeTrue()
            ->and($preview['needs_confirmation'])->toBeTrue()
            ->and(implode(' ', $preview['notes']))->toContain('رأس')->toContain('سررسید');
    });

    it('shows who placed the order and why it is beyond standard on the order itself', function (): void {
        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'cheque_term_days' => 90, 'exceed' => true, 'confirmed' => true,
        ])->assertCreated();

        $order = Order::query()->firstOrFail();

        $this->getJson("/api/v1/admin/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.order.beyond_standard', true)
            ->assertJsonPath('data.order.placed_by_name', User::query()->find($order->placed_by_user_id)->displayName());
    });

    it('suggests the remaining credit as the cheque portion even when exceeding is allowed', function (): void {
        $this->customer->level->update(['cheque_limit_rial' => 1_000_000]);

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true,
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeTrue()
            ->and($preview['cheque_portion_rial'])->toBe(1_000_000)
            ->and($preview['needs_confirmation'])->toBeFalse();
    });

    it('makes the whole order cheque at the current term and markup, leaving no cash share', function (): void {
        $this->customer->level->update(['cheque_limit_rial' => 1_000_000]);

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true, 'cheque_term_days' => 90, 'cheque_portion_all' => true,
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeTrue()
            ->and($preview['cash_portion_rial'])->toBe(0)
            ->and($preview['cheque_portion_rial'])->toBe($preview['total_rial']);
    });

    it('still blocks a group that is not allowed cheques at all', function (): void {
        $this->customer->group->update(['allow_cheque' => false]);

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true,
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeFalse();
    });

    it('is not asked to confirm when exceed is on but nothing goes past the standard', function (): void {
        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'exceed' => true,
        ])->assertOk()->json('data.preview');

        expect($preview['ok'])->toBeTrue()
            ->and($preview['needs_confirmation'])->toBeFalse();
    });
});

describe('cash payments at placement', function (): void {
    it('records a receipt with the order and sends it to review', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $total = $this->postJson("{$this->base}/preview", ['payment_mode' => 'cash'])->json('data.preview.total_rial');

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cash',
            'payments' => [['method' => 'receipt', 'amount_rial' => $total, 'reference' => '123456']],
        ])->assertCreated();

        $order = Order::query()->firstOrFail();

        expect(Payment::query()->where('order_id', $order->id)->count())->toBe(1)
            ->and(Payment::query()->first()->amount_rial)->toBe($total)
            ->and($order->fresh()->stage)->toBe(OrderStage::PaymentReview);
    });

    it('places nothing when a payment is over the debt', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $total = $this->postJson("{$this->base}/preview", ['payment_mode' => 'cash'])->json('data.preview.total_rial');

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cash',
            'payments' => [['method' => 'receipt', 'amount_rial' => $total + 1]],
        ])->assertUnprocessable();

        expect(Order::query()->count())->toBe(0)
            ->and(Cart::query()->where('customer_id', $this->customer->id)->first()->items)->toHaveCount(1);
    });

    it('takes the cash share of a mixed order but not more', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $preview = $this->postJson("{$this->base}/preview", [
            'payment_mode' => 'cheque', 'cheque_portion_rial' => 1_000_000,
        ])->assertOk()->json('data.preview');

        $cash = $preview['cash_portion_rial'];

        expect($cash)->toBeGreaterThan(0);

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'cheque_portion_rial' => 1_000_000,
            'payments' => [['method' => 'card_transfer', 'amount_rial' => $cash + 1, 'card_last4' => '1234']],
        ])->assertUnprocessable();

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'cheque_portion_rial' => 1_000_000,
            'payments' => [['method' => 'card_transfer', 'amount_rial' => $cash, 'card_last4' => '1234']],
        ])->assertCreated();

        expect(Payment::query()->sum('amount_rial'))->toEqual($cash);
    });

    it('asks for the last four card digits on a card transfer', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();

        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cash',
            'payments' => [['method' => 'card_transfer', 'amount_rial' => 1_000_000]],
        ])->assertUnprocessable();

        expect(Order::query()->count())->toBe(0);
    });
});

describe('continuing an unfinished order', function (): void {
    it('lists the order waiting for payment on the desk', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        ($this->fillCart)();
        $this->postJson("{$this->base}/orders", ['payment_mode' => 'cash'])->assertCreated();

        $response = $this->getJson($this->base)->assertOk();

        expect($response->json('data.open_orders'))->toHaveCount(1)
            ->and($response->json('data.open_orders.0.outstanding_rial'))->toBeGreaterThan(0);
    });

    it('accepts a later cheque beyond the order term only with exceed', function (): void {
        ($this->asRole)(Roles::SUPER_ADMIN);
        ($this->fillCart)();

        $preview = $this->postJson("{$this->base}/preview", ['payment_mode' => 'cheque'])->json('data.preview');
        $this->postJson("{$this->base}/orders", [
            'payment_mode' => 'cheque', 'cheque_portion_rial' => $preview['cheque_portion_rial'],
        ])->assertCreated();

        $order = Order::query()->firstOrFail();
        $cheque = fn (bool $exceed) => app(RecordPayment::class)($order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => 500_000,
            'cheque_number' => '77'.random_int(100, 999),
            'cheque_due_date' => now()->addDays(120)->toDateString(),
        ], null, $exceed);

        expect(fn () => $cheque(false))->toThrow(ApiException::class)
            ->and($cheque(true)->exists)->toBeTrue();
    });
});
