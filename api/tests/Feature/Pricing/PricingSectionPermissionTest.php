<?php

declare(strict_types=1);

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * مسیر ذخیره قیمت «یکی از» سه دسترسی را می‌خواهد؛ هر بخش جدا در کنترلر
 * بررسی می‌شود.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
    $this->group = CustomerGroup::default();

    $this->actAs = function (array $permissions): void {
        $role = Role::findOrCreate('pricing-'.implode('-', $permissions));
        $role->syncPermissions($permissions);

        $user = User::factory()->staff()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);
    };
});

it('rejects a base price change from a user who only holds limits.edit', function (): void {
    ($this->actAs)(['limits.edit']);

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 2_000_000,
    ])->assertForbidden();

    expect($this->product->refresh()->base_price_rial)->toBe(1_000_000);
});

it('lets a limits.edit user save limits without sending a base price, and ignores an unchanged price', function (): void {
    ($this->actAs)(['limits.edit']);

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'limits' => [['group_id' => $this->group->id, 'max_per_order' => 50]],
    ])->assertOk();

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'limits' => [['group_id' => $this->group->id, 'max_per_order' => 60]],
    ])->assertOk();

    expect($this->product->purchaseLimits()->firstOrFail()->max_per_order)->toBe(60)
        ->and($this->product->refresh()->base_price_rial)->toBe(1_000_000);
});

it('rejects a festival or limit change from a prices.edit only user, but saves the price', function (): void {
    ($this->actAs)(['prices.edit']);

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'festival' => ['discount_type' => 'percent', 'percent_bp' => 1000],
    ])->assertForbidden();

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'limits' => [['group_id' => $this->group->id, 'max_per_order' => 10]],
    ])->assertForbidden();

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_500_000,
    ])->assertOk();

    expect($this->product->refresh()->base_price_rial)->toBe(1_500_000)
        ->and($this->product->festival()->exists())->toBeFalse();
});
