<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LoyaltyLevel;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * سطح پایه‌ی مشتری.
 *
 * سطحی با `min_points = 0` حتماً باید وجود داشته باشد: مشتری تازه در
 * آن شروع می‌کند و `LoyaltyLevel::base()` بدونش خطای پیکربندی می‌دهد.
 * مایگریشن داده هم همین را می‌سازد؛ این seeder برای دیتابیسی است که
 * سطح پایه‌اش پاک شده. اگر ادمین نام یا سقف را عوض کرده باشد، اجرای
 * دوباره آن را برنمی‌گرداند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
class LoyaltyLevelSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        LoyaltyLevel::query()->firstOrCreate(
            ['min_points' => 0],
            [
                'name' => 'پایه',
                'cheque_limit_rial' => 0,
                'ship_before_cheque_clears' => false,
                'sort' => 0,
            ],
        );

        $this->command?->info(
            LoyaltyLevel::query()->count().' سطح مشتری آماده شد (پایه: حداقل امتیاز صفر).'
        );
    }
}
