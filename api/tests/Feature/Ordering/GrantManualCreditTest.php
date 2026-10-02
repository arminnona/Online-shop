<?php

declare(strict_types=1);

use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\GrantManualCredit;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\UnabsorbedCreditCharge;
use Database\Seeders\CustomerGroupSeeder;

/**
 * اعتبار دستی — ادمین مبلغی به مشتری می‌دهد که پشت هیچ خریدی نیست.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);

    $this->grant = app(GrantManualCredit::class);
    $this->customer = Customer::factory()->create();
});

it('grants an immediately-available credit entry', function (): void {
    $result = ($this->grant)($this->customer, 1_000_000, 'جبران تأخیر ارسال');

    $entry = $result['entry'];

    expect($entry->source)->toBe(CreditSource::Manual)
        ->and($entry->status)->toBe(CreditStatus::Available)
        ->and($entry->amount_rial)->toBe(1_000_000)
        ->and($entry->reason)->toBe('جبران تأخیر ارسال')
        ->and($entry->order_id)->toBeNull();
});

it('refuses a grant without a reason', function (): void {
    expect(fn () => ($this->grant)($this->customer, 100_000, '   '))
        ->toThrow(ApiException::class);
});

it('refuses a zero or negative amount', function (int $amount): void {
    expect(fn () => ($this->grant)($this->customer, $amount, 'دلیل'))
        ->toThrow(ApiException::class);
})->with([0, -1]);

it('splits the cost across active core owners by their share', function (): void {
    $big = Owner::factory()->core(70)->create();
    $small = Owner::factory()->core(30)->create();

    $result = ($this->grant)($this->customer, 1_000_000, 'دلیل');

    $charges = collect($result['charges'])->keyBy('owner_id');

    expect($charges[$big->id]->amount_rial)->toBe(700_000)
        ->and($charges[$small->id]->amount_rial)->toBe(300_000)
        ->and(array_sum($charges->pluck('amount_rial')->all()))->toBe(1_000_000);
});

it('skips an inactive core owner', function (): void {
    Owner::factory()->core(100)->create(['is_active' => false]);
    $active = Owner::factory()->core(100)->create();

    $result = ($this->grant)($this->customer, 500_000, 'دلیل');

    expect($result['charges'])->toHaveCount(1)
        ->and($result['charges'][0]->owner_id)->toBe($active->id);
});

it('charges nobody and still grants the credit when there is no active core owner', function (): void {
    $result = ($this->grant)($this->customer, 500_000, 'دلیل');

    expect($result['charges'])->toBe([])
        ->and($result['entry']->amount_rial)->toBe(500_000);

    expect(UnabsorbedCreditCharge::query()->count())->toBe(0);
});

it('splits equally when no core owner has a configured share yet', function (): void {
    $a = Owner::factory()->core(0)->create();
    $b = Owner::factory()->core(0)->create();

    $result = ($this->grant)($this->customer, 100_000, 'دلیل');

    $charges = collect($result['charges'])->keyBy('owner_id');

    expect($charges[$a->id]->amount_rial)->toBe(50_000)
        ->and($charges[$b->id]->amount_rial)->toBe(50_000);
});

it('accepts an expiry date and stores it on the entry', function (): void {
    $expiresAt = now()->addMonths(3);

    $result = ($this->grant)($this->customer, 200_000, 'دلیل', $expiresAt);

    expect($result['entry']->expires_at?->isSameDay($expiresAt))->toBeTrue();
});
