<?php

declare(strict_types=1);

use App\Domain\Ordering\CreditLedger;

/*
|--------------------------------------------------------------------------
| مانده واقعی هر ردیف کسب‌شده اعتبار
|--------------------------------------------------------------------------
| بدون دیتابیس، مثل EqualRoundRobinTest.
|
| @see docs/ACCOUNTING.md بخش ۶
*/

beforeEach(function (): void {
    $this->remaining = fn (array $entries, int $spent) => (new CreditLedger)
        ->remainingByEntry($entries, $spent);
});

it('leaves everything untouched when nothing was spent', function (): void {
    $result = ($this->remaining)([
        ['id' => 1, 'amount_rial' => 500_000],
        ['id' => 2, 'amount_rial' => 300_000],
    ], 0);

    expect($result)->toBe([1 => 500_000, 2 => 300_000]);
});

it('consumes the first entry in order before touching the second', function (): void {
    $result = ($this->remaining)([
        ['id' => 1, 'amount_rial' => 500_000],
        ['id' => 2, 'amount_rial' => 300_000],
    ], 400_000);

    expect($result)->toBe([1 => 100_000, 2 => 300_000]);
});

it('spills over into the next entry once the first is exhausted', function (): void {
    $result = ($this->remaining)([
        ['id' => 1, 'amount_rial' => 500_000],
        ['id' => 2, 'amount_rial' => 300_000],
    ], 700_000);

    expect($result)->toBe([1 => 0, 2 => 100_000]);
});

it('zeroes out everything when spending covers the whole balance', function (): void {
    $result = ($this->remaining)([
        ['id' => 1, 'amount_rial' => 500_000],
        ['id' => 2, 'amount_rial' => 300_000],
    ], 800_000);

    expect($result)->toBe([1 => 0, 2 => 0]);
});

it('never goes negative even if spending is reported larger than the balance', function (): void {
    // عملاً نباید اتفاق بیفتد (SpendCredit جلویش را می‌گیرد)، ولی این
    // کلاس خودش هم نباید عدد منفی بدهد.
    $result = ($this->remaining)([
        ['id' => 1, 'amount_rial' => 100_000],
    ], 999_000);

    expect($result)->toBe([1 => 0]);
});

it('respects the given order, not the entry ids', function (): void {
    // ترتیب ورودی، ترتیب مصرف واقعی است (زودتر منقضی اول)؛ اینجا
    // شناسه بزرگ‌تر اول آمده و باید همان اول خرج شود.
    $result = ($this->remaining)([
        ['id' => 9, 'amount_rial' => 200_000],
        ['id' => 2, 'amount_rial' => 200_000],
    ], 200_000);

    expect($result)->toBe([9 => 0, 2 => 200_000]);
});

it('handles an empty ledger', function (): void {
    expect(($this->remaining)([], 0))->toBe([]);
});
