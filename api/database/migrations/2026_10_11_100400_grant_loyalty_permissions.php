<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * دسترسی‌های سطح و امتیاز را به نقش‌هایی می‌دهد که گروه مشتری را مدیریت می‌کنند.
 *
 * `RolesAndPermissionsSeeder` هم همین را برای نصب تازه می‌سازد؛ این
 * مایگریشن برای **نصب موجود** است که نقش‌هایش را ادمین دست‌کاری کرده
 * و seeder فقط نقش‌های پیش‌فرض را پر می‌کند. روی دیتابیس بی‌نقش (نصب
 * تازه، تست) کاری نمی‌کند.
 *
 * @see docs/LOYALTY_PLAN.md — docs/SPEC.md بخش ۱۷
 */
return new class extends Migration
{
    private const NEW_PERMISSIONS = ['loyalty.view', 'loyalty.manage', 'loyalty.adjust'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Permission::query()->where('name', 'customer_groups.edit')->exists()) {
            return;
        }

        foreach (self::NEW_PERMISSIONS as $name) {
            Permission::findOrCreate($name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'customer_groups.edit'))
            ->each(fn (Role $role) => $role->givePermissionTo(self::NEW_PERMISSIONS));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', self::NEW_PERMISSIONS)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
