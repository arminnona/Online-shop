<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * میز چک: سفارش تحویل‌شده‌ی منتظر چک از تخته کنار می‌رود، و پاس شدن آخرین
 * چک سفارش را خودکار می‌بندد.
 */
beforeEach(function (): void {
    Storage::fake('media');
    Storage::fake('private');
    $this->travelTo(CarbonImmutable::parse('2026-10-12 12:00:00', 'Asia/Tehran'));

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(LoyaltyLevelSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($this->admin);

    $this->review = app(ReviewPayment::class);
    $this->updateCheque = app(UpdateChequeStatus::class);
    $this->advance = app(AdvanceStage::class);

    $placed = placeTestOrder();
    $this->order = $placed['order'];
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    /** چک تأییدشده با مبلغ و سررسید مشخص. */
    $this->cheque = function (int $amount, string $due, string $number = '1'): Payment {
        $payment = app(RecordPayment::class)($this->order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => $amount,
            'cheque_number' => $number,
            'cheque_due_date' => $due,
        ]);
        $this->review->approve($payment);

        return $payment->fresh();
    };

    $this->deliver = function (): void {
        foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered] as $stage) {
            ($this->advance)($this->order->fresh(), $stage, note: 'آزمون');
        }
    };

    $this->clear = function (Payment $cheque): void {
        if ($cheque->fresh()->cheque_status === ChequeStatus::Received) {
            ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);
        }

        ($this->updateCheque)($cheque->fresh(), ChequeStatus::Cleared, $this->admin->id);
    };
});

describe('auto close', function (): void {
    it('closes a delivered order when its last cheque clears', function (): void {
        $cheque = ($this->cheque)($this->order->total_rial, now()->addMonth()->toDateString());
        ($this->deliver)();

        ($this->clear)($cheque);

        expect($this->order->fresh()->stage)->toBe(OrderStage::Closed);

        $change = OrderStageChange::query()->where('order_id', $this->order->id)->latest('id')->first();
        expect($change->to_stage)->toBe(OrderStage::Closed)
            ->and($change->user_id)->toBe($this->admin->id)
            ->and($change->note)->toContain('خودکار');
    });

    it('does not close while the order is only shipped, not delivered', function (): void {
        $cheque = ($this->cheque)($this->order->total_rial, now()->addMonth()->toDateString());
        foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped] as $stage) {
            ($this->advance)($this->order->fresh(), $stage, note: 'آزمون');
        }

        ($this->clear)($cheque);

        expect($this->order->fresh()->stage)->toBe(OrderStage::Shipped);
    });

    it('waits for the other cheque of the same order', function (): void {
        $half = intdiv($this->order->total_rial, 2);
        $first = ($this->cheque)($half, now()->addMonth()->toDateString(), '1');
        $second = ($this->cheque)($this->order->total_rial - $half, now()->addMonths(2)->toDateString(), '2');
        ($this->deliver)();

        ($this->clear)($first);
        expect($this->order->fresh()->stage)->toBe(OrderStage::Delivered);

        ($this->clear)($second);
        expect($this->order->fresh()->stage)->toBe(OrderStage::Closed);
    });

    it('reports the closed stage in the API answer', function (): void {
        $cheque = ($this->cheque)($this->order->total_rial, now()->addMonth()->toDateString());
        ($this->deliver)();
        ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);

        $this->postJson("/api/v1/admin/payments/{$cheque->id}/cheque", ['cheque_status' => 'cleared'])
            ->assertOk()
            ->assertJsonPath('data.payment.order.stage', 'closed');
    });
});

describe('board', function (): void {
    it('keeps delivered orders that wait for a cheque out of the delivered column', function (): void {
        ($this->cheque)($this->order->total_rial, now()->addMonth()->toDateString());
        ($this->deliver)();

        $response = $this->getJson('/api/v1/admin/orders/board')->assertOk();
        $delivered = collect($response->json('data.columns'))->firstWhere('stage', 'delivered');

        expect($delivered['total'])->toBe(0)
            ->and($response->json('data.awaiting_cheque_total'))->toBe(1);
    });
});

describe('cheque desk', function (): void {
    it('groups uncleared cheques by due date and sorts the nearest first', function (): void {
        $total = $this->order->total_rial;
        $part = intdiv($total, 3);

        ($this->cheque)($part, '2026-10-20', 'later-week');
        ($this->cheque)($part, '2026-10-10', 'overdue');
        ($this->cheque)($total - 2 * $part, '2026-10-12', 'today');

        $response = $this->getJson('/api/v1/admin/cheques')->assertOk();

        expect(collect($response->json('data'))->pluck('cheque_number')->all())
            ->toBe(['overdue', 'today', 'later-week'])
            ->and($response->json('meta.summary.overdue.count'))->toBe(1)
            ->and($response->json('meta.summary.today.count'))->toBe(1)
            ->and($response->json('meta.summary.later.count'))->toBe(1)
            ->and($response->json('meta.summary.all.count'))->toBe(3);

        $this->getJson('/api/v1/admin/cheques?bucket=overdue')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cheque_number', 'overdue')
            ->assertJsonPath('data.0.days_to_due', -2);
    });

    it('does not list cleared cheques but lists bounced ones that still owe', function (): void {
        $half = intdiv($this->order->total_rial, 2);
        $cleared = ($this->cheque)($half, '2026-10-30', 'cleared');
        $bounced = ($this->cheque)($this->order->total_rial - $half, '2026-10-30', 'bounced');

        ($this->clear)($cleared);
        ($this->updateCheque)($bounced->fresh(), ChequeStatus::Bounced);

        expect(collect($this->getJson('/api/v1/admin/cheques')->json('data'))->all())->toBe([]);

        $this->getJson('/api/v1/admin/cheques?bucket=bounced')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cheque_number', 'bounced');
    });

    it('says when clearing a cheque will close the order', function (): void {
        $cheque = ($this->cheque)($this->order->total_rial, '2026-10-30');
        ($this->deliver)();

        $this->getJson('/api/v1/admin/cheques')
            ->assertJsonPath('data.0.will_close_order', true)
            ->assertJsonPath('data.0.id', $cheque->id);
    });

    it('needs the payments permission', function (): void {
        $nobody = User::factory()->staff()->create();
        $nobody->assignRole(Roles::SHIPPING_CLERK);
        Sanctum::actingAs($nobody);

        $this->getJson('/api/v1/admin/cheques')->assertForbidden();
    });
});
