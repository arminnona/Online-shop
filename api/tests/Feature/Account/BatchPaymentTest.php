<?php

declare(strict_types=1);

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\PayBatch;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Payment;
use App\Support\ErrorCode;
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
 * ثبت هم‌زمان چک و پرداخت نقدی با یک کلیک (اتمیک).
 *
 * @see PayBatch
 */
beforeEach(function (): void {
    $this->withCredentials();
    Storage::fake('media');
    Storage::fake(PaymentDocument::DISK);

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();
    $this->customer = $placed['customer'];
    $this->order = $placed['order']; // کل ۱۰٬۰۰۰٬۰۰۰
    CustomerGroup::query()->whereKey($this->order->group_id)->update(['allow_cheque' => true]);

    $this->mixed = fn () => makeChequeOrder($this->order, 4_000_000);

    $this->chequeBody = fn (array $over = []): array => [
        'cheque_number' => '1234',
        'cheque_sayad_id' => '1234567890123456',
        'cheque_bank' => 'ملی',
        'cheque_due_date' => now()->addDays(30)->toDateString(),
        'document' => UploadedFile::fake()->image('cheque.jpg'),
        ...$over,
    ];

    $this->cashBody = fn (array $over = []): array => [
        'method' => 'receipt',
        'reference' => '9988',
        'document' => UploadedFile::fake()->image('receipt.jpg'),
        ...$over,
    ];

    $this->url = fn ($order) => "/api/v1/account/orders/{$order->id}/payments/batch";
});

it('registers cheque and cash together for a mixed order and moves it to payment review', function (): void {
    $order = ($this->mixed)();
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ($this->cashBody)(),
    ], ['Accept' => 'application/json'])->assertCreated();

    $cheque = Payment::query()->where('method', 'cheque')->sole();
    $cash = Payment::query()->where('method', 'receipt')->sole();

    expect($cheque->amount_rial)->toBe(4_000_000)
        ->and($cash->amount_rial)->toBe(6_000_000)
        ->and($cheque->media_id)->not->toBeNull()
        ->and($cash->media_id)->not->toBeNull()
        ->and($order->fresh()->stage)->toBe(OrderStage::PaymentReview)
        ->and($order->fresh()->chequeDueRial())->toBe(0)
        ->and($order->fresh()->cashDueRial())->toBe(0);
});

it('accepts only the cheque on a cheque-only order', function (): void {
    $order = makeChequeOrder($this->order); // سهم چکی = کل
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), ['cheque' => ($this->chequeBody)()], ['Accept' => 'application/json'])
        ->assertCreated();

    expect(Payment::query()->sole()->amount_rial)->toBe(10_000_000);
});

it('refuses cash on a cheque-only order and stores nothing', function (): void {
    $order = makeChequeOrder($this->order);
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ($this->cashBody)(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash']);

    expect(Payment::query()->count())->toBe(0);
});

it('accepts only the cash on a cash order and on a cash-only batch', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($this->order), ['cash' => ($this->cashBody)()], ['Accept' => 'application/json'])
        ->assertCreated();

    expect(Payment::query()->sole()->amount_rial)->toBe(10_000_000);
});

it('refuses a cheque on a cash order', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($this->order), ['cheque' => ($this->chequeBody)()], ['Accept' => 'application/json'])
        ->assertStatus(422);

    expect(Payment::query()->count())->toBe(0);
});

it('requires both sides while both are open, naming the missing one', function (): void {
    $order = ($this->mixed)();
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), ['cheque' => ($this->chequeBody)()], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash']);

    $this->post(($this->url)($order), ['cash' => ($this->cashBody)()], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cheque']);

    expect(Payment::query()->count())->toBe(0);
});

it('rolls the cheque back when the cash side is invalid', function (): void {
    $order = ($this->mixed)();
    Sanctum::actingAs($this->customer->user);

    // کارت‌به‌کارت بدون چهار رقم آخر → خطای اعتبارسنجی طرف نقدی.
    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ['method' => 'card_transfer'],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash.card_last4']);

    expect(Payment::query()->count())->toBe(0)
        ->and($order->fresh()->stage)->not->toBe(OrderStage::PaymentReview);
});

it('rolls the cheque back when the cash side fails inside the domain rules', function (): void {
    $order = ($this->mixed)();
    Sanctum::actingAs($this->customer->user);

    // اعتبار نیست و روشی هم داده نشده → PayOutstanding بعد از ثبت چک رد می‌کند.
    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ['use_credit' => false],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash.method']);

    expect(Payment::query()->count())->toBe(0)
        ->and($order->fresh()->stage)->not->toBe(OrderStage::PaymentReview);
});

it('rolls the cash back when the cheque breaks a domain rule, with prefixed errors', function (): void {
    $order = ($this->mixed)(); // مدت چک ۳۶۵ روز
    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(['cheque_due_date' => now()->addDays(500)->toDateString()]),
        'cash' => ($this->cashBody)(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cheque.cheque_due_date']);

    expect(Payment::query()->count())->toBe(0);
});

it('rejects a duplicate sayad id without storing the cash side', function (): void {
    $order = ($this->mixed)();
    $other = makeChequeOrder(placeTestOrder()['order']);
    $other->group->update(['allow_cheque' => true]);
    app(RecordPayment::class)($other->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 1_000_000,
        'cheque_number' => '9',
        'cheque_sayad_id' => '1234567890123456',
        'cheque_due_date' => now()->addDays(5)->toDateString(),
    ]);
    $before = Payment::query()->count();

    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ($this->cashBody)(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cheque.cheque_sayad_id']);

    expect(Payment::query()->count())->toBe($before);
});

it('reopens only the cheque side after a rejected cheque', function (): void {
    $order = ($this->mixed)();
    $record = app(RecordPayment::class);

    $cash = $record($order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 6_000_000]);
    $cheque = $record($order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 4_000_000,
        'cheque_number' => '77',
        'cheque_due_date' => now()->addDays(10)->toDateString(),
    ]);
    app(ReviewPayment::class)->reject($cheque, 'تست');

    expect($order->fresh()->chequeDueRial())->toBe(4_000_000)
        ->and($order->fresh()->cashDueRial())->toBe(0);

    Sanctum::actingAs($this->customer->user);

    $this->post(($this->url)($order), ['cheque' => ($this->chequeBody)()], ['Accept' => 'application/json'])
        ->assertCreated();

    expect($cash->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(Payment::query()->where('method', 'cheque')->where('status', '<>', 'rejected')->sole()->amount_rial)->toBe(4_000_000);
});

it('does not let another customer use the batch endpoint', function (): void {
    $order = ($this->mixed)();
    $stranger = Customer::factory()->create();
    Sanctum::actingAs($stranger->user);

    $this->post(($this->url)($order), [
        'cheque' => ($this->chequeBody)(),
        'cash' => ($this->cashBody)(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('code', ErrorCode::NOT_FOUND);

    expect(Payment::query()->count())->toBe(0);
});

it('keeps the single payment endpoint working unchanged', function (): void {
    $order = ($this->mixed)();
    Sanctum::actingAs($this->customer->user);

    $this->post("/api/v1/account/orders/{$order->id}/payments", [
        'method' => 'cheque',
        'cheque_number' => '55',
        'cheque_due_date' => now()->addDays(20)->toDateString(),
        'document' => UploadedFile::fake()->image('cheque.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(Payment::query()->sole()->amount_rial)->toBe(4_000_000);
});
