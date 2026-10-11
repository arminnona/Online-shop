<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PointsType;
use App\Domain\Loyalty\RecordPoints;
use App\Domain\Loyalty\SyncBouncePenalties;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateBouncedAt;
use App\Domain\Payments\UpdateChequeStatus;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use App\Models\Payment;
use App\Models\PointsEntry;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * چک برگشتی: `bounced_at` و جریمه‌ی روزانه‌ی امتیاز.
 *
 * زمان روی ظهرِ یک روز ثابت به وقت تهران قفل می‌شود تا شمردن روزها
 * (از جمله روزِ برگشت) دقیق باشد.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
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

    $placed = placeTestOrder();
    $this->customer = $placed['customer'];
    $this->order = $placed['order'];
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    $record = app(RecordPayment::class);
    $this->review = app(ReviewPayment::class);
    $this->updateCheque = app(UpdateChequeStatus::class);

    $this->cheque = $record($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->total_rial,
        'cheque_number' => '555',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->review->approve($this->cheque);
    ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Deposited);

    $this->bounce = fn (?CarbonImmutable $at = null) => ($this->updateCheque)(
        $this->cheque->fresh(), ChequeStatus::Bounced, bouncedAt: $at,
    );

    $this->day = fn (int $offset): string => now('Asia/Tehran')->addDays($offset)->toDateString();

    /** جریمه‌ی خالص هر روز (کلید پایه + پسوندها) */
    $this->netByDay = function (): array {
        $net = [];

        foreach (PointsEntry::query()->where('payment_id', $this->cheque->id)->get() as $entry) {
            preg_match('/(\d{4}-\d{2}-\d{2})/', (string) $entry->idempotency_key, $m);
            $net[$m[1]] = ($net[$m[1]] ?? 0) + $entry->points;
        }

        ksort($net);

        return $net;
    };

    $this->setPerDay = fn (int $points) => app(Settings::class)->set('loyalty.penalty_points_per_day', $points);

    $this->payOff = function (): void {
        $order = $this->order->fresh();
        $payment = app(RecordPayment::class)($order, PaymentMethod::Receipt, ['amount_rial' => $order->outstandingRial()]);
        $this->review->approve($payment);
    };
});

describe('bounced_at', function (): void {
    it('defaults to now and lands only on a bounced cheque', function (): void {
        expect($this->cheque->fresh()->bounced_at)->toBeNull();

        ($this->bounce)();

        $payment = $this->cheque->fresh();

        expect($payment->bounced_at?->equalTo(now()))->toBeTrue()
            ->and($payment->cheque_status)->toBe(ChequeStatus::Bounced);
    });

    it('accepts an admin-supplied date', function (): void {
        ($this->bounce)(now()->subDays(2));
        expect($this->cheque->fresh()->bounced_at?->toDateString())->toBe(now()->subDays(2)->toDateString());
    });

    it('refuses a future date and a date on a non-bounce transition', function (): void {
        expect(fn () => ($this->bounce)(now()->addDay()))->toThrow(ApiException::class);

        expect(fn () => ($this->updateCheque)($this->cheque->fresh(), ChequeStatus::Cleared, bouncedAt: now()->subDay()))
            ->toThrow(ApiException::class);

        expect($this->cheque->fresh()->cheque_status)->toBe(ChequeStatus::Deposited)
            ->and($this->cheque->fresh()->bounced_at)->toBeNull();
    });

    it('is enforced by the database: only a bounced cheque can carry the date', function (): void {
        expect(fn () => Payment::query()->whereKey($this->cheque->id)->update(['bounced_at' => now()]))
            ->toThrow(QueryException::class);
    });
});

describe('api', function (): void {
    beforeEach(function (): void {
        $this->actingAs = function (string $role): void {
            $user = User::factory()->staff()->create();
            $user->assignRole($role);
            Sanctum::actingAs($user);
        };
    });

    it('bounces with a custom date, exposes it, and rejects a future date with 422', function (): void {
        ($this->actingAs)(Roles::SUPER_ADMIN);

        $this->postJson("/api/v1/admin/payments/{$this->cheque->id}/cheque", [
            'cheque_status' => 'bounced', 'bounced_at' => now()->addDay()->toIso8601String(),
        ])->assertUnprocessable();

        $this->postJson("/api/v1/admin/payments/{$this->cheque->id}/cheque", [
            'cheque_status' => 'bounced', 'bounced_at' => now()->subDays(2)->toIso8601String(),
        ])->assertOk();

        $expected = now()->subDays(2);
        $same = fn (?string $value): bool => $value !== null && CarbonImmutable::parse($value)->equalTo($expected);

        expect($same($this->getJson('/api/v1/admin/payments')->assertOk()->json('data.0.bounced_at')))->toBeTrue()
            ->and($same($this->getJson("/api/v1/admin/orders/{$this->order->id}")->assertOk()->json('data.order.payments.0.cheque.bounced_at')))->toBeTrue();
    });

    it('edits the date of a bounced cheque (and logs it), but not of any other cheque', function (): void {
        ($this->actingAs)(Roles::SUPER_ADMIN);
        $url = "/api/v1/admin/payments/{$this->cheque->id}/bounced-at";

        $this->patchJson($url, ['bounced_at' => now()->subDay()->toIso8601String()])->assertConflict();

        ($this->bounce)();

        $this->patchJson($url, ['bounced_at' => now()->addDay()->toIso8601String()])->assertUnprocessable();
        $this->patchJson($url, [])->assertUnprocessable();
        $this->patchJson($url, ['bounced_at' => now()->subDays(3)->toIso8601String()])
            ->assertOk();

        expect(CarbonImmutable::parse($this->cheque->fresh()->bounced_at)->equalTo(now()->subDays(3)))->toBeTrue();

        expect(Activity::query()->where('event', 'bounced_at_changed')->count())->toBe(1);
    });

    it('requires the cheques.manage permission', function (): void {
        ($this->bounce)();
        ($this->actingAs)(Roles::WAREHOUSE_KEEPER);

        $this->patchJson("/api/v1/admin/payments/{$this->cheque->id}/bounced-at", [
            'bounced_at' => now()->subDay()->toIso8601String(),
        ])->assertForbidden();
    });
});

describe('daily penalty', function (): void {
    it('charges the bounce day itself the moment a cheque bounces', function (): void {
        ($this->bounce)();

        $entry = PointsEntry::query()->sole();

        expect($entry->type)->toBe(PointsType::Penalty)
            ->and($entry->points)->toBe(-5)
            ->and($entry->payment_id)->toBe($this->cheque->id)
            ->and($entry->idempotency_key)->toBe("bounce:{$this->cheque->id}:".($this->day)(0))
            ->and(PointsBalance::of($this->customer))->toBe(-5);
    });

    it('charges every day from a back-dated bounce through today, inclusive', function (): void {
        ($this->bounce)(now()->subDays(3));

        expect(array_keys(($this->netByDay)()))->toBe([
            ($this->day)(-3), ($this->day)(-2), ($this->day)(-1), ($this->day)(0),
        ])->and(PointsBalance::of($this->customer))->toBe(-20);
    });

    it('is idempotent under re-runs of the command', function (): void {
        ($this->bounce)();

        Artisan::call('shop:penalize-bounced');
        Artisan::call('shop:penalize-bounced');

        expect(PointsEntry::query()->count())->toBe(1);

        $this->travelTo(now()->addDay());
        Artisan::call('shop:penalize-bounced');
        Artisan::call('shop:penalize-bounced');

        expect(PointsEntry::query()->count())->toBe(2);
    });

    it('catches up days the scheduler skipped', function (): void {
        ($this->bounce)();

        $this->travelTo(now()->addDays(4));
        Artisan::call('shop:penalize-bounced');

        expect(array_keys(($this->netByDay)()))->toBe([
            ($this->day)(-4), ($this->day)(-3), ($this->day)(-2), ($this->day)(-1), ($this->day)(0),
        ])->and(PointsEntry::query()->count())->toBe(5);
    });

    it('stops once the debt is settled, and charges the days up to settlement', function (): void {
        ($this->bounce)();

        $this->travelTo(now()->addDays(2));
        ($this->payOff)();

        // امروز + دو روز قبل: سه ردیف (روز برگشت تا روز تسویه).
        $penalties = fn (): int => PointsEntry::query()->where('type', PointsType::Penalty->value)->count();

        expect($penalties())->toBe(3);

        $this->travelTo(now()->addDays(5));
        Artisan::call('shop:penalize-bounced');
        app(SyncBouncePenalties::class)($this->cheque->fresh());

        expect($penalties())->toBe(3);
    });

    it('stops when the order is cancelled', function (): void {
        ($this->bounce)();

        // سفارش چکیِ برگشتی هنوز «تأییدشده» است؛ لغو جریمه را تا همان روز نگه می‌دارد.
        app(AdvanceStage::class)($this->order->fresh(), OrderStage::Cancelled, note: 'لغو آزمون');

        $this->travelTo(now()->addDays(3));
        Artisan::call('shop:penalize-bounced');

        expect(PointsEntry::query()->where('type', PointsType::Penalty->value)->count())->toBe(1);
    });

    it('writes nothing when the penalty setting is zero', function (): void {
        ($this->setPerDay)(0);

        ($this->bounce)(now()->subDays(2));
        Artisan::call('shop:penalize-bounced');

        expect(PointsEntry::query()->count())->toBe(0);
    });

    it('uses the configured amount per day', function (): void {
        ($this->setPerDay)(12);

        ($this->bounce)(now()->subDay());

        expect(PointsBalance::of($this->customer))->toBe(-24);
    });

    it('charges one row per day per bounced cheque', function (): void {
        ($this->bounce)();

        // چک دومِ همان سفارش، آن هم برگشتی.
        $second = app(RecordPayment::class)($this->order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => $this->order->total_rial,
            'cheque_number' => '556',
            'cheque_due_date' => now()->addMonth()->toDateString(),
        ]);
        $this->review->approve($second);
        ($this->updateCheque)($second->fresh(), ChequeStatus::Deposited);
        ($this->updateCheque)($second->fresh(), ChequeStatus::Bounced);

        expect(PointsEntry::query()->count())->toBe(2)
            ->and(PointsEntry::query()->where('payment_id', $second->id)->count())->toBe(1);
    });
});

describe('editing bounced_at', function (): void {
    beforeEach(function (): void {
        $this->edit = fn (CarbonImmutable $at) => app(UpdateBouncedAt::class)($this->cheque->fresh(), $at);
    });

    it('fills the missing earlier days when moved earlier', function (): void {
        ($this->bounce)();
        expect(PointsEntry::query()->count())->toBe(1);

        ($this->edit)(now()->subDays(2));

        expect(array_keys(($this->netByDay)()))->toBe([($this->day)(-2), ($this->day)(-1), ($this->day)(0)])
            ->and(PointsBalance::of($this->customer))->toBe(-15);
    });

    it('neutralizes the days before the new date with compensating rows when moved later', function (): void {
        ($this->bounce)(now()->subDays(3));
        expect(PointsBalance::of($this->customer))->toBe(-20);

        ($this->edit)(now()->subDay());

        $net = ($this->netByDay)();

        expect($net[($this->day)(-3)])->toBe(0)
            ->and($net[($this->day)(-2)])->toBe(0)
            ->and($net[($this->day)(-1)])->toBe(-5)
            ->and($net[($this->day)(0)])->toBe(-5)
            ->and(PointsBalance::of($this->customer))->toBe(-10)
            ->and(PointsEntry::query()->where('type', PointsType::PenaltyReversal->value)->count())->toBe(2)
            ->and(PointsEntry::query()->where('idempotency_key', "bounce-rev:{$this->cheque->id}:".($this->day)(-3))->exists())->toBeTrue();
    });

    it('re-penalizes a neutralized day when the date goes back again, without double counting', function (): void {
        ($this->bounce)(now()->subDays(2));
        ($this->edit)(now());
        expect(PointsBalance::of($this->customer))->toBe(-5);

        ($this->edit)(now()->subDays(2));
        ($this->edit)(now()->subDays(2));

        expect(PointsBalance::of($this->customer))->toBe(-15)
            ->and(($this->netByDay)()[($this->day)(-2)])->toBe(-5);
    });

    it('does not touch the ledger when edited to the same day', function (): void {
        ($this->bounce)();

        ($this->edit)(now()->subHours(3));

        expect(PointsEntry::query()->count())->toBe(1);
    });
});

describe('levels', function (): void {
    it('drops the level when penalties push the balance under a threshold', function (): void {
        $silver = LoyaltyLevel::factory()->atPoints(100)->create();

        app(RecordPoints::class)($this->customer, 102, PointsType::Manual, reason: 'آزمون', userId: User::factory()->create()->id);
        expect($this->customer->fresh()->level_id)->toBe($silver->id);

        ($this->bounce)(now()->subDay());

        expect(PointsBalance::of($this->customer))->toBe(92)
            ->and($this->customer->fresh()->level_id)->toBe(LoyaltyLevel::base()->id);
    });

    it('leaves a locked customer on the level the admin chose', function (): void {
        $silver = LoyaltyLevel::factory()->atPoints(100)->create();
        Customer::query()->whereKey($this->customer->id)->update(['level_id' => $silver->id, 'level_locked' => true]);

        ($this->bounce)(now()->subDays(3));

        expect(PointsBalance::of($this->customer))->toBe(-20)
            ->and($this->customer->fresh()->level_id)->toBe($silver->id);
    });
});

it('keeps the sign rule for penalty_reversal in the database', function (): void {
    foreach ([[-5, PointsType::PenaltyReversal], [5, PointsType::Penalty]] as [$points, $type]) {
        expect(fn () => DB::transaction(fn () => PointsEntry::query()->create([
            'customer_id' => $this->customer->id, 'points' => $points, 'type' => $type,
        ])))->toThrow(QueryException::class);
    }
});
