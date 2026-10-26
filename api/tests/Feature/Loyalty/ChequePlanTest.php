<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\Roles;
use App\Domain\Ordering\ChequeTerms;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\ChequeStep;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Pricing\ChequePlan;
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
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

use function Tests\Feature\Ordering\deliveryAddressId;

/**
 * قیمت چکی روزشمار، رأس سبد، چند چک در صفحهٔ پرداخت و مراحل بررسی چک.
 *
 * مثال اصلی همان مثال پلن است: کالای A ۱۰ میلیون (سقف ۳۰ روز، ۳٪ ماهانه)
 * و کالای B ۲۰ میلیون (سقف ۶۰ روز، ۴٪ ماهانه)، هر دو چکی در سقف خودشان →
 * رأس سبد ۵۰ روز.
 *
 * @see docs/CHEQUE_PLAN.md
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    Date::setTestNow('2026-10-20 10:00:00');

    $this->group = CustomerGroup::factory()->allowingCheque()->create();
    $level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(100_000_000)->create();
    $this->customer = Customer::factory()->inGroup($this->group)->create([
        'level_id' => $level->id,
        'level_locked' => true,
    ]);

    $owner = Owner::factory()->core(100)->create();

    $make = function (int $cash, int $days, float $monthly) use ($owner): Product {
        $product = Product::factory()->create([
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => $cash,
            'cheque_mode' => 'manual',
            'cheque_points' => [['day' => $days, 'percent' => $monthly * $days / 30]],
        ]);
        StockLot::factory()->of($product)->ownedBy($owner)->holding(50)->create();

        return $product;
    };

    $this->a = $make(10_000_000, 30, 3);
    $this->b = $make(20_000_000, 60, 4);

    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    $this->rowA = CartItem::query()->create(['cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $this->a->id, 'qty' => 1, 'payment_type' => 'cheque', 'cheque_days' => 30]);
    $this->rowB = CartItem::query()->create(['cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $this->b->id, 'qty' => 1, 'payment_type' => 'cheque', 'cheque_days' => 60]);

    // مدت چکِ یک ردیف، از همان راهی که سبد عوضش می‌کند.
    $this->days = fn (CartItem $row, int $days) => $this->putJson("/api/v1/shop/cart/items/{$row->id}", ['cheque_days' => $days]);

    $this->sayad = 1000000000000000;
    $this->cheque = fn (int $amount, int $inDays) => [
        'amount_rial' => $amount,
        'due_date' => now('Asia/Tehran')->addDays($inDays)->toDateString(),
        'sayad_id' => (string) ++$this->sayad,
        'bank' => 'ملت',
        'image' => UploadedFile::fake()->image('cheque.jpg', 800, 400),
    ];

    // چک‌ها عکس دارند، پس درخواست multipart است و نه JSON.
    $this->checkout = fn (array $data) => $this->post('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer), ...$data], ['Accept' => 'application/json']);

    Storage::fake('media');
    Storage::fake('private');

    $this->ship = app(Settings::class)->int('shipping.flat_rial');

    Sanctum::actingAs($this->customer->user);
});

afterEach(fn () => Date::setTestNow());

describe('the rules', function (): void {
    it('weights the cart ceiling by amount and scales each line toward its own cap', function (): void {
        expect(ChequeTerms::lineDays(30, 50, 50))->toBe(30)
            ->and(ChequeTerms::lineDays(60, 50, 50))->toBe(60)
            ->and(ChequeTerms::lineDays(30, 25, 50))->toBe(15)
            ->and(ChequeTerms::lineDays(60, 25, 50))->toBe(30)
            ->and(ChequeTerms::lineDays(60, 0, 50))->toBe(0);
    });

    it('opens the window for the next cheque when an earlier one is given', function (): void {
        // ۳۱٫۹ میلیون، رأس ۵۰؛ چک اول ۱۵ میلیون در روز ۳۰ → دوم ۱۶٫۹ میلیون تا روز ۶۷
        $window = ChequeTerms::nextWindow(31_900_000, 50, [['amount' => 15_000_000, 'day' => 30]], 365);

        expect($window)->toBe(['remaining' => 16_900_000, 'latest_day' => 67]);

        // سقف تک‌چک، پنجره را می‌بندد.
        expect(ChequeTerms::nextWindow(31_900_000, 50, [['amount' => 28_000_000, 'day' => 40]], 60)['latest_day'])->toBe(60);
    });
});

describe('cart quote', function (): void {
    it('prices each line at its own day and takes the amount-weighted term', function (): void {
        $cart = $this->getJson('/api/v1/shop/cart')->assertOk()->json('data.cart');
        $quote = $cart['cheque'];

        // A با ۳۰ روز (۳٪) و B با ۶۰ روز (۸٪)؛ رأس (۱۰٫۳×۳۰ + ۲۱٫۶×۶۰) ÷ ۳۱٫۹ = ۵۰٫۳ → ۵۰
        expect($quote['has_cheque'])->toBeTrue()
            ->and($quote['total_rial'])->toBe(10_300_000 + 21_600_000 + $this->ship)
            ->and($quote['cheque_portion_rial'])->toBe(10_300_000 + 21_600_000 + $this->ship)
            ->and($quote['cash_portion_rial'])->toBe(0)
            ->and($quote['term_days'])->toBe(50)
            ->and($quote['single_max_days'])->toBe(60)
            ->and($cart['lines'][0]['payment_type'])->toBe('cheque')
            ->and($cart['lines'][0]['priced_as'])->toBe('cheque')
            ->and($cart['lines'][0]['cheque_days'])->toBe(30)
            ->and($cart['lines'][0]['gross_rial'])->toBe(10_300_000)
            ->and($cart['lines'][0]['cheque_plan']['cash_unit_rial'])->toBe(10_000_000)
            ->and($cart['lines'][0]['cheque_plan']['points'][0]['day'])->toBe(30);
    });

    it('moves the term when one line gets another day', function (): void {
        ($this->days)($this->rowB, 30)->assertOk();

        // A ۳۰ روز ۱۰٫۳ و B ۳۰ روز ۲۰٫۸ → رأس ۳۰
        $quote = $this->getJson('/api/v1/shop/cart')->json('data.cart.cheque');

        expect($quote['term_days'])->toBe(30)
            ->and($quote['total_rial'])->toBe(10_300_000 + 20_800_000 + $this->ship);
    });
});

describe('checkout with cheques', function (): void {
    it('prices the order at the days of its lines and records the cheques for review', function (): void {
        ($this->days)($this->rowA, 15)->assertOk();
        ($this->days)($this->rowB, 30)->assertOk();

        // A با ۱۵ روز (۱٫۵٪)، B با ۳۰ روز (۴٪)؛ رأس ۲۵
        $total = 10_150_000 + 20_800_000;

        $response = ($this->checkout)([
            'cheques' => [($this->cheque)(15_000_000, 10), ($this->cheque)($total - 15_000_000 + $this->ship, 38)],
        ])->assertCreated();

        $order = Order::query()->sole();

        expect($response->json('data.order.payment_mode'))->toBe('cheque')
            ->and($response->json('data.order.cheque_term_days'))->toBe(25)
            ->and($order->items_gross_rial)->toBe($total)
            ->and($order->lines->pluck('cheque_days')->sort()->values()->all())->toBe([15, 30])
            ->and($order->stage)->toBe(OrderStage::PaymentReview)
            ->and(Payment::query()->count())->toBe(2)
            ->and(Payment::query()->first()->cheque_step)->toBe(ChequeStep::Submitted)
            ->and(Payment::query()->first()->status)->toBe(PaymentStatus::Pending);
    });

    it('refuses cheques whose weighted day is later than the term', function (): void {
        ($this->days)($this->rowA, 15)->assertOk();
        ($this->days)($this->rowB, 30)->assertOk();

        $total = 10_150_000 + 20_800_000 + $this->ship;

        ($this->checkout)([
            'cheques' => [($this->cheque)(15_000_000, 20), ($this->cheque)($total - 15_000_000, 40)],
        ])->assertUnprocessable()->assertJsonPath('errors.cheques.0', 'رأس چک‌ها از تاریخ تسویه دیرتر است.');

        expect(Order::query()->count())->toBe(0);
    });

    it('takes the address id as text in a multipart request and stores the photos', function (): void {
        $address = $this->customer->addresses()->create([
            'province' => 'تهران', 'city' => 'تهران', 'address' => 'خیابان آزمایشی', 'is_default' => true,
        ]);

        ($this->checkout)([
            'address_id' => (string) $address->id,
            'cheques' => [($this->cheque)(10_300_000 + 21_600_000 + $this->ship, 50)],
        ])->assertCreated();

        expect(Order::query()->sole()->address_id)->toBe($address->id)
            ->and(Payment::query()->sole()->media_id)->not->toBeNull();
    });

    it('requires a photo of every cheque', function (): void {
        $cheque = ($this->cheque)(10_300_000 + 21_600_000 + $this->ship, 50);
        unset($cheque['image']);

        ($this->checkout)(['cheques' => [$cheque]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cheques.0.image' => 'عکس چک را بارگذاری کنید.']);
    });

    it('refuses cheques that do not add up to the cheque portion', function (): void {
        ($this->checkout)([
            'cheques' => [($this->cheque)(1_000_000, 10)],
        ])->assertUnprocessable();

        expect(Order::query()->count())->toBe(0);
    });

    it('refuses a cheque beyond the single cap', function (): void {
        $total = 10_300_000 + 21_600_000 + $this->ship;

        ($this->checkout)([
            'cheques' => [($this->cheque)($total - 1_000_000, 45), ($this->cheque)(1_000_000, 61)],
        ])->assertUnprocessable();

        expect(Order::query()->count())->toBe(0);
    });
});

describe('selection step', function (): void {
    it('snaps to multiples of the step and always allows the cap', function (): void {
        expect(ChequePlan::allowsDay(30, 30, 50))->toBeTrue()
            ->and(ChequePlan::allowsDay(50, 30, 50))->toBeTrue()
            ->and(ChequePlan::allowsDay(45, 30, 50))->toBeFalse()
            ->and(ChequePlan::allowsDay(0, 30, 50))->toBeTrue()
            ->and(ChequePlan::snap(38, 30, 50))->toBe(30)
            ->and(ChequePlan::snap(46, 30, 50))->toBe(50)
            ->and(ChequePlan::snap(7, 10, 60))->toBe(10);
    });

    it('snaps each line to its own step and cap', function (): void {
        $this->a->update(['cheque_step' => 10]);
        $this->b->update(['cheque_step' => 30]);

        ($this->days)($this->rowA, 17)->assertOk();
        ($this->days)($this->rowB, 200)->assertOk();

        $lines = $this->getJson('/api/v1/shop/cart')->json('data.cart.lines');

        expect($lines[0]['cheque_days'])->toBe(20)
            ->and($lines[0]['cheque_plan']['step'])->toBe(10)
            ->and($lines[1]['cheque_days'])->toBe(60);
    });

    it('falls back to the default step from settings', function (): void {
        app(Settings::class)->set('cheque.default_step', 15);

        expect($this->getJson('/api/v1/shop/cart')->json('data.cart.lines.0.cheque_plan.step'))->toBe(15);
    });
});

describe('review steps', function (): void {
    beforeEach(function (): void {
        $total = 10_300_000 + 21_600_000 + $this->ship;

        ($this->checkout)([
            'cheques' => [($this->cheque)($total, 50)],
        ])->assertCreated();

        $this->payment = Payment::query()->sole();
        $this->order = Order::query()->sole();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(Roles::SUPER_ADMIN);
    });

    it('walks the steps, approves the payment at the configured step and logs who did it', function (): void {
        app(Settings::class)->set('cheque.approve_at', 'sayad');
        Sanctum::actingAs($this->admin);

        $url = "/api/v1/admin/payments/{$this->payment->id}/cheque-step";

        $this->postJson($url, ['decision' => 'approve'])->assertOk()
            ->assertJsonPath('data.payment.review.stage', 'terms_approved');
        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);

        $this->postJson($url, ['decision' => 'approve'])->assertOk()
            ->assertJsonPath('data.payment.review.stage', 'sayad_verified');
        expect($this->payment->fresh()->status)->toBe(PaymentStatus::Approved)
            ->and($this->order->fresh()->stage)->toBe(OrderStage::Confirmed);

        $response = $this->postJson($url, ['decision' => 'approve'])->assertOk();

        expect($response->json('data.payment.review.stage'))->toBe('received')
            ->and($response->json('data.payment.review.events'))->toHaveCount(4)
            ->and($response->json('data.payment.review.events.2.user_name'))->toBe($this->admin->displayName());

        $this->postJson($url, ['decision' => 'approve'])->assertStatus(409);
    });

    it('needs the sayad permission for the sayad step', function (): void {
        $clerk = User::factory()->create();
        $role = Role::findOrCreate('cheque-clerk', 'web');
        $role->givePermissionTo([Permissions::PAYMENTS_VIEW, Permissions::PAYMENTS_REVIEW]);
        $clerk->assignRole($role);
        Sanctum::actingAs($clerk);

        $url = "/api/v1/admin/payments/{$this->payment->id}/cheque-step";

        $this->postJson($url, ['decision' => 'approve'])->assertOk();
        $this->postJson($url, ['decision' => 'approve'])->assertForbidden();

        $role->givePermissionTo(Permissions::CHEQUES_VERIFY_SAYAD);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->postJson($url, ['decision' => 'approve'])->assertOk();
    });

    it('rejects with a reason at any step and puts the debt back', function (): void {
        app(Settings::class)->set('cheque.approve_at', 'terms');
        Sanctum::actingAs($this->admin);

        $url = "/api/v1/admin/payments/{$this->payment->id}/cheque-step";

        $this->postJson($url, ['decision' => 'approve'])->assertOk();
        expect($this->order->fresh()->paid_rial)->toBe($this->payment->amount_rial);

        $this->postJson($url, ['decision' => 'reject'])->assertUnprocessable();
        $this->postJson($url, ['decision' => 'reject', 'reason' => 'صیادی با نام مشتری نمی‌خواند'])->assertOk()
            ->assertJsonPath('data.payment.review.stage', 'rejected');

        expect($this->order->fresh()->paid_rial)->toBe(0);
    });

    it('marks the original received when the cheque goes to the bank', function (): void {
        app(Settings::class)->set('cheque.approve_at', 'terms');
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/admin/payments/{$this->payment->id}/cheque-step", ['decision' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/payments/{$this->payment->id}/cheque", ['cheque_status' => 'deposited'])->assertOk();

        $payment = $this->payment->fresh();

        expect($payment->cheque_step)->toBe(ChequeStep::Received)
            ->and($payment->cheque_status)->toBe(ChequeStatus::Deposited)
            ->and($payment->chequeEvents()->count())->toBe(4);
    });

    it('lists unreviewed cheques in the review bucket of the cheque desk', function (): void {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/cheques?bucket=review')->assertOk()
            ->assertJsonPath('data.0.review.next_step', 'terms_approved')
            ->assertJsonPath('data.0.review.can_review', true);

        $this->getJson('/api/v1/admin/cheques?bucket=all')->assertOk()->assertJsonCount(0, 'data');
    });
});
