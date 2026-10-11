<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Loyalty\RecomputeAllLevels;
use Illuminate\Console\Command;

/**
 * سطح همه‌ی مشتری‌های قفل‌نشده را از امتیازشان دوباره می‌سازد.
 *
 * بعد از تعریف یا ویرایش سطح خودکار از پنل انجام می‌شود؛ این دستور برای
 * سطح‌هایی است که پیش از آن، یا مستقیم در دیتابیس، ساخته شده‌اند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
final class RecomputeLevelsCommand extends Command
{
    protected $signature = 'shop:recompute-levels';

    protected $description = 'سطح مشتری‌های قفل‌نشده را از امتیازشان دوباره می‌سازد';

    public function handle(RecomputeAllLevels $recompute): int
    {
        $changed = $recompute();

        $this->info("سطح {$changed} مشتری عوض شد.");

        return self::SUCCESS;
    }
}
