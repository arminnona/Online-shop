<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ordering\CreditExpiry;
use Illuminate\Console\Command;

/**
 * مانده مصرف‌نشده اعتبارهای منقضی‌شده را می‌بخشد.
 *
 * منطق واقعی در `CreditExpiry` است؛ این دستور فقط صدایش می‌زند و خلاصه
 * را چاپ می‌کند.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class ExpireCreditCommand extends Command
{
    protected $signature = 'shop:expire-credit';

    protected $description = 'بخشیدن مانده مصرف‌نشده اعتبارهای خرید و دستی که تاریخ انقضایشان گذشته';

    public function handle(CreditExpiry $expire): int
    {
        $result = $expire();

        $this->info(sprintf(
            'مشتری بررسی‌شده: %d — منقضی‌شده کامل: %d — مانده بخشیده‌شده: %d',
            $result['customers_processed'],
            $result['entries_expired'],
            $result['entries_written_off'],
        ));

        return self::SUCCESS;
    }
}
