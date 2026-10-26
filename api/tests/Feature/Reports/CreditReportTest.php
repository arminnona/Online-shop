<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * گزارش اعتبار با اعتبار خرج‌شده — پیش‌تر `abs()` روی جمع رشته‌ای
 * PostgreSQL خطای ۵۰۰ می‌داد (OPEN_ISSUES B1).
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $customer = Customer::factory()->create();

    CreditEntry::query()->create([
        'customer_id' => $customer->id,
        'source' => 'refund',
        'status' => 'available',
        'amount_rial' => 1_000_000,
    ]);

    CreditEntry::query()->create([
        'customer_id' => $customer->id,
        'source' => 'spend',
        'status' => 'available',
        'amount_rial' => -780_000,
    ]);

    $staff = User::factory()->create(['type' => 'staff']);
    $staff->assignRole(Role::findOrCreate(Roles::ACCOUNTANT));
    Sanctum::actingAs($staff);
});

it('reports issued, spent and balance when credit has been spent', function (): void {
    $this->getJson('/api/v1/admin/reports/credit')
        ->assertOk()
        ->assertJsonPath('data.issued_rial', 1_000_000)
        ->assertJsonPath('data.spent_rial', 780_000)
        ->assertJsonPath('data.balance_rial', 220_000);
});

it('exports the credit report to Excel', function (): void {
    $this->get('/api/v1/admin/reports/credit?export=1')->assertOk();
});
