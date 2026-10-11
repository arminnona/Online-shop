<?php

declare(strict_types=1);

use App\Domain\Loyalty\OrderPoints;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PointsType;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\RecognizeOrderEarnings;
use App\Domain\Ordering\ReturnOrderLine;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use App\Models\Order;
use App\Models\PointsEntry;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * امتیاز خرید: کسب در لحظه‌ی تسویه، مرجوعی، لغو و backfill.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
 */
beforeEach(function (): void {
    Storage::fake('media');
    Storage::fake('private');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(LoyaltyLevelSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->placed = placeTestOrder();
    $this->order = $this->placed['order'];
    $this->customer = $this->placed['customer'];

    $this->record = app(RecordPayment::class);
    $this->review = app(ReviewPayment::class);
    $this->advance = app(AdvanceStage::class);
    $this->settings = app(Settings::class);

    $this->rate = fn (int $perMillion) => $this->settings->set('loyalty.points_per_million_rial', $perMillion);

    $this->payInFull = function (?Order $order = null): void {
        $order = ($order ?? $this->order)->fresh();

        $payment = ($this->record)($order, PaymentMethod::Receipt, ['amount_rial' => $order->total_rial]);
        $this->review->approve($payment);
    };

    $this->expected = fn (int $amount, int $perMillion = 10): int => intdiv($amount * $perMillion, 1_000_000);

    $this->ship = function (): void {
        foreach ([OrderStage::Picking, OrderStage::Packing, OrderStage::Shipped, OrderStage::Delivered] as $stage) {
            ($this->advance)($this->order->fresh(), $stage, note: 'آزمون');
        }
    };
});

it('earns nothing while the order is unpaid or partly paid', function (): void {
    $total = $this->order->total_rial;

    $partial = ($this->record)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => intdiv($total, 2)]);
    $this->review->approve($partial);

    expect(PointsEntry::query()->count())->toBe(0)
        ->and(PointsBalance::of($this->customer))->toBe(0);
});

it('earns floor(total x rate / 1e6) the moment the order is settled', function (): void {
    ($this->payInFull)();

    $order = $this->order->fresh();
    $entry = PointsEntry::query()->sole();

    expect($order->profit_recognized_at)->not->toBeNull()
        ->and($entry->type)->toBe(PointsType::Purchase)
        ->and($entry->points)->toBe(($this->expected)($order->total_rial))
        ->and($entry->order_id)->toBe($order->id)
        ->and($entry->idempotency_key)->toBe("order:{$order->id}:earn")
        ->and(PointsBalance::of($this->customer))->toBe($entry->points);
});

it('rounds down on a rate that does not divide evenly', function (): void {
    ($this->rate)(7);
    $this->order->update(['total_rial' => 1_234_567]);

    ($this->payInFull)();

    // 1_234_567 × 7 / 1e6 = 8.64 ⟵ ۸
    expect(PointsEntry::query()->sole()->points)->toBe(8);
});

it('earns nothing when the rate is zero', function (): void {
    ($this->rate)(0);

    ($this->payInFull)();

    expect(PointsEntry::query()->count())->toBe(0)
        ->and($this->order->fresh()->profit_recognized_at)->not->toBeNull();
});

it('counts the full settled total even when part was paid with wallet credit', function (): void {
    $this->order->update(['credit_used_rial' => 1_000_000]);

    ($this->payInFull)();

    expect(PointsEntry::query()->sole()->points)->toBe(($this->expected)($this->order->fresh()->total_rial));
});

it('does not earn twice when settlement is re-triggered', function (): void {
    ($this->payInFull)();

    app(RecognizeOrderEarnings::class)($this->order->fresh());
    app(RecognizeOrderEarnings::class)($this->order->fresh());
    app(OrderPoints::class)->earn($this->order->fresh());

    expect(PointsEntry::query()->count())->toBe(1);
});

describe('cheque orders', function (): void {
    beforeEach(function (): void {
        $this->order->group->update(['allow_cheque' => true]);
        $this->order = makeChequeOrder($this->order);

        $this->chequePayment = ($this->record)($this->order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => $this->order->total_rial,
            'cheque_number' => '123',
            'cheque_due_date' => now()->addMonth()->toDateString(),
        ]);
        $this->review->approve($this->chequePayment);

        $this->updateCheque = app(UpdateChequeStatus::class);
    });

    it('earns points and recognizes profit only after the cheque clears', function (): void {
        expect($this->order->fresh()->profit_recognized_at)->toBeNull()
            ->and(PointsEntry::query()->count())->toBe(0);

        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Deposited);
        expect(PointsEntry::query()->count())->toBe(0);

        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Cleared);

        expect($this->order->fresh()->profit_recognized_at)->not->toBeNull()
            ->and(PointsEntry::query()->sole()->points)->toBe(($this->expected)($this->order->total_rial));
    });

    it('never earns for a cheque that bounces', function (): void {
        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Bounced);

        expect(PointsEntry::query()->where('type', PointsType::Purchase->value)->count())->toBe(0);
    });

    it('records nothing for a return before points were earned; later earning uses the net total', function (): void {
        ($this->rate)(1_000_000);
        ($this->ship)();

        app(ReturnOrderLine::class)($this->order->lines()->firstOrFail(), 2, 'آزمون');
        expect(PointsEntry::query()->count())->toBe(0);

        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($this->chequePayment->fresh(), ChequeStatus::Cleared);

        $order = $this->order->fresh();
        $net = app(OrderPoints::class)->netTotal($order);

        expect(PointsBalance::of($this->customer))->toBe($net)
            ->and($net)->toBeLessThan($order->total_rial);
    });
});

describe('returns', function (): void {
    beforeEach(function (): void {
        ($this->rate)(1_000_000); // یک امتیاز به ازای هر ریال: عددها دقیق می‌شوند
        ($this->payInFull)();
        ($this->ship)();

        $this->line = $this->order->lines()->firstOrFail();
        $this->returnLine = app(ReturnOrderLine::class);
    });

    it('lowers the points to the net target and is idempotent', function (): void {
        expect(PointsBalance::of($this->customer))->toBe($this->order->fresh()->total_rial);

        $return = ($this->returnLine)($this->line->fresh(), 2, 'آزمون مرجوعی');

        $order = $this->order->fresh();
        $net = app(OrderPoints::class)->netTotal($order);
        $row = PointsEntry::query()->where('type', PointsType::Return->value)->sole();

        expect($net)->toBeLessThan($order->total_rial)
            ->and($row->idempotency_key)->toBe("return:{$return->id}")
            ->and($row->points)->toBeLessThan(0)
            ->and(PointsBalance::of($this->customer))->toBe($net);

        // رویداد تکراری ردیفی نمی‌سازد.
        app(OrderPoints::class)->applyReturn($order, $return->id);
        expect(PointsEntry::query()->where('type', PointsType::Return->value)->count())->toBe(1);

        // مرجوعی بعدی فقط تفاوتش را کم می‌کند.
        ($this->returnLine)($this->line->fresh(), 1, 'آزمون دوم');
        expect(PointsBalance::of($this->customer))->toBe(app(OrderPoints::class)->netTotal($order->fresh()));
    });
});

describe('cancellation', function (): void {
    it('takes the earned points back, once', function (): void {
        ($this->payInFull)();
        expect(PointsBalance::of($this->customer))->toBeGreaterThan(0);

        ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'لغو آزمون');

        $order = $this->order->fresh();

        expect(PointsBalance::of($this->customer))->toBe(0)
            ->and(PointsEntry::query()->where('idempotency_key', "order:{$order->id}:cancel")->count())->toBe(1);

        expect(app(OrderPoints::class)->reverseForCancel($order))->toBe(0)
            ->and(PointsEntry::query()->count())->toBe(2);
    });

    it('does nothing for a cancelled order that never earned', function (): void {
        ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'لغو آزمون');

        expect(PointsEntry::query()->count())->toBe(0);
    });
});

it('promotes the customer when earned points cross a level threshold', function (): void {
    $silver = LoyaltyLevel::factory()->atPoints(5)->create();

    ($this->payInFull)();

    expect($this->customer->fresh()->level_id)->toBe($silver->id);
});

describe('shop:backfill-points', function (): void {
    beforeEach(function (): void {
        // سفارش تسویه‌شده‌ای که امتیازش هنوز داده نشده. مدل ویرایش و حذف را
        // رد می‌کند، پس ردیف زنده را با query builder پاک می‌کنیم.
        ($this->payInFull)();
        $this->live = PointsEntry::query()->sole()->points;
        PointsEntry::query()->getQuery()->delete();
        Customer::query()->update(['level_id' => LoyaltyLevel::base()->id]);
    });

    it('counts without writing on --dry-run', function (): void {
        Artisan::call('shop:backfill-points', ['--dry-run' => true]);

        expect(PointsEntry::query()->count())->toBe(0)
            ->and(Artisan::output())->toContain('آزمایشی')->toContain('1 سفارش');
    });

    it('creates the same row as live earning, and is safe to re-run', function (): void {
        Artisan::call('shop:backfill-points');
        Artisan::call('shop:backfill-points');

        $entry = PointsEntry::query()->sole();

        expect($entry->points)->toBe($this->live)
            ->and($entry->idempotency_key)->toBe("order:{$this->order->id}:earn");
    });

    it('does not double count an order that already earned live', function (): void {
        app(OrderPoints::class)->earn($this->order->fresh());
        Artisan::call('shop:backfill-points');

        expect(PointsEntry::query()->count())->toBe(1);
    });

    it('skips cancelled orders', function (): void {
        ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'لغو');
        PointsEntry::query()->getQuery()->delete();

        Artisan::call('shop:backfill-points');

        expect(PointsEntry::query()->count())->toBe(0);
    });

    it('applies returns like live earning (net total)', function (): void {
        ($this->rate)(1_000_000);

        ($this->ship)();
        app(ReturnOrderLine::class)($this->order->lines()->firstOrFail(), 2, 'آزمون');

        Artisan::call('shop:backfill-points');

        expect(PointsBalance::of($this->customer))->toBe(app(OrderPoints::class)->netTotal($this->order->fresh()));
    });
});
