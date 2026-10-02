<?php

declare(strict_types=1);

use App\Domain\Ordering\CreditExpiry;
use App\Domain\Ordering\CreditStatus;
use App\Models\CreditEntry;
use App\Models\Customer;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * انقضای اعتبار — مانده مصرف‌نشده بخشیده می‌شود، بدون دست زدن به
 * بخشی که از قبل درست خرج شده (ACCOUNTING §۶).
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->expire = app(CreditExpiry::class);
    $this->customer = Customer::factory()->create();

    $this->balance = fn (): int => (int) $this->customer->creditEntries()
        ->where('status', 'available')
        ->sum('amount_rial');

    $this->grant = fn (int $amount, $expiresAt = null, string $source = 'manual'): CreditEntry => CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'source' => $source,
        'status' => 'available',
        'amount_rial' => $amount,
        'reason' => $source === 'manual' ? 'آزمون' : null,
        'expires_at' => $expiresAt,
    ]);

    $this->spend = fn (int $amount): CreditEntry => CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'source' => 'spend',
        'status' => 'available',
        'amount_rial' => -$amount,
    ]);
});

it('expires an untouched entry by flipping its own status', function (): void {
    $entry = ($this->grant)(500_000, now()->subDay());

    $this->expire->__invoke(now());

    expect($entry->fresh()->status)->toBe(CreditStatus::Expired)
        ->and(($this->balance)())->toBe(0);
});

it('leaves a not-yet-expired entry completely alone', function (): void {
    $entry = ($this->grant)(500_000, now()->addMonth());

    $this->expire->__invoke(now());

    expect($entry->fresh()->status)->toBe(CreditStatus::Available)
        ->and(($this->balance)())->toBe(500_000);
});

it('writes off only the unspent remainder, leaving the spent part alone', function (): void {
    $entry = ($this->grant)(1_000_000, now()->subDay());
    ($this->spend)(300_000);

    $this->expire->__invoke(now());

    // ردیف اصلی دست‌نخورده می‌ماند — بخشی از مبلغش از قبل خرج شده و
    // نباید دوباره از مانده کم شود.
    expect($entry->fresh()->status)->toBe(CreditStatus::Available);

    // ولی ۷۰۰,۰۰۰ باقیمانده باید بخشیده شده باشد، نه آن ۳۰۰,۰۰۰ که
    // واقعاً خرج شد.
    expect(($this->balance)())->toBe(0);

    $writeOff = CreditEntry::query()->where('source', 'expire')->first();
    expect($writeOff)->not->toBeNull()
        ->and($writeOff->amount_rial)->toBe(-700_000);
});

it('does nothing when the entry was already fully spent before expiring', function (): void {
    $entry = ($this->grant)(500_000, now()->subDay());
    ($this->spend)(500_000);

    $this->expire->__invoke(now());

    // چیزی برای بخشیدن نمانده؛ نه وضعیت عوض می‌شود، نه ردیف تازه‌ای ساخته.
    expect($entry->fresh()->status)->toBe(CreditStatus::Available)
        ->and(CreditEntry::query()->where('source', 'expire')->count())->toBe(0)
        ->and(($this->balance)())->toBe(0);
});

it('consumes the earliest-expiring entry first across two grants', function (): void {
    $earlier = ($this->grant)(300_000, now()->addDays(5));
    $later = ($this->grant)(300_000, now()->addDays(30));

    // ۳۰۰,۰۰۰ خرج می‌شود؛ باید کامل از `$earlier` کم شود چون زودتر
    // منقضی می‌شود، نه چون قدیمی‌تر ساخته شده (هر دو هم‌زمان ساخته شدند).
    ($this->spend)(300_000);

    // نقطه زمانی که فقط اولی منقضی شده.
    $this->expire->__invoke(now()->addDays(10));

    // اولی کامل خرج شده بود؛ چیزی برای بخشیدن نمانده.
    expect($earlier->fresh()->status)->toBe(CreditStatus::Available)
        ->and(CreditEntry::query()->where('source', 'expire')->count())->toBe(0);

    // دومی هنوز دست‌نخورده و منقضی هم نشده.
    expect($later->fresh()->status)->toBe(CreditStatus::Available);

    expect(($this->balance)())->toBe(300_000);
});

it('never touches an entry with no expiry date', function (): void {
    $entry = ($this->grant)(500_000, null);

    $this->expire->__invoke(now()->addYears(10));

    expect($entry->fresh()->status)->toBe(CreditStatus::Available)
        ->and(($this->balance)())->toBe(500_000);
});

it('reports how many entries it touched', function (): void {
    ($this->grant)(100_000, now()->subDay());
    $second = Customer::factory()->create();
    CreditEntry::query()->create([
        'customer_id' => $second->id,
        'source' => 'manual',
        'status' => 'available',
        'amount_rial' => 200_000,
        'reason' => 'آزمون',
        'expires_at' => now()->subDay(),
    ]);

    $result = ($this->expire)(now());

    expect($result['customers_processed'])->toBe(2)
        ->and($result['entries_expired'])->toBe(2)
        ->and($result['entries_written_off'])->toBe(0);
});

it('works the same way for expired purchase credit, not just manual', function (): void {
    // اعتبار خرید برخلاف دستی به یک ردیف سفارش واقعی وصل است
    // (CHECK: credit_entries_purchase_has_line)؛ placeTestOrder همان
    // ردیف pending واقعی را می‌سازد، ولی خودش این سه seeder را صدا
    // نمی‌زند — کار صدا زننده است.
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();
    $entry = $placed['order']->creditEntries()->firstOrFail();
    $entry->update(['status' => 'available', 'expires_at' => now()->subDay()]);

    $balance = fn () => (int) $placed['customer']->creditEntries()
        ->where('status', 'available')->sum('amount_rial');

    $before = $balance();
    expect($before)->toBeGreaterThan(0);

    app(CreditExpiry::class)->__invoke(now());

    expect($entry->fresh()->status)->toBe(CreditStatus::Expired)
        ->and($balance())->toBe(0);
});
