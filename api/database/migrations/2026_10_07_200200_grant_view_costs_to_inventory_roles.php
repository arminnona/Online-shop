<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * دسترسی تازه `inventory.view_costs`: نقش‌هایی که `inventory.view` دارند
 * (به‌جز اپراتور محصولات) همان‌طور که قبلاً بهای تمام‌شده را می‌دیدند،
 * می‌بینند. نقش‌های بدون inventory.view دست نمی‌خورند.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $view = DB::table('permissions')->where('name', 'inventory.view')->first();

        if ($view === null) {
            return; // نصب تازه: seeder همه را می‌سازد.
        }

        $costs = DB::table('permissions')->where('name', 'inventory.view_costs')->first();
        $costsId = $costs?->id ?? DB::table('permissions')->insertGetId([
            'name' => 'inventory.view_costs',
            'guard_name' => $view->guard_name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleIds = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->where('role_has_permissions.permission_id', $view->id)
            ->where('roles.name', '!=', 'product-operator')
            ->pluck('roles.id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'permission_id' => $costsId,
                'role_id' => $roleId,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $costs = DB::table('permissions')->where('name', 'inventory.view_costs')->first();

        if ($costs !== null) {
            DB::table('role_has_permissions')->where('permission_id', $costs->id)->delete();
            DB::table('permissions')->where('id', $costs->id)->delete();
        }
    }
};
