<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Sms\SmsDriver;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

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
    public function __construct(private readonly SmsDriver $sms)
    {
        parent::__construct();
    }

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
            ->whereDate('cheque_due_date', '<=', now((string) config('shop.timezone', 'Asia/Tehran'))->addDays($days)->toDateString())
            ->whereNull('cheque_reminded_at')
            ->with('order.customer.user')
            ->get();

        $sent = 0;

        foreach ($cheques as $cheque) {
            $this->components->twoColumnDetail(
                sprintf('چک %s', $cheque->cheque_number ?? '—'),
                sprintf('سررسید %s', $cheque->cheque_due_date?->toDateString() ?? '—'),
            );

            $mobile = $cheque->order?->customer?->user?->mobile;

            if ($mobile === null || $mobile === '') {
                $this->warn('شماره موبایل مشتری نیست؛ یادآوری ثبت نشد.');

                continue;
            }

            // زمان یادآوری فقط پس از پذیرفته شدن پیامک توسط درایور ثبت می‌شود.
            try {
                $this->sms->send($mobile, sprintf(
                    'یادآوری: چک شماره %s به سررسید %s نزدیک است.',
                    $cheque->cheque_number ?? '—',
                    $cheque->cheque_due_date?->toDateString() ?? '—',
                ));
            } catch (Throwable $exception) {
                Log::warning('cheque sms failed', ['payment' => $cheque->id, 'error' => $exception->getMessage()]);
                $this->warn("چک {$cheque->id}: ارسال پیامک ناموفق بود.");

                continue;
            }

            $cheque->update(['cheque_reminded_at' => now()]);
            $sent++;
        }

        $this->info("یادآوری چک: {$sent} از {$cheques->count()} مورد ارسال شد");

        return self::SUCCESS;
    }
}
