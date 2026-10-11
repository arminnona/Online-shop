<?php

declare(strict_types=1);

use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ledger\RecordSettlement;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Exceptions\ApiException;
use App\Models\Settlement;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\payTestOrderInFull;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * تسویه با شریک و مانده طلب — SPEC بخش ۱۸.
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->placed = placeTestOrder();
    // سود فقط بعد از پرداخت کامل شمرده می‌شود.
    payTestOrderInFull($this->placed['order']);
    $this->owner = $this->placed['owner'];
    $this->settle = app(RecordSettlement::class);
});

it('counts the profit of a fully paid order as the owner balance', function (): void {
    $balance = OwnerBalance::of($this->owner->id);

    expect($balance['earned_rial'])->toBeGreaterThan(0)
        ->and($balance['settled_rial'])->toBe(0)
        ->and($balance['balance_rial'])->toBe($balance['earned_rial']);
});

it('leaves the shares of a cancelled order out of the owner balance', function (): void {
    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBeGreaterThan(0);

    app(AdvanceStage::class)($this->placed['order'], OrderStage::Cancelled, note: 'لغو آزمون');

    expect(OwnerBalance::of($this->owner->id)['earned_rial'])->toBe(0)
        ->and(OwnerBalance::all()[$this->owner->id]['balance_rial'] ?? 0)->toBe(0);
});

it('records a settlement within the balance', function (): void {
    $balance = OwnerBalance::of($this->owner->id)['balance_rial'];

    $settlement = ($this->settle)($this->owner, 1_000, 'bank', 'REF-1', null);

    expect($settlement->amount_rial)->toBe(1_000)
        ->and(OwnerBalance::of($this->owner->id)['balance_rial'])->toBe($balance - 1_000);
});

it('refuses zero and negative settlements', function (int $amount): void {
    expect(fn () => ($this->settle)($this->owner, $amount, null, null, null))
        ->toThrow(ApiException::class);

    expect(Settlement::query()->count())->toBe(0);
})->with([0, -5_000]);

it('refuses a settlement larger than the owner balance', function (): void {
    $balance = OwnerBalance::of($this->owner->id)['balance_rial'];

    expect(fn () => ($this->settle)($this->owner, $balance + 1, null, null, null))
        ->toThrow(ApiException::class);

    // و دقیقاً کل مانده مجاز است.
    ($this->settle)($this->owner, $balance, null, null, null);

    expect(OwnerBalance::of($this->owner->id)['balance_rial'])->toBe(0);
});

it('does not double-record a settlement sent twice with the same idempotency key', function (): void {
    $first = ($this->settle)($this->owner, 1_000, null, null, null, null, 'key-1');
    $second = ($this->settle)($this->owner, 1_000, null, null, null, null, 'key-1');

    expect($first->wasRecentlyCreated)->toBeTrue()
        ->and($second->wasRecentlyCreated)->toBeFalse()
        ->and($second->id)->toBe($first->id)
        ->and(Settlement::query()->count())->toBe(1);

    // کلید دیگر، تسویه دیگر.
    ($this->settle)($this->owner, 1_000, null, null, null, null, 'key-2');

    expect(Settlement::query()->count())->toBe(2);
});
