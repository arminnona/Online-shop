<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Loyalty\SyncBouncePenalties;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Models\Payment;
use Illuminate\Console\Command;

/**
 * جریمه‌ی روزانه‌ی امتیازِ چک‌های برگشتی.
 *
 * هر چک برگشتیِ بدهی‌دار برای هر روز از روز برگشت تا امروز یک ردیف
 * `penalty` می‌گیرد (`SyncBouncePenalties`). **اجرای مکرر بی‌خطر است و
 * روزهای جاافتاده را پر می‌کند**: اگر زمان‌بند یک روز نیامد، اجرای بعد
 * همه را جبران می‌کند. چک‌های تسویه‌شده یا لغوشده نادیده گرفته می‌شوند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
 */
final class PenalizeBouncedChequesCommand extends Command
{
    protected $signature = 'shop:penalize-bounced';

    protected $description = 'ثبت جریمه‌ی روزانه‌ی امتیاز برای چک‌های برگشتیِ تسویه‌نشده';

    public function handle(SyncBouncePenalties $penalties): int
    {
        $cheques = Payment::query()
            ->where('method', PaymentMethod::Cheque)
            ->where('cheque_status', ChequeStatus::Bounced)
            ->whereNotNull('bounced_at')
            ->whereHas('order', fn ($order) => $order
                ->where('stage', '<>', 'cancelled')
                ->whereColumn('paid_rial', '<', 'total_rial'))
            ->orderBy('id')
            ->get();

        $rows = 0;

        foreach ($cheques as $cheque) {
            $rows += $penalties($cheque);
        }

        $this->info("جریمه‌ی چک برگشتی: {$rows} ردیف برای {$cheques->count()} چک ثبت شد");

        return self::SUCCESS;
    }
}
