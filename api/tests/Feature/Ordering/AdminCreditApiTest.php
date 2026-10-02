<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * اعتبار دستی از پنل ادمین.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->customer = Customer::factory()->create();

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    };
});

it('grants manual credit and reports the per-owner cost split', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $owner = Owner::factory()->core(100)->create();

    $response = $this->postJson('/api/v1/admin/credit/grant', [
        'customer_id' => $this->customer->id,
        'amount_rial' => 500_000,
        'reason' => 'جبران تأخیر ارسال',
    ]);

    $response->assertCreated();
    expect($response->json('data.entry.amount_rial'))->toBe(500_000)
        ->and($response->json('data.charges.0.owner_id'))->toBe($owner->id)
        ->and($response->json('data.charges.0.amount_rial'))->toBe(500_000);

    expect((int) $this->customer->creditEntries()->where('status', 'available')->sum('amount_rial'))
        ->toBe(500_000);
});

it('refuses a grant without a reason', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $response = $this->postJson('/api/v1/admin/credit/grant', [
        'customer_id' => $this->customer->id,
        'amount_rial' => 100_000,
        'reason' => '',
    ]);

    $response->assertStatus(422);
});

it('keeps manual credit behind the credit.grant permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/admin/credit/grant', [
        'customer_id' => $this->customer->id,
        'amount_rial' => 100_000,
        'reason' => 'دلیل',
    ]);

    $response->assertForbidden();
});

it('finds a customer by mobile or name for the grant form', function (): void {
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

it('lists manual grants, newest first', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $this->postJson('/api/v1/admin/credit/grant', [
        'customer_id' => $this->customer->id,
        'amount_rial' => 100_000,
        'reason' => 'اول',
    ]);

    $this->postJson('/api/v1/admin/credit/grant', [
        'customer_id' => $this->customer->id,
        'amount_rial' => 200_000,
        'reason' => 'دوم',
    ]);

    $response = $this->getJson('/api/v1/admin/credit');

    $response->assertOk();
    expect($response->json('data.0.reason'))->toBe('دوم')
        ->and($response->json('data.1.reason'))->toBe('اول');
});

it('keeps the list behind the credit.view permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/admin/credit');

    $response->assertForbidden();
});
