<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Telegram\Bot\AdminBot;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * بات مدیریت تلگرام را با long-polling اجرا می‌کند.
 *
 * وب‌هوک آدرس عمومی HTTPS می‌خواهد که در توسعه (localhost) نیست؛
 * polling همه‌جا کار می‌کند. این دستور یک پردازش همیشه‌روشن است
 * (سرویس `telegram-bot` در docker-compose) و بعد از `--max-time` ثانیه
 * خودش خارج می‌شود تا داکر دوباره بالایش بیاورد و حافظه‌اش پاک شود.
 *
 * فقط **یک** نمونه باید اجرا شود؛ تلگرام دو getUpdates هم‌زمان را رد می‌کند.
 */
final class TelegramBotCommand extends Command
{
    private const OFFSET_KEY = 'tgbot:offset';

    protected $signature = 'shop:telegram-bot
        {--max-time=3600 : بعد از این تعداد ثانیه خارج شو}
        {--once : یک دور بپرس و خارج شو (برای آزمایش)}';

    protected $description = 'اجرای بات مدیریت تلگرام (فیش، چک، تیکت، گزارش)';

    public function handle(TelegramClient $client, AdminBot $bot): int
    {
        // بدون توکن کاری از دستمان برنمی‌آید. بدون شناسه مدیر ولی روشن می‌ماند:
        // اولین /start شناسه چت را برمی‌گرداند تا در .env گذاشته شود.
        if (! $client->hasToken()) {
            $this->components->warn('TELEGRAM_ADMIN_BOT_TOKEN تنظیم نشده؛ بات مدیریت خاموش است.');

            // اگر این‌جا بمیرد، داکر هر چند ثانیه دوباره بالایش می‌آورد و لاگ را پر می‌کند.
            if (! $this->option('once')) {
                sleep(300);
            }

            return self::SUCCESS;
        }

        try {
            $client->deleteWebhook();
        } catch (TelegramException|ConnectionException $e) {
            Log::warning('telegram deleteWebhook failed', ['error' => $e->getMessage()]);
        }

        $deadline = time() + (int) $this->option('max-time');
        $offset = (int) Cache::get(self::OFFSET_KEY, 0);

        $this->components->info('بات مدیریت روشن شد.');

        do {
            try {
                foreach ($client->getUpdates($offset, $this->option('once') ? 0 : max(1, (int) config('services.telegram.poll_seconds', 25))) as $update) {
                    $offset = (int) $update['update_id'] + 1;
                    Cache::forever(self::OFFSET_KEY, $offset);

                    try {
                        $bot->handle($update);
                    } catch (Throwable $e) {
                        // یک پیام خراب نباید کل بات را بخواباند.
                        report($e);
                    }
                }
            } catch (TelegramException|ConnectionException $e) {
                Log::warning('telegram getUpdates failed', ['error' => $e->getMessage()]);
                sleep(max(5, $e instanceof TelegramException ? $e->retryAfter : 5));
            }
        } while (! $this->option('once') && time() < $deadline);

        return self::SUCCESS;
    }
}
