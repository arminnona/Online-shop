<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\CustomerGroup;
use App\Models\User;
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
 * سود شرکا و اعتبار مشتری تا پرداخت کامل سفارش به‌حساب نمی‌آیند
 * (`RecognizeOrderEarnings`)، و چک برای گروه بی‌چک ممکن نیست.
 */
beforeEach(function (): void {
    $this->withCredentials();
    Storage::fake('media');
    Storage::fake('private');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->placed = placeTestOrder();
    $this->order = $this->placed['order'];
    $this->owner = $this->placed['owner'];
    $this->record = app(RecordPayment::class);
    $this->review = app(ReviewPayment::class);

    $this->pay = fn (int $amount) => ($this->record)(
        $this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => $amount],
    );
});

it('counts no profit and no credit for an unpaid order', function (): void {
    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0)
        ->and(CreditEntry::query()->count())->toBe(0)
        ->and($this->order->fresh()->profit_recognized_at)->toBeNull();
});

it('still counts nothing while a receipt is pending or only partly approved', function (): void {
    $total = $this->order->total_rial;

    $partial = ($this->pay)(intdiv($total, 2));
    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0);

    $this->review->approve($partial);

    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0)
        ->and(CreditEntry::query()->count())->toBe(0)
        ->and($this->order->fresh()->profit_recognized_at)->toBeNull();
});

it('recognises profit and pending credit once the order is fully paid', function (): void {
    $total = $this->order->total_rial;

    $this->review->approve(($this->pay)(intdiv($total, 2)));
    $this->review->approve(($this->pay)($total - intdiv($total, 2)));

    $entry = CreditEntry::query()->firstOrFail();

    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBeGreaterThan(0)
        ->and($this->order->fresh()->profit_recognized_at)->not->toBeNull()
        ->and($entry->status)->toBe(CreditStatus::Pending)
        ->and($entry->amount_rial)->toBe($this->order->fresh()->earned_credit_rial);
});

it('recognises profit and credit only once the cheque has cleared', function (): void {
    CustomerGroup::query()->whereKey($this->order->group_id)->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    $cheque = ($this->record)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->review->approve($cheque);

    // چک تأییدشده در پرداخت می‌آید، ولی پول نرسیده: نه سود، نه اعتبار.
    expect($this->order->fresh()->paid_rial)->toBe($this->order->total_rial)
        ->and($this->order->fresh()->profit_recognized_at)->toBeNull()
        ->and(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0)
        ->and(CreditEntry::query()->count())->toBe(0);

    // دیده می‌شود ولی قابل تسویه نیست: «در انتظار نقد شدن چک».
    $pending = OwnerBalance::of($this->owner->id)['pending_rial'];
    expect($pending)->toBeGreaterThan(0)
        ->and(OwnerBalance::of($this->owner->id)['balance_rial'])->toBe(0);

    app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Deposited);

    expect($this->order->fresh()->profit_recognized_at)->toBeNull()
        ->and(CreditEntry::query()->count())->toBe(0);

    app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Cleared);

    expect($this->order->fresh()->profit_recognized_at)->not->toBeNull()
        ->and(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe($pending)
        ->and(OwnerBalance::of($this->owner->id)['pending_rial'])->toBe(0)
        ->and(CreditEntry::query()->where('status', CreditStatus::Pending)->count())->toBe(1);
});

it('never recognises anything for a cheque that bounces, and does after the debt is repaid', function (): void {
    CustomerGroup::query()->whereKey($this->order->group_id)->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    $cheque = ($this->record)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->review->approve($cheque);

    app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Deposited);
    app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Bounced);

    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0)
        ->and($this->order->fresh()->profit_recognized_at)->toBeNull()
        ->and(CreditEntry::query()->count())->toBe(0);

    // بدهی با پرداخت تازه تسویه می‌شود؛ حالا سود و اعتبار شناخته می‌شوند.
    $this->review->approve(($this->pay)($this->order->fresh()->total_rial));

    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBeGreaterThan(0)
        ->and(CreditEntry::query()->where('status', CreditStatus::Pending)->count())->toBe(1);
});

it('releases the credit when the recognised order is closed', function (): void {
    $this->review->approve(($this->pay)($this->order->total_rial));

    $advance = app(AdvanceStage::class);

    foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered, OrderStage::Closed] as $stage) {
        $advance($this->order->fresh(), $stage, note: 'آزمون');
    }

    expect(CreditEntry::query()->firstOrFail()->status)->toBe(CreditStatus::Available);
});

it('leaves unpaid orders out of the partner profit detail', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    $url = "/api/v1/admin/reports/partner-profit/{$this->owner->id}";

    expect($this->getJson($url)->assertOk()->json('data.invoices'))->toBe([]);

    $detail = $this->getJson("/api/v1/admin/orders/{$this->order->id}")->assertOk();
    expect($detail->json('data.order.earnings_recognized'))->toBeFalse();

    $this->review->approve(($this->pay)($this->order->total_rial));

    expect($this->getJson($url)->assertOk()->json('data.invoices'))->toHaveCount(1);
});

it('refuses cheque for a group without cheque on every entry path and in payment info', function (): void {
    CustomerGroup::query()->whereKey($this->order->group_id)->update(['allow_cheque' => false]);

    $cheque = [
        'method' => 'cheque',
        'amount_rial' => 1_000_000,
        'cheque_number' => '55',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ];

    try {
        ($this->record)($this->order->fresh(), PaymentMethod::Cheque, $cheque);
        $this->fail('cheque should be refused');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
    }

    Sanctum::actingAs($this->placed['customer']->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", $cheque)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['method']);

    $info = $this->getJson('/api/v1/shop/payment-info')->assertOk();
    expect($info->json('data.allowed_methods'))->not->toContain('cheque');

    $order = $this->getJson("/api/v1/account/orders/{$this->order->id}")->assertOk();
    expect($order->json('data.order.allowed_methods'))->toContain('receipt')->not->toContain('cheque');

    $admin = User::factory()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/payments", $cheque)
        ->assertStatus(422)
        ->assertJsonPath('code', ErrorCode::CHEQUE_NOT_ALLOWED);
});

it('still accepts a cheque for a group that allows it', function (): void {
    CustomerGroup::query()->whereKey($this->order->group_id)->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    Sanctum::actingAs($this->placed['customer']->user);

    $this->postJson("/api/v1/account/orders/{$this->order->id}/payments", [
        'method' => 'cheque',
        'cheque_number' => '55',
        'cheque_due_date' => now()->addMonth()->toDateString(),
        'document' => UploadedFile::fake()->image('cheque.jpg'),
    ])->assertSuccessful();

    $info = $this->getJson('/api/v1/shop/payment-info')->assertOk();
    expect($info->json('data.allowed_methods'))->toContain('cheque');
});
