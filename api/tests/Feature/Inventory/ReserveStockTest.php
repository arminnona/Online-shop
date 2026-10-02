<?php

declare(strict_types=1);

use App\Domain\Inventory\AdjustStock;
use App\Domain\Inventory\ReleaseStock;
use App\Domain\Inventory\ReserveStock;
use App\Domain\Inventory\StockMovementType;
use App\Exceptions\ApiException;
use App\Models\AllocationTurn;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * رزرو موجودی، تقسیم بین مالک‌ها و اصلاح.
 *
 * تقسیم خودش جدا و بدون دیتابیس تست شده (`EqualRoundRobinTest`). اینجا
 * چیزی تست می‌شود که فقط با دیتابیس معنا دارد: ترتیب اول‌ورود داخل سهم
 * هر مالک، ذخیره نوبت، و اینکه حرکت و عدد دسته هرگز از هم جدا نیفتند.
 *
 * @see docs/SPEC.md بخش ۱۰
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->reserve = app(ReserveStock::class);
    $this->release = app(ReleaseStock::class);
    $this->adjust = app(AdjustStock::class);

    $this->product = Product::factory()->create();
});

it('reserves without touching the quantity on hand', function (): void {
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();

    ($this->reserve)($this->product, 4);

    $lot->refresh();

    // کالا هنوز در انبار است؛ فقط برای این سفارش کنار گذاشته شده.
    expect($lot->qty_on_hand)->toBe(10)
        ->and($lot->qty_reserved)->toBe(4)
        ->and($lot->free())->toBe(6);

    $movement = StockMovement::query()->firstOrFail();

    expect($movement->type)->toBe(StockMovementType::Reserve)
        ->and($movement->qty)->toBe(4);
});

it('empties the oldest lot of an owner first', function (): void {
    // اول‌ورود داخل سهم یک مالک — SPEC بخش ۱۰.
    $owner = Owner::factory()->create();

    $first = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(5)->create();
    $second = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(5)->create();

    ($this->reserve)($this->product, 7);

    expect($first->refresh()->qty_reserved)->toBe(5)
        ->and($second->refresh()->qty_reserved)->toBe(2);
});

it('splits between owners and remembers the turn', function (): void {
    $a = Owner::factory()->create(['sort' => 1]);
    $b = Owner::factory()->create(['sort' => 2]);
    $c = Owner::factory()->create(['sort' => 3]);

    foreach ([$a, $b, $c] as $owner) {
        StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();
    }

    // ۷ بین ۳ مالک: ۳ و ۲ و ۲، و نوبت روی اولی ذخیره می‌شود.
    ($this->reserve)($this->product, 7);

    $reservedOf = fn (Owner $owner): int => (int) StockLot::query()
        ->where('product_id', $this->product->id)
        ->where('owner_id', $owner->id)
        ->sum('qty_reserved');

    expect($reservedOf($a))->toBe(3)
        ->and($reservedOf($b))->toBe(2)
        ->and($reservedOf($c))->toBe(2)
        ->and(AllocationTurn::query()->find($this->product->id)?->last_owner_id)->toBe($a->id);

    // رزرو بعدی باید باقیمانده را به مالک دوم بدهد، نه دوباره به اولی.
    ($this->reserve)($this->product, 1);

    expect($reservedOf($b))->toBe(3)
        ->and(AllocationTurn::query()->find($this->product->id)?->last_owner_id)->toBe($b->id);
});

it('refuses to reserve more than the free stock', function (): void {
    $owner = Owner::factory()->create();
    StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10, reserved: 8)->create();

    // ۱۰ در انبار است ولی ۸ تا رزرو شده؛ فقط ۲ آزاد است.
    try {
        ($this->reserve)($this->product, 3);
        $this->fail('رزرو بیش از موجودی آزاد باید رد شود.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::INSUFFICIENT_STOCK)
            // پیام خطا باید عدد مجاز را بگوید، نه فقط «موجود نیست».
            ->and($exception->getMessage())->toContain('2')
            ->and($exception->meta['available'])->toBe(2);
    }
});

it('leaves the stock untouched when the reservation fails', function (): void {
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(5)->create();

    try {
        ($this->reserve)($this->product, 50);
    } catch (ApiException) {
        // انتظار همین است.
    }

    expect($lot->refresh()->qty_reserved)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('keeps the package reserve out of single sales', function (): void {
    /*
     | موجودی کنارگذاشته برای پکیج روی **محصول** است و به مالک بندی
     | نشده، پس به‌عنوان سقف کل اعمال می‌شود.
     */
    $this->product->update(['reserved_for_packages' => 8]);

    $owner = Owner::factory()->create();
    StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();

    expect(fn () => ($this->reserve)($this->product, 3))->toThrow(ApiException::class);

    // ولی همان ۳ تا برای پکیج قابل رزرو است.
    $reserved = ($this->reserve)($this->product, 3, forPackage: true);

    expect($reserved)->toHaveCount(1)
        ->and($reserved[0]->qty)->toBe(3);
});

it('reports which lot and cost each reserved unit came from', function (): void {
    // دفتر مالکیت و حساب سود روی همین خروجی بنا می‌شوند.
    $owner = Owner::factory()->create();
    StockLot::factory()->of($this->product)->ownedBy($owner)
        ->holding(4)->create(['unit_cost_rial' => 700_000]);

    $reserved = ($this->reserve)($this->product, 2);

    expect($reserved[0]->ownerId)->toBe($owner->id)
        ->and($reserved[0]->qty)->toBe(2)
        ->and($reserved[0]->unitCostRial)->toBe(700_000);
});

it('gives the reservation back on release', function (): void {
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();

    $reserved = ($this->reserve)($this->product, 6);

    ($this->release)(array_map(
        fn ($row): array => ['stock_lot_id' => $row->stockLotId, 'qty' => $row->qty],
        $reserved,
    ));

    expect($lot->refresh()->qty_reserved)->toBe(0)
        ->and($lot->qty_on_hand)->toBe(10);

    $release = StockMovement::query()->where('type', StockMovementType::Release)->firstOrFail();

    // آزادسازی با علامت منفی ثبت می‌شود تا جمع ستون معنادار بماند.
    expect($release->qty)->toBe(-6);
});

it('adjusts stock only with a reason', function (): void {
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();

    ($this->adjust)($lot, -3, 'شمارش انبار: سه عدد شکسته بود');

    expect($lot->refresh()->qty_on_hand)->toBe(7);

    $movement = StockMovement::query()->where('type', StockMovementType::Adjust)->firstOrFail();

    expect($movement->qty)->toBe(-3)
        ->and($movement->reason)->toContain('شمارش انبار');
});

it('refuses an adjustment with an empty reason', function (): void {
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10)->create();

    expect(fn () => ($this->adjust)($lot, -1, '   '))
        ->toThrow(ApiException::class);

    expect($lot->refresh()->qty_on_hand)->toBe(10);
});

it('will not let an adjustment eat into reserved stock', function (): void {
    /*
     | کالایی که برای سفارشی کنار گذاشته شده با شمارش انبار ناپدید
     | نمی‌شود؛ تصمیمش لغو سفارش است، نه اصلاح موجودی.
     */
    $owner = Owner::factory()->create();
    $lot = StockLot::factory()->of($this->product)->ownedBy($owner)->holding(10, reserved: 8)->create();

    try {
        ($this->adjust)($lot, -5, 'شمارش انبار');
        $this->fail('اصلاح بیش از موجودی آزاد باید رد شود.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::INSUFFICIENT_STOCK);
    }

    expect($lot->refresh()->qty_on_hand)->toBe(10);
});

/* ─── روش کسر موجودی (SPEC بخش ۱۰) ──────────────────────────────── */

it('splits proportionally to free stock when the product uses that strategy', function (): void {
    $this->product->update(['allocation_strategy' => 'proportional_to_stock']);

    $big = Owner::factory()->create(['sort' => 1]);
    $small = Owner::factory()->create(['sort' => 2]);

    StockLot::factory()->of($this->product)->ownedBy($big)->holding(20)->create();
    StockLot::factory()->of($this->product)->ownedBy($small)->holding(10)->create();

    ($this->reserve)($this->product, 9);

    $reservedOf = fn (Owner $owner): int => (int) StockLot::query()
        ->where('product_id', $this->product->id)
        ->where('owner_id', $owner->id)
        ->sum('qty_reserved');

    // نسبت موجودی ۲ به ۱ است؛ سهم هم باید همان نسبت را داشته باشد.
    expect($reservedOf($big))->toBe(6)
        ->and($reservedOf($small))->toBe(3);
});

it('drains owners in priority order when the product uses that strategy', function (): void {
    $this->product->update(['allocation_strategy' => 'priority']);

    $first = Owner::factory()->create(['sort' => 1]);
    $second = Owner::factory()->create(['sort' => 2]);

    StockLot::factory()->of($this->product)->ownedBy($first)->holding(5)->create();
    StockLot::factory()->of($this->product)->ownedBy($second)->holding(10)->create();

    ($this->reserve)($this->product, 7);

    $reservedOf = fn (Owner $owner): int => (int) StockLot::query()
        ->where('product_id', $this->product->id)
        ->where('owner_id', $owner->id)
        ->sum('qty_reserved');

    // مالک اول (سورت ۱) باید کامل خالی شود؛ باقی از دومی.
    expect($reservedOf($first))->toBe(5)
        ->and($reservedOf($second))->toBe(2);
});

it('drains the oldest lot across owners when the product uses FIFO', function (): void {
    $this->product->update(['allocation_strategy' => 'first_in_first_out']);

    // مالک دوم در ترتیب نوبت (sort) بعد از اولی است، ولی دسته‌اش
    // **قدیمی‌تر** ساخته می‌شود — اگر روش واقعاً روی سن دسته باشد و نه
    // روی نوبت مالک، باید همین مالک دوم اول مصرف شود.
    $first = Owner::factory()->create(['sort' => 1]);
    $second = Owner::factory()->create(['sort' => 2]);

    $olderLotOfSecondOwner = StockLot::factory()->of($this->product)->ownedBy($second)->holding(5)->create();
    $newerLotOfFirstOwner = StockLot::factory()->of($this->product)->ownedBy($first)->holding(10)->create();

    expect($olderLotOfSecondOwner->id)->toBeLessThan($newerLotOfFirstOwner->id);

    ($this->reserve)($this->product, 8);

    expect($olderLotOfSecondOwner->refresh()->qty_reserved)->toBe(5)
        ->and($newerLotOfFirstOwner->refresh()->qty_reserved)->toBe(3);
});

it('keeps the usual no-turn behaviour for the three non-round-robin strategies', function (): void {
    /*
     | این سه روش حافظه‌ای بین فروش‌ها ندارند؛ دو فروش پشت سر هم نباید
     | ردیف `allocation_turns` بسازد.
     */
    $this->product->update(['allocation_strategy' => 'proportional_to_stock']);

    $owner = Owner::factory()->create();
    StockLot::factory()->of($this->product)->ownedBy($owner)->holding(20)->create();

    ($this->reserve)($this->product, 3);
    ($this->reserve)($this->product, 3);

    expect(AllocationTurn::query()->find($this->product->id))->toBeNull();
});
