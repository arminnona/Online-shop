<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * مشتری‌ها و گروه‌ها، گزارش‌ها، لاگ تغییرات، کاربران و نقش‌ها — بخش‌های
 * باقی‌مانده پنل ادمین (SPEC بخش ۲، ۱۷، ۱۸ و ۱۹).
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    };
});

it('lets the admin define a brand-new customer group beyond the seeded wholesale tiers', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $response = $this->postJson('/api/v1/admin/customer-groups', [
        'name' => 'عمده سطح ۳ (ویژه)',
        'allow_cheque' => true,
        'payment_deadline_hours' => '96',
    ]);

    $response->assertCreated();
    expect(CustomerGroup::query()->where('name', 'عمده سطح ۳ (ویژه)')->exists())->toBeTrue();
});

it('refuses to delete the default customer group', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $default = CustomerGroup::default();

    $response = $this->deleteJson("/api/v1/admin/customer-groups/{$default->id}");

    $response->assertStatus(409);
});

it('moves a customer to another group and updates their credit rate', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $customer = Customer::factory()->create(['credit_rate_bp' => 0]);
    $target = CustomerGroup::query()->where('is_default', false)->firstOrFail();

    $response = $this->putJson("/api/v1/admin/customers/{$customer->id}", [
        'group_id' => $target->id,
        'credit_rate_percent' => 2.5,
    ]);

    $response->assertOk();
    expect($customer->refresh()->group_id)->toBe($target->id)
        ->and($customer->credit_rate_bp)->toBe(250);
});

it('lists customers with search', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $customer = Customer::factory()->create();

    $response = $this->getJson('/api/v1/admin/customers?q='.urlencode($customer->user->mobile));

    $response->assertOk();
    expect($response->json('data.0.id'))->toBe($customer->id);
});

it('creates a staff user with a role and lets them in', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $response = $this->postJson('/api/v1/admin/users', [
        'name' => 'کارمند تازه',
        'mobile' => '09120000000',
        'username' => 'staff-new',
        'password' => 'secret-pass-123',
        'roles' => [Roles::WAREHOUSE_KEEPER],
    ]);

    $response->assertCreated();
    $created = User::query()->where('username', 'staff-new')->firstOrFail();
    expect($created->hasRole(Roles::WAREHOUSE_KEEPER))->toBeTrue()
        ->and($created->canLoginWithPassword())->toBeTrue();
});

it('updates a role permission set but refuses to touch the super admin role', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $role = \Spatie\Permission\Models\Role::query()->where('name', Roles::SHIPPING_CLERK)->firstOrFail();

    $response = $this->putJson("/api/v1/admin/roles/{$role->id}", [
        'permissions' => ['orders.view'],
    ]);
    $response->assertOk();

    $superAdmin = \Spatie\Permission\Models\Role::query()->where('name', Roles::SUPER_ADMIN)->firstOrFail();
    $response = $this->putJson("/api/v1/admin/roles/{$superAdmin->id}", [
        'permissions' => ['orders.view'],
    ]);
    $response->assertStatus(409);
});

it('reports sales grouped by day within a jalali date range', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $response = $this->getJson('/api/v1/admin/reports/sales?group_by=day&from=1400-01-01&to=1410-01-01');

    $response->assertOk();
});

it('shows the activity log entries written by other admin actions', function (): void {
    $admin = ($this->asRole)(Roles::SUPER_ADMIN);

    $group = CustomerGroup::default();
    $group->update(['payment_deadline_hours' => 48]);

    $response = $this->getJson('/api/v1/admin/activity-log');

    $response->assertOk();
    expect($response->json('data'))->not->toBeEmpty();
});
