<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\payTestOrderInFull;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * اعتبار مشتری‌ها از پنل ادمین — اعتبار دستی حذف شده؛ فقط نمایش و یک
 * اکشن گروهی مانده (ACCOUNTING §۶).
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->customer = Customer::factory()->create();

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    };
});

it('finds a customer by mobile or name', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $response = $this->getJson('/api/v1/admin/credit/customers?q='.substr($this->customer->user->mobile, 0, 6));

    $response->assertOk();
    expect($response->json('data.customers.0.id'))->toBe($this->customer->id)
        ->and($response->json('data.customers.0.available_rial'))->toBe(0);
});

it('refuses a search term shorter than two characters', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $response = $this->getJson('/api/v1/admin/credit/customers?q=۹');

    $response->assertOk();
    expect($response->json('data.customers'))->toBe([]);
});

it('keeps customer search behind the credit.view permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/admin/credit/customers?q=۰۹۱۲');

    $response->assertForbidden();
});

it('shows the full credit ledger of a customer, earliest grant first', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $placed = placeTestOrder();
    payTestOrderInFull($placed['order']);

    $response = $this->getJson("/api/v1/admin/customers/{$placed['customer']->id}/credit");

    $response->assertOk();
    expect($response->json('data.customer.id'))->toBe($placed['customer']->id)
        ->and($response->json('data.entries'))->toHaveCount(1)
        ->and($response->json('data.entries.0.source'))->toBe('purchase')
        ->and($response->json('data.entries.0.order_number'))->toBe($placed['order']->number);
});

it('keeps the ledger behind the credit.view permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson("/api/v1/admin/customers/{$this->customer->id}/credit");

    $response->assertForbidden();
});

it('applies the group default credit rate to every member', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $group = CustomerGroup::query()->create([
        'name' => 'گروه آزمون',
        'default_credit_rate_bp' => 700,
    ]);

    $a = Customer::factory()->create(['group_id' => $group->id, 'credit_rate_bp' => 0]);
    $b = Customer::factory()->create(['group_id' => $group->id, 'credit_rate_bp' => 100]);
    $outside = Customer::factory()->create(['credit_rate_bp' => 0]);

    $response = $this->postJson("/api/v1/admin/customer-groups/{$group->id}/apply-credit-default");

    $response->assertOk();
    expect($response->json('data.updated'))->toBe(2)
        ->and($a->fresh()->credit_rate_bp)->toBe(700)
        ->and($b->fresh()->credit_rate_bp)->toBe(700)
        ->and($outside->fresh()->credit_rate_bp)->toBe(0);
});

it('keeps the bulk apply action behind the customer_groups.edit permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $group = CustomerGroup::query()->create(['name' => 'گروه آزمون', 'default_credit_rate_bp' => 500]);

    $response = $this->postJson("/api/v1/admin/customer-groups/{$group->id}/apply-credit-default");

    $response->assertForbidden();
});

it('treats percent and underscore in the search term as literal characters', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    // `%%` اگر الگو بود همه مشتری‌ها را برمی‌گرداند.
    $response = $this->getJson('/api/v1/admin/credit/customers?q='.urlencode('%%'));

    $response->assertOk();
    expect($response->json('data.customers'))->toBe([]);
});

it('paginates the credit ledger and keeps the balance over the whole ledger', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $placed = placeTestOrder();
    payTestOrderInFull($placed['order']);

    $response = $this->getJson("/api/v1/admin/customers/{$placed['customer']->id}/credit?per_page=1");

    $response->assertOk();
    expect($response->json('meta.per_page'))->toBe(1)
        ->and($response->json('meta.total'))->toBe(1)
        ->and($response->json('data.balance.pending_rial'))->toBeGreaterThan(0);
});
