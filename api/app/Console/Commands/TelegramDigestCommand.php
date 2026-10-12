<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Telegram\Bot\BotNotifier;
use Illuminate\Console\Command;

/**
 * خلاصه صبح چک‌ها برای مدیر: معوق، امروز و فردا — با دکمه‌های وضعیت.
 *
 * اگر چک نزدیک سررسیدی نیست، پیامی نمی‌فرستد؛ پیام «همه‌چیز خوب است»
 * هر روز، خیلی زود دیده نمی‌شود.
 */
final class TelegramDigestCommand extends Command
{
    protected $signature = 'shop:telegram-digest';

    protected $description = 'خلاصه صبح چک‌های نزدیک سررسید برای مدیر در تلگرام';

    public function handle(BotNotifier $notifier): int
    {
        if (! $notifier->isConfigured()) {
            return self::SUCCESS;
        }

        $sent = $notifier->chequeDigest();

        $this->components->info($sent ? 'خلاصه چک‌ها فرستاده شد.' : 'چک نزدیک سررسید نیست.');

        return self::SUCCESS;
    }
}
