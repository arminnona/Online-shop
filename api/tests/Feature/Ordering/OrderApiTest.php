<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderStage;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * سفارش‌ها و پرداخت‌ها از دید API — با تأکید بر **دسترسی**.
 *
 * نگاشت دسترسی هر گذار در SPEC بخش ۱۷ است و این تست‌ها تثبیت می‌کنند
 * که پنهان کردن دکمه در فرانت تنها محافظ نیست.
 *
 * **ورود با `Sanctum::actingAs` و نه `$this->actingAs`:** عوض کردن
 * کاربر وسط یک تست با دومی از درخواست دوم به بعد ۴۰۱ می‌دهد. و اینجا
 * عوض کردن کاربر خودِ موضوع است — یک سفارش از دید چند نقش. پس همه‌جای
 * این فایل یکدست از همان راهی می‌رود که Sanctum ساخته است.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۷
 */
beforeEach(function (): void {
    $this->withCredentials();
    Storage::fake('media');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();

    $this->order = $placed['order'];
    $this->buyer = $placed['customer'];

    /** کارمندی با این نقش می‌سازد و همان لحظه واردش می‌کند. */
    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    };

    /** کاربر فعال را عوض می‌کند، بدون ساختن کاربر تازه. */
    $this->loginAs = function (User $user): void {
        Sanctum::actingAs($user);
    };
});

it('lists orders for anyone who may see them', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $response = $this->getJson('/api/v1/admin/orders');

    $response->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.number'))->toBe($this->order->number)
        ->and($response->json('data.0.is_overdue'))->toBeFalse();
});

it('filters the list down to overdue orders', function (): void {
    $this->order->update(['payment_due_at' => now()->subDay()]);

    ($this->asRole)(Roles::SALES_MANAGER);

    $response = $this->getJson('/api/v1/admin/orders?overdue=1');

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.is_overdue'))->toBeTrue();
});

it('shows the full order with its ownership ledger', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $response = $this->getJson("/api/v1/admin/orders/{$this->order->id}");

    $response->assertOk();

    expect($response->json('data.order.lines.0.allocations'))->toHaveCount(1)
        ->and($response->json('data.order.lines.0.owner_shares'))->toHaveCount(1)
        ->and($response->json('data.order.timeline'))->toHaveCount(1)
        // مرحله‌های بعدی می‌آیند تا پنل دکمه‌ها را از همین بسازد.
        ->and($response->json('data.order.next_stages'))->not->toBeEmpty();
});

it('refuses to confirm an order that still owes money, even with permission', function (): void {
    // تأیید دیگر دکمهٔ دستی ندارد — بدهی صفر نشده، حتی مدیر فروش هم
    // نمی‌تواند تأیید کند. مسیر ورود فقط تأیید پرداخت کامل است.
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", [
        'stage' => 'confirmed',
        'note' => 'تماس گرفتم',
    ])->assertStatus(409);

    expect($this->order->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});

it('confirms an order automatically once its payment is approved in full', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $create = $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => $this->order->total_rial,
    ])->assertCreated();

    $this->postJson("/api/v1/admin/payments/{$create->json('data.payment.id')}/approve")
        ->assertOk();

    expect($this->order->fresh()->stage)->toBe(OrderStage::Confirmed);
});

it('refuses a stage the role has no permission for', function (): void {
    /*
     | انباردار جمع‌آوری و بسته‌بندی می‌زند ولی سفارش را تأیید نمی‌کند.
     | این مرز سمت API است، نه فقط در پنهان کردن دکمه.
     */
    ($this->asRole)(Roles::WAREHOUSE_KEEPER);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'confirmed'])
        ->assertForbidden();

    expect($this->order->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});

it('refuses shipping to a role that only picks and packs', function (): void {
    $keeper = ($this->asRole)(Roles::WAREHOUSE_KEEPER);
    $admin = ($this->asRole)(Roles::SUPER_ADMIN);

    // تأیید دیگر با دکمه نیست: پرداخت کامل و تأییدشده خودش سفارش را
    // به «تأییدشده» می‌برد.
    $create = $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => $this->order->total_rial,
    ])->assertCreated();

    $this->postJson("/api/v1/admin/payments/{$create->json('data.payment.id')}/approve")
        ->assertOk();

    expect($this->order->fresh()->stage)->toBe(OrderStage::Confirmed);

    ($this->loginAs)($keeper);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'picking'])
        ->assertOk();

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'packing'])
        ->assertOk();

    // ارسال کار مسئول ارسال است، نه انباردار.
    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'shipped'])
        ->assertForbidden();

    // و مسئول ارسال می‌تواند.
    ($this->asRole)(Roles::SHIPPING_CLERK);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'shipped'])
        ->assertOk();

    expect($admin->id)->not->toBe($keeper->id);
});

/*
|--------------------------------------------------------------------------
| پرداخت
|--------------------------------------------------------------------------
*/

it('records and approves a payment through the API', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $create = $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => '۴٬۰۰۰٬۰۰۰',
        'reference' => '998877',
    ]);

    $create->assertCreated();

    $approve = $this->postJson(
        "/api/v1/admin/payments/{$create->json('data.payment.id')}/approve"
    );

    $approve->assertOk();

    // ارقام فارسی و جداکننده هزارگان هر دو عدد شدند.
    expect($approve->json('data.payment.order.paid_rial'))->toBe(4_000_000);
});

it('demands the four last digits for a card transfer', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'card_transfer',
        'amount_rial' => 1_000_000,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['card_last4']);
});

it('demands the cheque number and due date', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    ($this->asRole)(Roles::ACCOUNTANT);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'cheque',
        'amount_rial' => 1_000_000,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cheque_number', 'cheque_due_date']);
});

it('refuses to reject a payment without a reason', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $create = $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => 1_000_000,
    ]);

    $this->postJson("/api/v1/admin/payments/{$create->json('data.payment.id')}/reject")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
});

it('keeps the cheque status behind its own permission', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    ($this->asRole)(Roles::SUPER_ADMIN);

    $create = $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", [
        'method' => 'cheque',
        'amount_rial' => 1_000_000,
        'cheque_number' => '55',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);

    $paymentId = $create->json('data.payment.id');

    // مدیر فروش چک را مدیریت نمی‌کند.
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->postJson("/api/v1/admin/payments/{$paymentId}/cheque", ['cheque_status' => 'deposited'])
        ->assertForbidden();

    ($this->asRole)(Roles::ACCOUNTANT);

    // وضعیت بانکی فقط برای چکِ تأییدشده ثبت می‌شود.
    $this->postJson("/api/v1/admin/payments/{$paymentId}/approve")->assertOk();

    $this->postJson("/api/v1/admin/payments/{$paymentId}/cheque", ['cheque_status' => 'deposited'])
        ->assertOk();
});

/*
|--------------------------------------------------------------------------
| پنل مشتری
|--------------------------------------------------------------------------
*/

it('shows a customer only their own orders', function (): void {
    $stranger = Customer::factory()->create();

    ($this->loginAs)($stranger->user);

    $this->getJson("/api/v1/account/orders/{$this->order->id}")->assertStatus(422);

    ($this->loginAs)($this->buyer->user);

    $this->getJson("/api/v1/account/orders/{$this->order->id}")->assertOk();
});

it('hides partner profit from the customer', function (): void {
    ($this->loginAs)($this->buyer->user);

    $response = $this->getJson("/api/v1/account/orders/{$this->order->id}");

    $line = $response->json('data.order.lines.0');

    expect($line)->not->toHaveKey('allocations')
        ->and($line)->not->toHaveKey('owner_shares')
        // ولی سهم اجزا و مالیات را می‌بیند؛ در فاکتور لازم است.
        ->and($line)->toHaveKey('shares');
});

it('lets the customer upload their own receipt, amount computed automatically', function (): void {
    ($this->loginAs)($this->buyer->user);

    $response = $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'reference' => '112233',
        'document' => UploadedFile::fake()->image('receipt.jpg', 800, 600),
    ]);

    $response->assertCreated();

    $payment = Payment::query()->firstOrFail();

    // مبلغ از بدهی واقعی سفارش می‌آید، نه چیزی که مشتری بفرستد — اینجا
    // اصلاً در بدنه درخواست amount_rial نیست.
    expect($payment->amount_rial)->toBe($this->order->total_rial)
        ->and($payment->media_id)->not->toBeNull()
        ->and($this->order->fresh()->stage)->toBe(OrderStage::PaymentReview);
});

it('refuses a receipt without its document photo', function (): void {
    ($this->loginAs)($this->buyer->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'reference' => '112233',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['document']);
});

it('does not touch available credit unless the customer ticks use_credit', function (): void {
    CreditEntry::query()->create([
        'customer_id' => $this->buyer->id,
        'order_line_id' => $this->order->lines->first()->id,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => $this->order->total_rial + 3_000_000,
    ]);

    ($this->loginAs)($this->buyer->user);

    // بدون تیک use_credit، اعتبار دست‌نخورده می‌ماند و کل بدهی با روش
    // انتخابی پرداخت می‌شود (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
    $response = $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'document' => UploadedFile::fake()->image('receipt.jpg', 800, 600),
    ]);

    $response->assertCreated();
    expect($response->json('data.credit_payment'))->toBeNull();

    $payment = Payment::query()->firstOrFail();

    expect($payment->amount_rial)->toBe($this->order->total_rial)
        ->and((int) $this->buyer->creditEntries()->where('status', 'available')->sum('amount_rial'))
        ->toBe($this->order->total_rial + 3_000_000);
});

it('applies the customer own available credit only when use_credit is ticked', function (): void {
    $credit = $this->order->total_rial + 3_000_000;

    CreditEntry::query()->create([
        'customer_id' => $this->buyer->id,
        'order_line_id' => $this->order->lines->first()->id,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => $credit,
    ]);

    ($this->loginAs)($this->buyer->user);

    // بدهی سفارش از مانده اعتبار کمتر است؛ پس اصلاً روشی لازم نیست.
    $response = $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'use_credit' => true,
    ]);

    $response->assertCreated();
    expect($response->json('data.credit_payment.status'))->toBe('approved')
        ->and($response->json('data.remainder_payment'))->toBeNull();

    // پرداخت با اعتبار همان لحظه تأییدشده است؛ مبلغ پرداخت‌شده سفارش
    // بی‌نیاز به تأیید حسابدار بالا می‌رود.
    expect($this->order->fresh()->paid_rial)->toBe($this->order->total_rial)
        ->and((int) $this->buyer->creditEntries()->where('status', 'available')->sum('amount_rial'))
        ->toBe($credit - $this->order->total_rial);
});

it('covers part of the order with ticked credit and demands a method for the rest', function (): void {
    CreditEntry::query()->create([
        'customer_id' => $this->buyer->id,
        'order_line_id' => $this->order->lines->first()->id,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => 1_000_000,
    ]);

    ($this->loginAs)($this->buyer->user);

    // بدون روش برای باقیمانده، رد می‌شود — ولی اعتبار خرج نشده باشد.
    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", ['use_credit' => true])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['method']);

    expect((int) $this->buyer->creditEntries()->where('status', 'available')->sum('amount_rial'))
        ->toBe(1_000_000);

    $response = $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'use_credit' => true,
        'method' => 'receipt',
        'document' => UploadedFile::fake()->image('receipt.jpg', 800, 600),
    ]);

    $response->assertCreated();

    $remainderPayment = Payment::query()->where('method', 'receipt')->firstOrFail();

    expect($response->json('data.credit_payment.status'))->toBe('approved')
        ->and($remainderPayment->amount_rial)->toBe($this->order->total_rial - 1_000_000)
        ->and((int) $this->buyer->creditEntries()->where('status', 'available')->sum('amount_rial'))
        ->toBe(0);
});

it('will not let a customer pay for someone else order', function (): void {
    $stranger = Customer::factory()->create();

    ($this->loginAs)($stranger->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [])
        ->assertStatus(422);

    expect(Payment::query()->count())->toBe(0);
});

it('keeps the admin order list away from a customer', function (): void {
    ($this->loginAs)($this->buyer->user);

    $this->getJson('/api/v1/admin/orders')->assertForbidden();

    expect(Order::query()->count())->toBe(1);
});

/* ─── کانبان ─────────────────────────────────────────────────────── */

/**
 * ردیف سفارش کمینه برای تست‌های کانبان.
 *
 * `Order` فکتوری ندارد (و نباید داشته باشد: ثبت واقعی‌اش `PlaceOrder`
 * است با رزرو و تخصیص). ولی کانبان فقط چیدن ردیف‌های موجود در ستون‌هاست
 * و آزمودنش نیازی به یک سفارش واقعاً تخصیص‌یافته ندارد؛ یک ردیف ساده
 * با همان مشتری آزمون کافی است.
 */
function minimalOrder(Customer $customer, OrderStage $stage, array $overrides = []): Order
{
    static $sequence = 0;
    $sequence++;

    return Order::query()->create(array_merge([
        'number' => '14050710-TEST'.$sequence,
        'customer_id' => $customer->id,
        'group_id' => $customer->group_id,
        'stage' => $stage,
        'items_gross_rial' => 1_000_000,
        'items_net_rial' => 1_000_000,
        'vat_rial' => 0,
        'shipping_rial' => 0,
        'credit_used_rial' => 0,
        'total_rial' => 1_000_000,
        'paid_rial' => 0,
        'vat_rate_bp' => 0,
        'earned_credit_rial' => 0,
        'placed_at' => now(),
    ], $overrides));
}

it('places every order in the column of its own stage', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $response = $this->getJson('/api/v1/admin/orders/board');

    $response->assertOk();

    $columns = collect($response->json('data.columns'));

    expect($columns)->toHaveCount(10)
        ->and($columns->pluck('stage')->all())->toBe([
            'placed', 'awaiting_payment', 'payment_review', 'confirmed',
            'picking', 'packing', 'shipped', 'delivered', 'closed', 'cancelled',
        ]);

    $ownColumn = $columns->firstWhere('stage', $this->order->stage->value);

    expect($ownColumn['total'])->toBe(1)
        ->and($ownColumn['orders'])->toHaveCount(1)
        ->and($ownColumn['orders'][0]['number'])->toBe($this->order->number)
        ->and($ownColumn['orders'][0]['next_stages'])->not->toBeEmpty();

    $emptyColumn = $columns->firstWhere('stage', 'closed');
    expect($emptyColumn['total'])->toBe(0)
        ->and($emptyColumn['orders'])->toBe([]);
});

it('caps a board column and still reports its real total', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    for ($i = 0; $i < 25; $i++) {
        minimalOrder($this->buyer, OrderStage::Placed);
    }

    $response = $this->getJson('/api/v1/admin/orders/board');

    $placedColumn = collect($response->json('data.columns'))->firstWhere('stage', 'placed');

    expect($placedColumn['total'])->toBe(25)
        ->and($placedColumn['orders'])->toHaveCount(20);
});

it('orders a board column oldest-first, unlike the newest-first list', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $older = minimalOrder($this->buyer, OrderStage::Placed, ['placed_at' => now()->subDays(3)]);
    minimalOrder($this->buyer, OrderStage::Placed, ['placed_at' => now()]);

    $response = $this->getJson('/api/v1/admin/orders/board');

    $placedColumn = collect($response->json('data.columns'))->firstWhere('stage', 'placed');

    expect($placedColumn['orders'][0]['number'])->toBe($older->number);
});

it('filters the board by the same search as the list', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $response = $this->getJson('/api/v1/admin/orders/board?q='.$this->order->number);

    $ownColumn = collect($response->json('data.columns'))->firstWhere('stage', $this->order->stage->value);
    expect($ownColumn['total'])->toBe(1);

    $response = $this->getJson('/api/v1/admin/orders/board?q=نیست-چنین-شماره‌ای');

    $ownColumn = collect($response->json('data.columns'))->firstWhere('stage', $this->order->stage->value);
    expect($ownColumn['total'])->toBe(0);
});

it('keeps the board behind the same permission as the list', function (): void {
    $user = User::factory()->create();
    ($this->loginAs)($user);

    $response = $this->getJson('/api/v1/admin/orders/board');

    $response->assertForbidden();
});

it('carries the summary fields into board rows too', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $response = $this->getJson('/api/v1/admin/orders/board');

    $column = collect($response->json('data.columns'))->firstWhere('stage', $this->order->stage->value);
    $row = $column['orders'][0];

    expect($row)->toHaveKeys([
        'id', 'number', 'stage', 'stage_label', 'customer_name', 'customer_mobile',
        'group_name', 'total_rial', 'outstanding_rial', 'placed_at', 'is_overdue',
        'has_uncleared_cheque', 'next_stages',
    ]);
});
