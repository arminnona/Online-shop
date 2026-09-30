<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CustomerGroup;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * گروه‌های مشتری اولیه.
 *
 * گروه «عمومی» پیش‌فرض است و حتماً باید وجود داشته باشد: مهمانی که با
 * کد پیامکی وارد می‌شود در همین گروه حساب می‌گیرد.
 *
 * @see docs/SPEC.md بخش ۲ — docs/DECISIONS.md تصمیم ۳۳
 */
class CustomerGroupSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        CustomerGroup::query()->updateOrCreate(
            ['is_default' => true],
            [
                'name' => 'عمومی',
                'allow_cheque' => false,
                'ship_before_cheque_clears' => false,
                'payment_deadline_hours' => 72,
                'sort' => 0,
            ],
        );

        // گروه‌های عمده‌فروشی نمونه؛ ادمین بعداً عوضشان می‌کند.
        // اگر ادمین اسم یا تنظیمات را تغییر داده باشد، اجرای دوباره
        // seeder آن را برنمی‌گرداند، فقط گروه نبوده را می‌سازد.
        foreach ([
            ['name' => 'عمده سطح ۱', 'payment_deadline_hours' => 72, 'sort' => 10],
            ['name' => 'عمده سطح ۲', 'payment_deadline_hours' => 120, 'sort' => 20, 'allow_cheque' => true],
        ] as $attributes) {
            CustomerGroup::query()->firstOrCreate(
                ['name' => $attributes['name']],
                $attributes + ['is_default' => false],
            );
        }

        $this->command?->info(
            CustomerGroup::query()->count().' گروه مشتری آماده شد (پیش‌فرض: عمومی).'
        );
    }
}
