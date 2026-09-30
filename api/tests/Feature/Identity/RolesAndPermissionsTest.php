<?php

declare(strict_types=1);

use App\Domain\Identity\Permissions;
use App\Domain\Identity\Roles;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('creates every permission and default role on a fresh database', function (): void {
    // این روی دیتابیس تازه یک بار شکست خورده بود: کش دسترسی‌های spatie
    // خالی پر شده بود و givePermissionTo چیزی پیدا نمی‌کرد.
    expect(Permission::query()->count())->toBe(count(Permissions::all()));
    expect(Role::query()->count())->toBe(count(Permissions::defaultRoles()));
});

it('is safe to run twice', function (): void {
    // install.sh و update.sh هر دو آن را می‌زنند.
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::query()->count())->toBe(count(Permissions::all()));
    expect(Role::query()->count())->toBe(count(Permissions::defaultRoles()));
});

it('does not take away a permission an admin added by hand', function (): void {
    $role = Role::findByName(Roles::SHIPPING_CLERK);
    $role->givePermissionTo(Permissions::REPORTS_SALES);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect($role->fresh()->hasPermissionTo(Permissions::REPORTS_SALES))->toBeTrue();
});

it('gives the super admin every ability without listing them', function (): void {
    $admin = User::factory()->staff()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);

    // دسترسی‌ای که هنوز وجود ندارد هم باید مجاز باشد، تا دسترسی‌های
    // فازهای بعد جا نمانند.
    expect($admin->can(Permissions::SETTINGS_MANAGE))->toBeTrue();
    expect($admin->can('some.future.permission'))->toBeTrue();
});

it('gives a blocked user no ability at all, even as super admin', function (): void {
    $admin = User::factory()->staff()->blocked()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);

    expect($admin->can(Permissions::SETTINGS_MANAGE))->toBeFalse();
});

it('limits each default role to its own area', function (): void {
    $warehouse = User::factory()->staff()->create();
    $warehouse->assignRole(Roles::WAREHOUSE_KEEPER);

    expect($warehouse->can(Permissions::INVENTORY_RECEIVE))->toBeTrue();
    // انباردار نباید قیمت عوض کند یا پرداخت تأیید کند.
    expect($warehouse->can(Permissions::PRICES_EDIT))->toBeFalse();
    expect($warehouse->can(Permissions::PAYMENTS_REVIEW))->toBeFalse();
});

it('keeps the customer and partner roles out of the admin panel', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);

    foreach (array_keys(Permissions::all()) as $permission) {
        expect($user->can($permission))->toBeFalse();
    }
})->with([Roles::CUSTOMER, Roles::PARTNER]);
