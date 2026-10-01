<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use Illuminate\Console\Command;

/**
 * یادآوری چک‌های نزدیک سررسید.
 *
 * SPEC بخش ۱۴: «۱۰ روز قبل از سررسید یادآوری ارسال می‌شود.»
 *
 * فقط چک‌هایی که **هنوز پاس نشده‌اند و برنگشته‌اند**: چکِ پاس‌شده کاری
 * ندارد و برگشتی خودش هشدار جدا دارد.
 *
 * `cheque_reminded_at` ذخیره می‌شود تا یادآوری یک بار برود، نه هر روز
 * تا سررسید.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
final class RemindChequeDueCommand extends Command
{
    protected $signature = 'shop:remind-cheques {--days=10 : چند روز قبل از سررسید}';

    protected $description = 'یادآوری چک‌های نزدیک سررسید';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        $cheques = Payment::query()
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereIn('cheque_status', [
                ChequeStatus::Received->value,
                ChequeStatus::Deposited->value,
            ])
            ->whereNotNull('cheque_due_date')
            ->whereDate('cheque_due_date', '<=', now()->addDays($days)->toDateString())
            ->whereNull('cheque_reminded_at')
            ->with('order')
            ->get();

        foreach ($cheques as $cheque) {
            $this->components->twoColumnDetail(
                sprintf('چک %s', $cheque->cheque_number ?? '—'),
                sprintf('سررسید %s', $cheque->cheque_due_date?->toDateString() ?? '—'),
            );

            // جای ارسال پیامک واقعی (فاز ۲).
            $cheque->update(['cheque_reminded_at' => now()]);
        }

        $this->info("یادآوری چک: {$cheques->count()} مورد");

        return self::SUCCESS;
    }
}
