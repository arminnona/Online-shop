<?php

declare(strict_types=1);

use App\Domain\Identity\Sms\FakeSmsDriver;
use App\Domain\Identity\Sms\SmsDriver;
use App\Domain\Loyalty\ChequeLimit;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PointsType;
use App\Domain\Loyalty\RecomputeLevel;
use App\Domain\Loyalty\RecordPoints;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use Database\Seeders\LoyaltyLevelSeeder;
use Spatie\Activitylog\Models\Activity;

/**
 * سطح از مانده امتیاز مشتق می‌شود؛ قفل‌شده‌ها دست نمی‌خورند.
 *
 * پله‌ها: پایه (۰) ← نقره (۱۰۰) ← طلا (۵۰۰).
 *
 * @see docs/LOYALTY_PLAN.md
 */
beforeEach(function (): void {
    $this->seed(LoyaltyLevelSeeder::class);

    $this->sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $this->sms);

    $this->base = LoyaltyLevel::base();
    $this->silver = LoyaltyLevel::factory()->atPoints(100)->withChequeLimit(100_000_000)
        ->create(['name' => 'نقره']);
    $this->gold = LoyaltyLevel::factory()->atPoints(500)->withChequeLimit(900_000_000)
        ->create(['name' => 'طلا']);

    $this->record = app(RecordPoints::class);
    $this->customer = Customer::factory()->create();
});

it('derives the level exactly at the thresholds', function (int $points, string $expected): void {
    ($this->record)($this->customer, $points, PointsType::Purchase, 'k');

    expect($this->customer->fresh()->level->name)->toBe($expected);
})->with([
    'just below silver' => [99, 'پایه'],
    'exactly silver' => [100, 'نقره'],
    'just below gold' => [499, 'نقره'],
    'exactly gold' => [500, 'طلا'],
    'far above' => [100_000, 'طلا'],
]);

it('moves down when the balance falls below a threshold', function (): void {
    ($this->record)($this->customer, 500, PointsType::Purchase, 'a');
    expect($this->customer->fresh()->level_id)->toBe($this->gold->id);

    ($this->record)($this->customer, -450, PointsType::Penalty, 'p');
    expect($this->customer->fresh()->level_id)->toBe($this->base->id);
});

it('puts a negative balance on the base level', function (): void {
    ($this->record)($this->customer, -50, PointsType::Penalty, 'p');

    expect($this->customer->fresh()->level_id)->toBe($this->base->id);
});

it('places a customer without a level when recomputing', function (): void {
    $this->customer->forceFill(['level_id' => null])->saveQuietly();

    $level = app(RecomputeLevel::class)($this->customer);

    expect($level->id)->toBe($this->base->id)
        ->and($this->customer->fresh()->level_id)->toBe($this->base->id);
});

it('leaves a locked customer where the admin put them', function (): void {
    $this->customer->forceFill(['level_id' => $this->silver->id, 'level_locked' => true])->saveQuietly();

    ($this->record)($this->customer, 5_000, PointsType::Purchase, 'a');
    expect($this->customer->fresh()->level_id)->toBe($this->silver->id);

    ($this->record)($this->customer, -9_000, PointsType::Penalty, 'b');
    expect($this->customer->fresh()->level_id)->toBe($this->silver->id);
});

it('still records points for a locked customer', function (): void {
    $this->customer->forceFill(['level_locked' => true])->saveQuietly();

    ($this->record)($this->customer, 700, PointsType::Purchase, 'a');

    expect(PointsBalance::of($this->customer))->toBe(700);
});

it('logs a level change with balance, old and new level', function (): void {
    ($this->record)($this->customer, 120, PointsType::Purchase, 'a');

    $log = Activity::query()
        ->where('subject_type', Customer::class)
        ->where('subject_id', $this->customer->id)
        ->where('event', 'level_changed')
        ->sole();

    expect($log->properties['balance'])->toBe(120)
        ->and($log->properties['attributes']['level_id'])->toBe($this->silver->id)
        ->and($log->properties['old']['level_id'])->toBe($this->base->id);
});

it('does not log or notify when the level stays the same', function (): void {
    ($this->record)($this->customer, 120, PointsType::Purchase, 'a');
    $logs = Activity::query()->where('event', 'level_changed')->count();
    $sent = $this->sms->count();

    ($this->record)($this->customer, 10, PointsType::Purchase, 'b');

    expect(Activity::query()->where('event', 'level_changed')->count())->toBe($logs)
        ->and($this->sms->count())->toBe($sent);
});

it('sends an SMS on upgrade only, never on downgrade', function (): void {
    ($this->record)($this->customer, 120, PointsType::Purchase, 'a');

    expect($this->sms->count())->toBe(1)
        ->and($this->sms->last()['mobile'])->toBe($this->customer->user->mobile)
        ->and($this->sms->last()['message'])->toContain('نقره');

    ($this->record)($this->customer, -100, PointsType::Penalty, 'p');

    expect($this->customer->fresh()->level_id)->toBe($this->base->id)
        ->and($this->sms->count())->toBe(1);
});

it('keeps the ledger when the SMS fails', function (): void {
    $this->sms->shouldFail = true;

    ($this->record)($this->customer, 120, PointsType::Purchase, 'a');

    expect($this->customer->fresh()->level_id)->toBe($this->silver->id);
});

it('derives the effective cheque limit from the level, override first', function (): void {
    ($this->record)($this->customer, 120, PointsType::Purchase, 'a');
    $customer = $this->customer->fresh();

    expect(ChequeLimit::for($customer))->toBe(100_000_000);

    $customer->cheque_limit_override_rial = 5_000_000;
    expect(ChequeLimit::for($customer))->toBe(5_000_000);

    // صفر هم override معتبر است: یعنی ممنوع.
    $customer->cheque_limit_override_rial = 0;
    expect(ChequeLimit::for($customer))->toBe(0);
});

it('falls back to the base level limit for a customer without a level', function (): void {
    $this->base->update(['cheque_limit_rial' => 1_000]);
    $customer = Customer::factory()->create(['level_id' => null]);

    expect(ChequeLimit::for($customer))->toBe(1_000);
});
