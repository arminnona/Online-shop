<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Sms\SmsDriver;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * یادآوری سفارش‌های معوق.
 *
 * SPEC بخش ۱۳: سفارشی که تا پایان مهلت پرداخت گروه پرداخت نشود برچسب
 * «معوق» می‌گیرد و پیامک یادآوری می‌گیرد — و **لغو خودکار نمی‌شود**.
 *
 * برچسب معوق را این دستور **نمی‌سازد**: آن مشتق است و از
 * `payment_due_at` و مبلغ پرداخت‌شده درمی‌آید (`Order::scopeOverdue`).
 * اگر ستون داشت، سفارشی که یک ساعت پیش معوق شده تا اجرای بعدی دستور
 * معوق به نظر نمی‌رسید. کاری که این دستور می‌کند فقط **یادآوری** است.
 *
 * `overdue_notified_at` ذخیره می‌شود چون آن تاریخِ یک رویداد است، نه یک
 * وضعیت: بدون آن، هر اجرا یک پیامک تازه می‌فرستاد.
 *
 * فرستادن پیامک فعلاً در لاگ است (SPEC بخش ۱: درایور قابل تعویض، و در
 * توسعه لاگ)؛ اتصال به سرویس واقعی فاز ۲ است.
 *
 * @see docs/SPEC.md بخش ۱۳ — docs/DECISIONS.md تصمیم ۸۶
 */
final class NotifyOverdueOrdersCommand extends Command
{
    public function __construct(private readonly SmsDriver $sms)
    {
        parent::__construct();
    }

    protected $signature = 'shop:notify-overdue {--resend-after-hours=24 : فاصله کمینه دو یادآوری}';

    protected $description = 'یادآوری سفارش‌های معوق به مشتری';

    public function handle(): int
    {
        $resendAfter = (int) $this->option('resend-after-hours');

        $orders = Order::query()
            ->overdue()
            ->where(function ($query) use ($resendAfter): void {
                // یا هنوز یادآوری نگرفته، یا به اندازه کافی گذشته.
                $query->whereNull('overdue_notified_at')
                    ->orWhere('overdue_notified_at', '<', now()->subHours($resendAfter));
            })
            ->with('customer.user')
            ->get();

        $sent = 0;

        foreach ($orders as $order) {
            $this->components->twoColumnDetail(
                $order->number,
                sprintf('%s ریال مانده', number_format($order->outstandingRial())),
            );

            $mobile = $order->customer?->user?->mobile;

            if ($mobile === null || $mobile === '') {
                $this->warn("سفارش {$order->number}: شماره موبایل ندارد؛ یادآوری ثبت نشد.");

                continue;
            }

            // زمان یادآوری فقط وقتی ثبت می‌شود که درایور پیامک واقعاً
            // ارسال را پذیرفته باشد؛ وگرنه اجرای بعدی دوباره تلاش می‌کند.
            try {
                $this->sms->send($mobile, sprintf(
                    'یادآوری: مهلت پرداخت سفارش %s گذشته است. مانده: %s ریال.',
                    $order->number,
                    number_format($order->outstandingRial()),
                ));
            } catch (Throwable $exception) {
                Log::warning('overdue sms failed', ['order' => $order->number, 'error' => $exception->getMessage()]);
                $this->warn("سفارش {$order->number}: ارسال پیامک ناموفق بود.");

                continue;
            }

            $order->update(['overdue_notified_at' => now()]);
            $sent++;
        }

        $this->info("یادآوری معوق: {$sent} از {$orders->count()} سفارش ارسال شد");

        return self::SUCCESS;
    }
}
