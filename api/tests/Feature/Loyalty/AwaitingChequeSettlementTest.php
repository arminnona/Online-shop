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
use App\Models\Order;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * ارسال با چک نقدنشده برای همه آزاد است، سطل مشتق «در انتظار تسویه چک»،
 * و حذف `ship_before_cheque_clears` از گروه و سطح.
 *
 * @see docs/LOYALTY_PLAN.md
 */
beforeEach(function (): void {
    $this->withCredentials();
    Storage::fake('media');
    Storage::fake('private');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(LoyaltyLevelSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $user = User::factory()->staff()->create();
    $user->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($user);

    $this->advance = app(AdvanceStage::class);
    $this->review = app(ReviewPayment::class);
    $this->updateCheque = app(UpdateChequeStatus::class);

    $this->stageTo = function (Order $order, array $stages): void {
        foreach ($stages as $stage) {
            ($this->advance)($order->fresh(), $stage, note: 'آزمون');
        }
    };

    // سفارش چکیِ تأییدشده (چک هنوز نقد نشده).
    $this->placed = placeTestOrder();
    $this->order = $this->placed['order'];
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    $this->cheque = app(RecordPayment::class)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->total_rial,
        'cheque_number' => '900',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->review->approve($this->cheque);
});

describe('shipping on an uncleared cheque', function (): void {
    it('works through the API for any customer, with no confirmation, ignoring the old field', function (): void {
        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing]);

        $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", [
            'stage' => 'shipped', 'note' => 'ارسال',
            // فیلدهای قدیمی وب، نادیده گرفته می‌شوند و خطا نمی‌دهند.
            'confirm_uncleared_cheque' => true, 'allow_uncleared_cheque' => true,
        ])->assertOk()->assertJsonPath('data.order.stage', 'shipped');

        $this->order = $this->order->fresh();
        expect($this->order->stage)->toBe(OrderStage::Shipped);
    });

    it('works without any extra field too', function (): void {
        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing]);

        $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'shipped', 'note' => 'ارسال'])
            ->assertOk();
    });

    it('is still refused while the cheque bounced (debt)', function (): void {
        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing]);
        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Bounced);

        $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'shipped', 'note' => 'ارسال'])
            ->assertConflict();

        expect($this->order->fresh()->stage)->toBe(OrderStage::Packing);
    });

    it('cannot be closed by hand before the cheque clears, and closes itself when it does', function (): void {
        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered]);

        $this->postJson("/api/v1/admin/orders/{$this->order->id}/stage", ['stage' => 'closed', 'note' => 'بستن'])
            ->assertConflict();

        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Cleared);

        // آخرین چک پاس شد؛ سفارش تحویل‌شده خودکار بسته می‌شود.
        expect($this->order->fresh()->stage)->toBe(OrderStage::Closed);
    });
});

describe('awaiting_cheque_settlement', function (): void {
    it('is a derived flag: true on shipped/delivered with an uncleared cheque only', function (): void {
        $flag = fn (): bool => (bool) $this->getJson("/api/v1/admin/orders/{$this->order->id}")
            ->assertOk()->json('data.order.awaiting_cheque_settlement');

        // «تأییدشده» با چک نقدنشده: هنوز ارسال نشده.
        expect($flag())->toBeFalse();

        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing]);
        expect($flag())->toBeFalse();

        ($this->stageTo)($this->order, [OrderStage::Shipped]);
        expect($flag())->toBeTrue();

        ($this->stageTo)($this->order, [OrderStage::Delivered]);
        expect($flag())->toBeTrue()
            ->and($this->order->fresh()->load('payments')->isAwaitingChequeSettlement())->toBeTrue();

        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Cleared);

        expect($flag())->toBeFalse();
    });

    it('filters the order list with the same predicate', function (): void {
        $ids = fn (string $query = ''): array => collect($this->getJson("/api/v1/admin/orders{$query}")
            ->assertOk()->json('data'))->pluck('id')->all();

        // سفارش نقدیِ ارسال‌شده نباید در سطل بیاید.
        $cash = placeTestOrder()['order'];
        $payment = app(RecordPayment::class)($cash->fresh(), PaymentMethod::Receipt, ['amount_rial' => $cash->total_rial]);
        $this->review->approve($payment);
        ($this->stageTo)($cash, [OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped]);

        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing]);
        expect($ids('?awaiting_cheque_settlement=1'))->toBe([]);

        ($this->stageTo)($this->order, [OrderStage::Shipped]);
        expect($ids('?awaiting_cheque_settlement=1'))->toBe([$this->order->id])
            ->and($ids())->toContain($this->order->id, $cash->id);

        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Cleared);

        expect($ids('?awaiting_cheque_settlement=1'))->toBe([]);
    });

    it('leaves the kanban lanes unchanged', function (): void {
        ($this->stageTo)($this->order, [OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped]);

        $columns = $this->getJson('/api/v1/admin/orders/board')->assertOk()->json('data.columns');

        expect(array_column($columns, 'stage'))->toBe(array_map(
            fn (OrderStage $stage): string => $stage->value,
            OrderStage::cases(),
        ));

        $shipped = collect($columns)->firstWhere('stage', 'shipped');

        expect($shipped['total'])->toBe(1)
            ->and($shipped['orders'][0]['id'])->toBe($this->order->id);
    });
});

describe('ship_before_cheque_clears is gone', function (): void {
    it('has no column on groups or levels', function (): void {
        expect(Schema::hasColumn('customer_groups', 'ship_before_cheque_clears'))->toBeFalse()
            ->and(Schema::hasColumn('loyalty_levels', 'ship_before_cheque_clears'))->toBeFalse();
    });

    it('is not in group responses and a sent value is ignored', function (): void {
        $created = $this->postJson('/api/v1/admin/customer-groups', [
            'name' => 'گروه آزمون', 'allow_cheque' => true, 'ship_before_cheque_clears' => true,
        ])->assertCreated();

        expect(json_encode($created->json()))->not->toContain('ship_before_cheque_clears');

        expect(json_encode($this->getJson('/api/v1/admin/customer-groups')->assertOk()->json()))
            ->not->toContain('ship_before_cheque_clears');
    });

    it('is not in level responses and a sent value is ignored', function (): void {
        $created = $this->postJson('/api/v1/admin/loyalty/levels', [
            'name' => 'نقره', 'min_points' => 100, 'cheque_limit_rial' => 1_000_000, 'ship_before_cheque_clears' => true,
        ])->assertCreated();

        expect(json_encode($created->json()))->not->toContain('ship_before_cheque_clears');

        expect(json_encode($this->getJson('/api/v1/admin/loyalty/levels')->assertOk()->json()))
            ->not->toContain('ship_before_cheque_clears');
    });
});
