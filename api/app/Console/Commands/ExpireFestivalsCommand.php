<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Festival;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * جشنواره‌ای که تاریخ پایانش گذشته را غیرفعال می‌کند.
 *
 * SPEC: «جشنواره در تاریخ پایان خودکار غیرفعال می‌شود.» محاسبه لحظه‌ای
 * (`isRunningAt`) خودش جلوی اعمال تخفیف تمام‌شده را می‌گیرد، پس این
 * دستور برای **درستی قیمت** لازم نیست. برای ادمین لازم است: بدون آن،
 * فهرست جشنواره‌ها پر از ردیف‌های «فعال» می‌ماند که فعال نیستند، و
 * تفاوت «تمام شد» و «خاموشش کردم» دیده نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۷
 */
final class ExpireFestivalsCommand extends Command
{
    protected $signature = 'shop:expire-festivals';

    protected $description = 'غیرفعال کردن جشنواره‌هایی که تاریخ پایانشان گذشته است';

    public function handle(): int
    {
        $now = CarbonImmutable::now();

        $expired = Festival::query()
            ->where('is_active', true)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->get();

        foreach ($expired as $festival) {
            // یکی‌یکی و نه `update` انبوه: لاگ فعالیت باید برای هر
            // جشنواره ردیف خودش را داشته باشد.
            $festival->update(['is_active' => false]);
        }

        $this->info("جشنواره غیرفعال‌شده: {$expired->count()}");

        return self::SUCCESS;
    }
}
