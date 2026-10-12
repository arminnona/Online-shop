<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Telegram\SyncChannel;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramException;
use Illuminate\Console\Command;

/**
 * کانال تلگرام را با فروشگاه هم‌گام می‌کند.
 *
 * هر دقیقه از زمان‌بند اجرا می‌شود. بدون توکن یا شناسه کانال بی‌صدا
 * کاری نمی‌کند، تا محیطی که تلگرام ندارد خطا نسازد.
 *
 * `--check` فقط بات و دسترسی به تلگرام را آزمایش می‌کند.
 */
final class TelegramSyncCommand extends Command
{
    protected $signature = 'shop:telegram-sync
        {--check : فقط اتصال بات را آزمایش کن}
        {--limit=0 : سقف تماس تلگرام در این اجرا (۰ = بی‌سقف)}';

    protected $description = 'هم‌گام‌سازی محصولات موجود با کانال تلگرام';

    public function handle(TelegramClient $client, SyncChannel $sync): int
    {
        if (! $client->isConfigured()) {
            $this->components->warn('TELEGRAM_BOT_TOKEN یا TELEGRAM_CHANNEL_ID تنظیم نشده؛ تلگرام خاموش است.');

            return self::SUCCESS;
        }

        if ($this->option('check')) {
            try {
                $me = $client->me();
            } catch (TelegramException $e) {
                $this->components->error('اتصال به تلگرام ناموفق: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->components->info('بات وصل است: @'.($me['username'] ?? '?'));

            return self::SUCCESS;
        }

        $stats = $sync->run((int) $this->option('limit'));

        $this->components->info(sprintf(
            'ساخته‌شده %d، ویرایش %d، حذف %d، خطا %d',
            $stats['created'],
            $stats['edited'],
            $stats['deleted'],
            $stats['failed'],
        ));

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
