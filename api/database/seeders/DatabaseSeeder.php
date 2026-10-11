<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * داده اولیه لازم برای کار کردن سیستم.
 *
 * بارها قابل اجراست و داده ادمین را پاک نمی‌کند، پس `install.sh` و
 * `update.sh` بی‌خطر آن را می‌زنند.
 *
 * داده نمونه (محصول و سفارش آزمایشی) در seeder جدا می‌آید و روی سرور
 * اجرا نمی‌شود.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CustomerGroupSeeder::class,
            LoyaltyLevelSeeder::class,
            UnitSeeder::class,
            WarehouseSeeder::class,
        ]);
    }
}
