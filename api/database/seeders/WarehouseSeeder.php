<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * انبار پیش‌فرض. در این نسخه یک انبار داریم.
 *
 * @see docs/SPEC.md بخش ۹
 */
class WarehouseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        Warehouse::query()->updateOrCreate(
            ['is_default' => true],
            ['name' => 'انبار مرکزی', 'is_active' => true],
        );

        $this->command?->info('انبار پیش‌فرض آماده شد.');
    }
}
