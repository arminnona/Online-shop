<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * سفارشی که ادمین به‌جای مشتری ثبت می‌کند.
 *
 *   • `placed_by_user_id`: کارمندی که سفارش را ثبت کرده؛ خالی یعنی خود مشتری.
 *   • `beyond_standard`: ادمین از سقف یا تاریخ یا نرخ استاندارد چک گذشته.
 *   • `beyond_notes`: متن همان هشدارها، نسخهٔ ثابت لحظهٔ ثبت، تا حسابدار
 *     بداند دقیقاً چه چیزی از حد گذشته است.
 *
 * دو دسترسی تازه هم برای نصب موجود ساخته می‌شود؛ ثبت سفارش برای مشتری به
 * نقش‌هایی که سفارش را تأیید می‌کنند می‌رسد و عبور از سقف‌ها به هیچ نقشی
 * (فقط مدیرکل، یا هر نقشی که ادمین دستی بدهد).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('placed_by_user_id')->nullable()->after('customer_id')
                ->constrained('users')->nullOnDelete();
            $table->boolean('beyond_standard')->default(false)->after('cheque_term_days');
            $table->json('beyond_notes')->nullable()->after('beyond_standard');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Permission::query()->where('name', 'orders.confirm')->exists()) {
            return;
        }

        Permission::findOrCreate('orders.create_for_customer');
        Permission::findOrCreate('orders.exceed_limits');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'orders.confirm'))
            ->each(fn (Role $role) => $role->givePermissionTo('orders.create_for_customer'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('placed_by_user_id');
            $table->dropColumn(['beyond_standard', 'beyond_notes']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', ['orders.create_for_customer', 'orders.exceed_limits'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
