<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Permissions;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * دسترسی‌ها و نقش‌های پیش‌فرض.
 *
 * بارها قابل اجراست: دسترسی تازه‌ای که در فازهای بعد اضافه شود با اجرای
 * دوباره ساخته می‌شود و نقش‌هایی که ادمین دست‌کاری کرده دست‌نخورده
 * می‌مانند — فقط نقش‌های پیش‌فرض دسترسی‌های نداشته را می‌گیرند.
 *
 * @see docs/SPEC.md بخش ۱۷
 */
class RolesAndPermissionsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(Permissions::all()) as $permission) {
            Permission::findOrCreate($permission);
        }

        // spatie فهرست دسترسی‌ها را کش می‌کند و همان بالا، وقتی جدول هنوز
        // خالی بود، کش خالی پر شد. بدون پاک کردنش، givePermissionTo روی
        // دیتابیس تازه دسترسی‌ها را پیدا نمی‌کند.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::defaultRoles() as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName);

            // givePermissionTo دسترسی‌های موجود را حذف نمی‌کند، پس اگر
            // ادمین دسترسی‌ای اضافه کرده باشد از بین نمی‌رود.
            if ($permissions !== []) {
                $role->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info(sprintf(
            '%d دسترسی و %d نقش آماده شد.',
            count(Permissions::all()),
            count(Permissions::defaultRoles()),
        ));

        // یادآوری: نقش «مدیر کل» فهرست دسترسی ندارد و با Gate::before در
        // AppServiceProvider همه دسترسی‌ها را می‌گیرد.
    }
}
