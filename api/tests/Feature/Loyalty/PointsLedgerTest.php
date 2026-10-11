<?php

declare(strict_types=1);

use App\Domain\Loyalty\AdjustPointsManually;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PointsType;
use App\Domain\Loyalty\RecordPoints;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\PointsEntry;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\LoyaltyLevelSeeder;
use Illuminate\Database\QueryException;

/**
 * دفتر امتیاز: ثبت idempotent، مانده از جمع ردیف‌ها، و تغییر دستی با ردپا.
 *
 * @see docs/LOYALTY_PLAN.md
 */
beforeEach(function (): void {
    $this->seed(LoyaltyLevelSeeder::class);

    $this->record = app(RecordPoints::class);
    $this->customer = Customer::factory()->create();
});

it('records a ledger row and sums the balance from rows', function (): void {
    ($this->record)($this->customer, 100, PointsType::Purchase, 'order-1');
    ($this->record)($this->customer, 40, PointsType::Purchase, 'order-2');
    ($this->record)($this->customer, -30, PointsType::Return, 'return-1');

    expect(PointsBalance::of($this->customer))->toBe(110)
        ->and(PointsEntry::query()->count())->toBe(3);
});

it('does not mix balances between customers', function (): void {
    $other = Customer::factory()->create();

    ($this->record)($this->customer, 100, PointsType::Purchase, 'a');
    ($this->record)($other, 7, PointsType::Purchase, 'b');

    expect(PointsBalance::of($this->customer))->toBe(100)
        ->and(PointsBalance::of($other))->toBe(7);
});

it('is idempotent by key: a repeated event adds nothing', function (): void {
    $first = ($this->record)($this->customer, 100, PointsType::Purchase, 'order-1:settled');
    $second = ($this->record)($this->customer, 100, PointsType::Purchase, 'order-1:settled');

    expect($second->id)->toBe($first->id)
        ->and(PointsEntry::query()->count())->toBe(1)
        ->and(PointsBalance::of($this->customer))->toBe(100);
});

it('refuses a key that already belongs to another customer', function (): void {
    ($this->record)($this->customer, 100, PointsType::Purchase, 'shared-key');
    $other = Customer::factory()->create();

    try {
        ($this->record)($other, 100, PointsType::Purchase, 'shared-key');
        $this->fail('expected a key conflict');
    } catch (ApiException $e) {
        expect($e->errorCode)->toBe(ErrorCode::IDEMPOTENCY_KEY_REUSED);
    }

    expect(PointsBalance::of($other))->toBe(0);
});

it('creates a new row on every call when no key is given', function (): void {
    ($this->record)($this->customer, 5, PointsType::Purchase);
    ($this->record)($this->customer, 5, PointsType::Purchase);

    expect(PointsEntry::query()->count())->toBe(2);
});

it('refuses a zero amount and a sign that contradicts the type', function (int $points, PointsType $type): void {
    expect(fn () => ($this->record)($this->customer, $points, $type))
        ->toThrow(ApiException::class);
})->with([
    'zero' => [0, PointsType::Purchase],
    'negative purchase' => [-5, PointsType::Purchase],
    'positive return' => [5, PointsType::Return],
    'positive penalty' => [5, PointsType::Penalty],
]);

it('lets the database reject a contradicting sign too', function (): void {
    expect(fn () => PointsEntry::query()->create([
        'customer_id' => $this->customer->id,
        'points' => -5,
        'type' => PointsType::Purchase,
    ]))->toThrow(QueryException::class);
});

it('never edits or deletes a ledger row', function (): void {
    $entry = ($this->record)($this->customer, 100, PointsType::Purchase, 'k');

    expect(fn () => $entry->update(['points' => 999]))->toThrow(ApiException::class)
        ->and(fn () => $entry->delete())->toThrow(ApiException::class)
        ->and(PointsBalance::of($this->customer))->toBe(100);
});

it('records a manual adjustment with reason and admin', function (): void {
    $admin = User::factory()->staff()->create();

    $entry = app(AdjustPointsManually::class)($this->customer, -25, 'اصلاح اشتباه ثبت', $admin->id);

    expect($entry->type)->toBe(PointsType::Manual)
        ->and($entry->points)->toBe(-25)
        ->and($entry->reason)->toBe('اصلاح اشتباه ثبت')
        ->and($entry->user_id)->toBe($admin->id)
        ->and(PointsBalance::of($this->customer))->toBe(-25);
});

it('refuses a manual adjustment without a reason', function (): void {
    $admin = User::factory()->staff()->create();

    expect(fn () => app(AdjustPointsManually::class)($this->customer, 10, '   ', $admin->id))
        ->toThrow(ApiException::class);

    expect(PointsEntry::query()->count())->toBe(0);
});

it('lets the database refuse a manual row without reason or admin', function (): void {
    expect(fn () => PointsEntry::query()->create([
        'customer_id' => $this->customer->id,
        'points' => 10,
        'type' => PointsType::Manual,
        'reason' => 'دلیل هست ولی ادمین نیست',
    ]))->toThrow(QueryException::class);
});
