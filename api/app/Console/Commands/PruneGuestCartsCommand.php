<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Cart;
use Illuminate\Console\Command;

/**
 * پاک‌کردن سبدهای رهاشده مهمان.
 *
 * سبد مهمان (بدون مشتری) که مدتی دست نخورده، دیگر کسی برنمی‌گردد؛
 * کوکی‌اش هم ۳۰ روزه منقضی می‌شود. ردیف‌های سبد با cascade پاک می‌شوند.
 */
final class PruneGuestCartsCommand extends Command
{
    protected $signature = 'shop:prune-guest-carts {--days=30 : سبد مهمان قدیمی‌تر از این‌همه روز}';

    protected $description = 'پاک‌کردن سبدهای رهاشده مهمان';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));

        $deleted = Cart::query()
            ->whereNull('customer_id')
            ->where(function ($query) use ($cutoff): void {
                $query->where('last_activity_at', '<', $cutoff)
                    ->orWhere(function ($inner) use ($cutoff): void {
                        $inner->whereNull('last_activity_at')->where('updated_at', '<', $cutoff);
                    });
            })
            ->delete();

        $this->info("سبد مهمان پاک‌شده: {$deleted}");

        return self::SUCCESS;
    }
}
