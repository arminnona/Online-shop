<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * واحدهای فروش اولیه.
 *
 * ضریب تبدیل اینجا نیست: «جعبه» برای هر محصول تعداد متفاوتی است و در
 * جدول `product_units` ثبت می‌شود.
 *
 * @see docs/SPEC.md بخش ۴
 */
class UnitSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $units = [
            ['name' => 'عدد', 'symbol' => 'ع', 'sort' => 0],
            ['name' => 'بسته', 'symbol' => 'بس', 'sort' => 10],
            ['name' => 'جعبه', 'symbol' => 'جع', 'sort' => 20],
            ['name' => 'کارتن', 'symbol' => 'کا', 'sort' => 30],
            ['name' => 'رول', 'symbol' => 'رو', 'sort' => 40],
            ['name' => 'متر', 'symbol' => 'م', 'sort' => 50],
            ['name' => 'کیلوگرم', 'symbol' => 'کگ', 'sort' => 60],
            ['name' => 'لیتر', 'symbol' => 'ل', 'sort' => 70],
        ];

        foreach ($units as $unit) {
            // نام واحد را اگر ادمین عوض کرده باشد برنمی‌گردانیم.
            Unit::query()->firstOrCreate(['name' => $unit['name']], $unit);
        }

        $this->command?->info(Unit::query()->count().' واحد فروش آماده شد.');
    }
}
