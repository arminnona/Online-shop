<?php

declare(strict_types=1);

use App\Domain\Pricing\SavePriceRows;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;

/**
 * ذخیره پله‌های قیمتی و تاریخچه.
 *
 * @see docs/SPEC.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->saver = app(SavePriceRows::class);
    $this->group = CustomerGroup::default();
    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
});

it('creates rows and records each one as a new price', function (): void {
    $this->saver->save($this->product, $this->group->id, [
        ['min_qty' => 1, 'price_rial' => 950_000],
        ['min_qty' => 10, 'price_rial' => 900_000],
    ]);

    expect($this->product->priceRows()->count())->toBe(2);

    $changes = $this->product->priceChanges()->get();

    expect($changes)->toHaveCount(2);
    expect($changes->pluck('old_price_rial')->all())->toBe([null, null]);
});

it('records the old and the new price when a row changes', function (): void {
    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);
    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 880_000]]);

    $latest = $this->product->priceChanges()->first();

    expect($latest->old_price_rial)->toBe(950_000);
    expect($latest->new_price_rial)->toBe(880_000);
    expect($this->product->priceRows()->count())->toBe(1);
});

it('does not record a change when the price is saved unchanged', function (): void {
    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);
    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);

    expect($this->product->priceChanges()->count())->toBe(1);
});

/**
 * فهرستی که می‌رسد **کل** پله‌های آن گروه است: ردیفی که نیامده حذف شده.
 */
it('deletes a row that is missing from the list and records the deletion', function (): void {
    $this->saver->save($this->product, $this->group->id, [
        ['min_qty' => 1, 'price_rial' => 950_000],
        ['min_qty' => 10, 'price_rial' => 900_000],
    ]);

    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);

    expect($this->product->priceRows()->count())->toBe(1);

    $deletion = $this->product->priceChanges()
        ->whereNull('new_price_rial')
        ->firstOrFail();

    expect($deletion->old_price_rial)->toBe(900_000);
    expect($deletion->min_qty)->toBe(10);
});

it('leaves another group alone', function (): void {
    $other = CustomerGroup::factory()->create();

    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);
    $this->saver->save($this->product, $other->id, [['min_qty' => 1, 'price_rial' => 800_000]]);

    expect($this->product->priceRows()->count())->toBe(2);
    expect($this->product->priceRows()->where('group_id', $this->group->id)->value('price_rial'))
        ->toBe(950_000);
});

it('records a base price change with no group', function (): void {
    $this->saver->recordBaseChange($this->product, 1_000_000, 1_200_000);

    $change = $this->product->priceChanges()->firstOrFail();

    // گروه و حداقل تعداد خالی‌اند: این تغییر ردیف جدول قیمت نیست.
    expect($change->group_id)->toBeNull();
    expect($change->min_qty)->toBeNull();
    expect($change->new_price_rial)->toBe(1_200_000);
});

it('does not record a base change that changes nothing', function (): void {
    $this->saver->recordBaseChange($this->product, 1_000_000, 1_000_000);

    expect($this->product->priceChanges()->count())->toBe(0);
});

it('remembers who changed the price', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->saver->save($this->product, $this->group->id, [['min_qty' => 1, 'price_rial' => 950_000]]);

    expect($this->product->priceChanges()->firstOrFail()->user_id)->toBe($user->id);
});
