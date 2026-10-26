<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Inventory\OwnerType;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * شرکا و موجودی، از دید API.
 *
 * @see docs/SPEC.md بخش ۹
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($admin);
});

it('creates a partner from a name and a type alone', function (): void {
    $this->postJson('/api/v1/admin/owners', [
        'name' => 'شرکت تجهیزات پارس',
        'type' => 'regular',
    ])->assertCreated();

    $owner = Owner::query()->firstOrFail();

    expect($owner->type)->toBe(OwnerType::Regular)
        ->and($owner->commission_rate_bp)->toBe(0)
        ->and($owner->is_active)->toBeTrue();
});

it('stores percentages as basis points', function (): void {
    // ۱۲.۵٪ یعنی ۱۲۵۰ صدم درصد.
    $this->postJson('/api/v1/admin/owners', [
        'name' => 'شریک کارمزدی',
        'type' => 'regular',
        'commission_rate_percent' => 12.5,
    ])->assertCreated();

    expect(Owner::query()->firstOrFail()->commission_rate_bp)->toBe(1250);
});

it('zeroes the percentage that does not apply to the type', function (): void {
    /*
     | شریکی که از اصلی به عادی تبدیل شود نباید سهم قدیمش را در
     | گزارش‌ها نگه دارد.
     */
    $owner = Owner::factory()->core(60)->create();

    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name,
        'type' => 'regular',
        'commission_rate_percent' => 8,
    ])->assertOk();

    $owner->refresh();

    expect($owner->core_share_bp)->toBe(0)
        ->and($owner->commission_rate_bp)->toBe(800);
});

it('reports whether the core shares add up to a hundred percent', function (): void {
    Owner::factory()->core(60)->create();
    Owner::factory()->core(30)->create();

    $response = $this->getJson('/api/v1/admin/owners');

    $response->assertOk();

    // ذخیره را متوقف نمی‌کنیم، ولی پنل باید بتواند هشدار بدهد.
    expect($response->json('meta.core_share_total_bp'))->toBe(9000)
        ->and($response->json('meta.core_share_balanced'))->toBeFalse();
});

it('deactivates instead of deleting a partner that holds stock', function (): void {
    $owner = Owner::factory()->create();
    StockLot::factory()->ownedBy($owner)->holding(5)->create();

    $this->deleteJson("/api/v1/admin/owners/{$owner->id}")->assertOk();

    expect($owner->refresh()->is_active)->toBeFalse();
});

it('really deletes a partner that never held stock', function (): void {
    $owner = Owner::factory()->create();

    $this->deleteJson("/api/v1/admin/owners/{$owner->id}")->assertNoContent();

    expect(Owner::query()->count())->toBe(0);
});

it('filters low stock by the same free quantity as the is_low flag', function (): void {
    // ۱۰ در انبار، همه کنارگذاشته برای پکیج: آزادِ فروش تکی صفر، زیر آستانه ۳.
    $packed = Product::factory()->create(['reserved_for_packages' => 10, 'low_stock_threshold' => 3]);
    $plenty = Product::factory()->create(['reserved_for_packages' => 0, 'low_stock_threshold' => 3]);
    $owner = Owner::factory()->create();

    StockLot::factory()->of($packed)->ownedBy($owner)->holding(10)->create();
    StockLot::factory()->of($plenty)->ownedBy($owner)->holding(10)->create();

    $rows = collect($this->getJson('/api/v1/admin/stock?low_stock=1')->assertOk()->json('data'));

    expect($rows->pluck('product_id')->all())->toContain($packed->id)->not->toContain($plenty->id)
        ->and($rows->firstWhere('product_id', $packed->id)['is_low'])->toBeTrue();
});

it('lists stock per product with the free quantity', function (): void {
    $product = Product::factory()->create(['reserved_for_packages' => 2]);
    $owner = Owner::factory()->create();

    StockLot::factory()->of($product)->ownedBy($owner)
        ->holding(20, reserved: 5)->create(['unit_cost_rial' => 500_000]);

    $response = $this->getJson('/api/v1/admin/stock');

    $response->assertOk();

    $row = collect($response->json('data'))->firstWhere('product_id', $product->id);

    expect($row['on_hand'])->toBe(20)
        ->and($row['reserved'])->toBe(5)
        // آزاد برای فروش تکی: ۲۰ − ۵ رزرو − ۲ کنارگذاشته برای پکیج
        ->and($row['free'])->toBe(13)
        ->and($row['value_rial'])->toBe(10_000_000);
});

it('shows the lots of one product', function (): void {
    $product = Product::factory()->create();
    $owner = Owner::factory()->create();

    StockLot::factory()->of($product)->ownedBy($owner)->holding(7)->create();

    $response = $this->getJson("/api/v1/admin/stock/products/{$product->id}/lots");

    $response->assertOk();

    expect($response->json('data.lots'))->toHaveCount(1)
        ->and($response->json('data.lots.0.free'))->toBe(7)
        ->and($response->json('data.lots.0.owner_name'))->toBe($owner->name);
});

it('adjusts a lot through the API with a reason', function (): void {
    $product = Product::factory()->create();
    $lot = StockLot::factory()->of($product)->holding(10)->create();

    $this->postJson("/api/v1/admin/stock/lots/{$lot->id}/adjust", [
        'delta' => '-۳',
        'reason' => 'شمارش انبار',
    ])->assertOk();

    expect($lot->refresh()->qty_on_hand)->toBe(7);
});

it('refuses an adjustment without a reason', function (): void {
    $lot = StockLot::factory()->holding(10)->create();

    $this->postJson("/api/v1/admin/stock/lots/{$lot->id}/adjust", ['delta' => '-1'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['reason']);
});

it('values the stock per partner', function (): void {
    $a = Owner::factory()->create(['sort' => 1]);
    $b = Owner::factory()->create(['sort' => 2]);

    StockLot::factory()->ownedBy($a)->holding(10)->create(['unit_cost_rial' => 100_000]);
    StockLot::factory()->ownedBy($b)->holding(4)->create(['unit_cost_rial' => 250_000]);

    $response = $this->getJson('/api/v1/admin/stock/by-owner');

    $response->assertOk();

    expect($response->json('data.0.value_rial'))->toBe(1_000_000)
        ->and($response->json('data.1.value_rial'))->toBe(1_000_000);
});

it('serves the inventory value report as JSON and Excel', function (): void {
    StockLot::factory()->ownedBy(Owner::factory()->create())->holding(3)->create(['unit_cost_rial' => 200_000]);

    $this->getJson('/api/v1/admin/reports/inventory')
        ->assertOk()
        ->assertJsonPath('data.0.value_rial', 600_000);

    $this->get('/api/v1/admin/reports/inventory?export=1')
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=inventory-value.xlsx');
});
