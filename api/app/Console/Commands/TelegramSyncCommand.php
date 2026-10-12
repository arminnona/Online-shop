<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalog\ShopCards;
use App\Domain\Telegram\SyncChannel;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramException;
use Illuminate\Console\Command;

/**
 * کانال‌های پیام‌رسان (تلگرام و بله) را با فروشگاه هم‌گام می‌کند.
 *
 * هر دقیقه از زمان‌بند اجرا می‌شود. هر پیام‌رسانی که توکن یا شناسه کانال
 * نداشته باشد بی‌صدا رد می‌شود، تا محیطی که آن را ندارد خطا نسازد.
 *
 * `--check` فقط بات و دسترسی به پیام‌رسان را آزمایش می‌کند.
 */
final class TelegramSyncCommand extends Command
{
    /** نام کلید `config/services.php` ← برچسب. */
    private const SERVICES = ['telegram' => 'تلگرام', 'bale' => 'بله'];

    protected $signature = 'shop:telegram-sync
        {--check : فقط اتصال بات را آزمایش کن}
        {--only= : فقط یکی از پیام‌رسان‌ها: telegram | bale}
        {--limit=0 : سقف تماس در هر پیام‌رسان (۰ = بی‌سقف)}';

    protected $description = 'هم‌گام‌سازی محصولات موجود با کانال تلگرام و بله';

    public function handle(ShopCards $cards): int
    {
        $only = (string) $this->option('only');
        $failed = false;
        $ran = false;

        foreach (self::SERVICES as $service => $label) {
            if ($only !== '' && $only !== $service) {
                continue;
            }

            $client = new TelegramClient($service);

            if (! $client->isConfigured()) {
                continue;
            }

            $ran = true;

            if ($this->option('check')) {
                $failed = ! $this->check($client, $label) || $failed;

                continue;
            }

            $stats = (new SyncChannel($client, $cards, $service))->run((int) $this->option('limit'));

            $this->components->info(sprintf(
                '%s: ساخته‌شده %d، ویرایش %d، حذف %d، خطا %d',
                $label,
                $stats['created'],
                $stats['edited'],
                $stats['deleted'],
                $stats['failed'],
            ));

            $failed = $stats['failed'] > 0 || $failed;
        }

        if (! $ran) {
            $this->components->warn('هیچ پیام‌رسانی تنظیم نشده (TELEGRAM_* یا BALE_* در .env)؛ خاموش است.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(TelegramClient $client, string $label): bool
    {
        try {
            $me = $client->me();
        } catch (TelegramException $e) {
            $this->components->error($label.': اتصال ناموفق: '.$e->getMessage());

            return false;
        }

        $this->components->info($label.': بات وصل است: @'.($me['username'] ?? '?'));

        return true;
    }
}
