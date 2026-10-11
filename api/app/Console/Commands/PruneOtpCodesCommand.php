<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OtpCode;
use Illuminate\Console\Command;

/**
 * پاک‌کردن کدهای یک‌بارمصرف قدیمی.
 *
 * ردیف `otp_codes` بعد از انقضا فقط حجم است. ولی سقف روزانه ارسال هم
 * از همین ردیف‌ها شمرده می‌شود، پس چند روز نگه داشته می‌شوند (پیش‌فرض
 * ۷ روز) تا بررسی سوءاستفاده هم ممکن بماند.
 */
final class PruneOtpCodesCommand extends Command
{
    protected $signature = 'shop:prune-otp-codes {--days=7 : کدهای قدیمی‌تر از این تعداد روز پاک می‌شوند}';

    protected $description = 'پاک کردن کدهای ورود یک‌بارمصرف قدیمی';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $deleted = OtpCode::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("کد پاک‌شده: {$deleted}");

        return self::SUCCESS;
    }
}
