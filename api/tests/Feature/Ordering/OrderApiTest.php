<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderStage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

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

it('lets the sales manager confirm an order', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", [
        'stage' => 'confirmed',
        'note' => 'تماس گرفتم',
    ])->assertOk();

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

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'confirmed'])
        ->assertOk();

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

it('lets the customer upload their own receipt', function (): void {
    ($this->loginAs)($this->buyer->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => 2_000_000,
        'reference' => '112233',
    ])->assertCreated();

    expect(Payment::query()->count())->toBe(1)
        ->and($this->order->fresh()->stage)->toBe(OrderStage::PaymentReview);
});

it('refuses a credit payment from the customer panel', function (): void {
    // مصرف اعتبار فاز ۲ است و قاعده‌هایش هنوز اجرا نشده‌اند.
    ($this->loginAs)($this->buyer->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'credit',
        'amount_rial' => 1_000_000,
    ])->assertForbidden();
});

it('will not let a customer pay for someone else order', function (): void {
    $stranger = Customer::factory()->create();

    ($this->loginAs)($stranger->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'receipt',
        'amount_rial' => 1_000_000,
    ])->assertStatus(422);

    expect(Payment::query()->count())->toBe(0);
});

it('keeps the admin order list away from a customer', function (): void {
    ($this->loginAs)($this->buyer->user);

    $this->getJson('/api/v1/admin/orders')->assertForbidden();

    expect(Order::query()->count())->toBe(1);
});
