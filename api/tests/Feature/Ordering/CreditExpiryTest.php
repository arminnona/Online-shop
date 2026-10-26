<?php

declare(strict_types=1);

use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ordering\CreditExpiry;
use App\Domain\Ordering\CreditStatus;
use App\Models\CreditEntry;
use App\Models\CreditExpiryRefund;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * انقضای اعتبار — مانده مصرف‌نشده بخشیده می‌شود، بدون دست زدن به
 * بخشی که از قبل درست خرج شده (ACCOUNTING §۶).
 *
 * اعتبار دستی حذف شده؛ فقط اعتبار خرید می‌ماند که به یک ردیف سفارش
 * واقعی وصل است (CHECK: credit_entries_purchase_has_line). برای تست‌
 * های این فایل که روی **مکانیزم** انقضا تمرکز دارند نه حساب‌و‌کتاب
 * خرید، یک سفارش واقعی (`placeTestOrder`) فقط برای داشتن یک
 * `order_line_id` معتبر ساخته می‌شود؛ مبلغ و انقضای هر ردیف دست‌ساز و
 * دلخواه است.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->expire = app(CreditExpiry::class);

    $placed = placeTestOrder();
    $this->customer = $placed['customer'];
    $this->orderLineId = $placed['order']->lines->first()->id;

    // اعتبار خودکارِ خودِ سفارش را خنثی می‌کند تا هر تست فقط روی
    // ردیف‌هایی که خودش می‌سازد حساب باز کند.
    CreditEntry::query()->where('customer_id', $this->customer->id)->delete();

    $this->balance = fn (): int => (int) $this->customer->creditEntries()
        ->where('status', 'available')
        ->sum('amount_rial');

    $this->grant = fn (int $amount, $expiresAt = null): CreditEntry => CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'order_line_id' => $this->orderLineId,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => $amount,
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
    $second = placeTestOrder();
    CreditEntry::query()->where('customer_id', $second['customer']->id)
        ->where('source', 'purchase')->delete();
    CreditEntry::query()->create([
        'customer_id' => $second['customer']->id,
        'order_line_id' => $second['order']->lines->first()->id,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => 200_000,
        'expires_at' => now()->subDay(),
    ]);

    $result = ($this->expire)(now());

    expect($result['customers_processed'])->toBe(2)
        ->and($result['entries_expired'])->toBe(2)
        ->and($result['entries_written_off'])->toBe(0);
});

it('refunds the unspent expired amount to the owner of that order line', function (): void {
    $entry = ($this->grant)(500_000, now()->subDay());

    $share = $entry->orderLine->ownerShares->first();
    $ownerId = $share->owner_id;
    $balanceBefore = OwnerBalance::of($ownerId)['earned_rial'];

    $this->expire->__invoke(now());

    $balanceAfter = OwnerBalance::of($ownerId)['earned_rial'];

    expect($balanceAfter - $balanceBefore)->toBe(500_000)
        ->and((int) CreditExpiryRefund::query()->where('owner_id', $ownerId)->sum('amount_rial'))
        ->toBe(500_000);
});

it('does not refund the owner for the spent part of a partially-used entry', function (): void {
    $entry = ($this->grant)(1_000_000, now()->subDay());
    ($this->spend)(300_000);

    $share = $entry->orderLine->ownerShares->first();
    $ownerId = $share->owner_id;

    $this->expire->__invoke(now());

    expect((int) CreditExpiryRefund::query()->where('owner_id', $ownerId)->sum('amount_rial'))
        ->toBe(700_000);
});

it('is idempotent: expiring a partly-spent entry again changes nothing', function (): void {
    $entry = ($this->grant)(1_000_000, now()->subDay());
    ($this->spend)(300_000);

    $this->expire->__invoke(now());
    $this->expire->__invoke(now());
    $this->expire->__invoke(now()->addDay());

    // یک بخشش و یک بازگشت سود، نه یکی در هر اجرا.
    expect(CreditEntry::query()->where('source', 'expire')->count())->toBe(1)
        ->and((int) CreditExpiryRefund::query()->where('credit_entry_id', $entry->id)->sum('amount_rial'))
        ->toBe(700_000)
        ->and(($this->balance)())->toBe(0);
});

it('keeps a later entry untouched when an earlier partly-spent one is expired twice', function (): void {
    ($this->grant)(1_000_000, now()->subDay());
    $later = ($this->grant)(400_000, now()->addMonth());
    ($this->spend)(300_000);

    $this->expire->__invoke(now());
    $this->expire->__invoke(now());

    expect($later->fresh()->status)->toBe(CreditStatus::Available)
        ->and(($this->balance)())->toBe(400_000);
});

it('does not let a negative purchase delta inflate what later entries have consumed', function (): void {
    $expiring = ($this->grant)(500_000, now()->subDay());
    $later = ($this->grant)(400_000, now()->addMonth());

    // دلتای منفی مرجوعی همان ردیف سفارش.
    CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'order_line_id' => $this->orderLineId,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => -100_000,
    ]);

    expect(($this->balance)())->toBe(800_000);

    $this->expire->__invoke(now());

    // از ۵۰۰,۰۰۰ ردیف منقضی، ۱۰۰,۰۰۰ را مرجوعی قبلاً برداشته؛ فقط
    // ۴۰۰,۰۰۰ بخشیده می‌شود و ردیف دوم دست‌نخورده می‌ماند.
    $writeOff = CreditEntry::query()->where('source', 'expire')->sole();

    expect($writeOff->amount_rial)->toBe(-400_000)
        ->and($later->fresh()->status)->toBe(CreditStatus::Available)
        ->and(($this->balance)())->toBe(400_000);
});

/*
 | اعتبار برگشته از لغو سفارش، تاریخ انقضای خودش را ندارد؛ ولی انقضا آن را
 | «مصرفِ خنثی‌شده» می‌شمارد، پس ردیف کسب اصلی دوباره مانده پیدا می‌کند و با
 | همان تاریخ خودش منقضی می‌شود. راه دور زدن انقضا با خرج و لغو بسته است.
 */
it('expires credit refunded by a cancelled order on the original date', function (): void {
    ($this->grant)(500_000, now()->subDay());
    ($this->spend)(500_000);

    CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'source' => 'refund',
        'status' => 'available',
        'amount_rial' => 500_000,
    ]);

    expect(($this->balance)())->toBe(500_000);

    $this->expire->__invoke(now());

    expect(($this->balance)())->toBe(0);
});

it('expires credit refunded after its original date already passed', function (): void {
    ($this->grant)(500_000, now()->subDays(5));
    ($this->spend)(500_000);

    // انقضا پیش از لغو اجرا شده و چیزی برای بخشیدن نبود.
    $this->expire->__invoke(now()->subDays(3));

    CreditEntry::query()->create([
        'customer_id' => $this->customer->id,
        'source' => 'refund',
        'status' => 'available',
        'amount_rial' => 500_000,
    ]);

    $this->expire->__invoke(now());

    expect(($this->balance)())->toBe(0);
});
