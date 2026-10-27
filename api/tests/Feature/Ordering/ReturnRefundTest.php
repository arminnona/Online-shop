<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\ReturnOrderLine;
use App\Domain\Ordering\ReturnRefund;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\payTestOrderInFull;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * استرداد پول مرجوعی و کسر اعتبار هدیهٔ خرج‌شده از آن (OPEN_ISSUES D2).
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->placed = placeTestOrder();
    $this->order = payTestOrderInFull($this->placed['order']);
    $this->line = $this->order->lines->first();

    foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered, OrderStage::Closed] as $stage) {
        app(AdvanceStage::class)($this->order, $stage, note: 'آزمون');
    }

    $this->balance = fn (): int => (int) CreditEntry::query()
        ->where('customer_id', $this->order->customer_id)
        ->where('status', CreditStatus::Available)
        ->sum('amount_rial');

    // مشتری کل اعتبار هدیهٔ این خرید را خرج کرده است.
    $this->spendAll = function (): void {
        CreditEntry::query()->create([
            'customer_id' => $this->order->customer_id,
            'source' => CreditSource::Spend,
            'status' => CreditStatus::Available,
            'amount_rial' => -($this->balance)(),
        ]);
    };
});

it('owes the customer the value of the returned items', function (): void {
    $return = app(ReturnOrderLine::class)($this->line, 2, 'معیوب');
    $summary = ReturnRefund::summary($this->order->refresh());

    expect($summary['returned_rial'])->toBe($return->net_rial + $return->vat_rial)
        ->and($summary['owed_rial'])->toBe($summary['returned_rial'])
        ->and($summary['credit_deducted_rial'])->toBe(0)
        ->and($summary['due_rial'])->toBe($summary['returned_rial'])
        // اعتبار خرج نشده بود: فقط پس گرفته شد و مانده منفی نشد.
        ->and(($this->balance)())->toBeGreaterThanOrEqual(0);
});

it('deducts spent gift credit from the refund instead of leaving a negative balance', function (): void {
    ($this->spendAll)();

    $return = app(ReturnOrderLine::class)($this->line, 2, 'معیوب');
    $summary = ReturnRefund::summary($this->order->refresh());

    expect($return->refresh()->credit_reversed_rial)->toBeGreaterThan(0)
        ->and($return->credit_deducted_rial)->toBe($return->credit_reversed_rial)
        ->and($summary['due_rial'])->toBe($summary['returned_rial'] - $return->credit_reversed_rial)
        ->and(($this->balance)())->toBe(0)
        ->and((int) CreditEntry::query()->where('source', CreditSource::ReturnOffset)->sum('amount_rial'))
        ->toBe($return->credit_reversed_rial);
});

it('records refunds up to the amount due, and nothing beyond it', function (): void {
    app(ReturnOrderLine::class)($this->line, 2, 'معیوب');
    $refund = app(ReturnRefund::class);
    $due = ReturnRefund::summary($this->order->refresh())['due_rial'];

    expect(fn () => $refund($this->order, $due + 1, 'bank', null, null, null))->toThrow(ApiException::class)
        // سهم اعتبار خودکار برمی‌گردد؛ حسابدار «به کیف اعتبار» ندارد.
        ->and(fn () => $refund($this->order, 1, 'credit', null, null, null))->toThrow(ApiException::class);

    $refund($this->order, 1_000_000, 'bank', 'TRX-1', null, null);
    $refund($this->order, $due - 1_000_000, 'cash', null, null, null);

    expect(ReturnRefund::summary($this->order->refresh())['due_rial'])->toBe(0)
        ->and(fn () => $refund($this->order, 1, 'cash', null, null, null))->toThrow(ApiException::class);
});

it('sends the part paid with gift credit back to the wallet and leaves the rest to the accountant', function (): void {
    // سفارشی تازه که ۲ میلیون ریالش با اعتبار پرداخت شده.
    $placed = placeTestOrder();
    $order = $placed['order'];
    CreditEntry::query()->create([
        'customer_id' => $order->customer_id,
        'source' => CreditSource::Adjustment,
        'status' => CreditStatus::Available,
        'amount_rial' => 2_000_000,
        'reason' => 'آزمون',
    ]);
    app(RecordPayment::class)(order: $order, method: PaymentMethod::Credit, data: ['amount_rial' => 2_000_000], userId: null);
    $order = payTestOrderInFull($order->fresh());

    foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered, OrderStage::Closed] as $stage) {
        app(AdvanceStage::class)($order, $stage, note: 'آزمون');
    }

    $return = app(ReturnOrderLine::class)($order->lines->first(), 2, 'معیوب');
    $summary = ReturnRefund::summary($order->refresh());
    $share = intdiv($summary['owed_rial'] * 2_000_000, $order->paid_rial);

    expect($return->refresh()->credit_refunded_rial)->toBe($share)
        ->and($summary['credit_refunded_rial'])->toBe($share)
        ->and($summary['due_rial'])->toBe($summary['owed_rial'] - $share - $summary['credit_deducted_rial'])
        ->and((int) CreditEntry::query()->where('source', CreditSource::ReturnRefund)->sum('amount_rial'))->toBe($share);
});

it('lets an accountant record a refund and shows it on the order', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->staff()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    app(ReturnOrderLine::class)($this->line, 1, 'معیوب');
    $due = ReturnRefund::summary($this->order->refresh())['due_rial'];

    $this->postJson("/api/v1/admin/orders/{$this->order->id}/refunds", [
        'amount_rial' => $due, 'method' => 'card', 'reference' => '1234',
    ])->assertCreated()->assertJsonPath('data.refund.due_rial', 0);

    $this->getJson("/api/v1/admin/orders/{$this->order->id}")
        ->assertOk()
        ->assertJsonPath('data.order.refund.refunded_rial', $due)
        ->assertJsonPath('data.order.refund.refunds.0.method_label', 'کارت‌به‌کارت');
});

it('has no refund block for an order without returns', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->staff()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    expect(Order::query()->count())->toBe(1);

    $this->getJson("/api/v1/admin/orders/{$this->order->id}")
        ->assertOk()
        ->assertJsonPath('data.order.refund', null);
});
