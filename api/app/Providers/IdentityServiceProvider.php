<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Sms\FakeSmsDriver;
use App\Domain\Identity\Sms\LogSmsDriver;
use App\Domain\Identity\Sms\MelipayamakSmsDriver;
use App\Domain\Identity\Sms\SmsDriver;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * اتصال درایور پیامک.
 *
 * درایور از `config('shop.sms.driver')` انتخاب می‌شود تا کد جای دیگری
 * نداند پیامک با چه سرویسی می‌رود. سرویس واقعی در فاز ۲ اضافه می‌شود و
 * فقط یک شرط به این فهرست اضافه خواهد شد.
 *
 * @see docs/DECISIONS.md تصمیم ۲۸
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsDriver::class, function (Application $app): SmsDriver {
            $driver = (string) config('shop.sms.driver');

            // در production پیامک «log» یا «fake» یعنی کد ورود هیچ‌وقت به
            // مشتری نمی‌رسد (و در لاگ می‌ماند). فقط هنگام ساخت درایور
            // (یعنی ارسال واقعی) خطا می‌دهد، نه در دستورهای artisan.
            if ($app->environment('production') && in_array($driver, ['log', 'fake'], true)) {
                logger()->critical('SMS_DRIVER در production نباید log یا fake باشد.', ['driver' => $driver]);

                throw new InvalidArgumentException(
                    "درایور پیامک «{$driver}» در production مجاز نیست؛ SMS_DRIVER را روی سرویس واقعی بگذارید."
                );
            }

            return match ($driver) {
                'log' => new LogSmsDriver($app->make('log')),
                'fake' => new FakeSmsDriver,
                'melipayamak' => new MelipayamakSmsDriver(
                    (string) config('shop.sms.melipayamak.username'),
                    (string) config('shop.sms.melipayamak.password'),
                    (string) config('shop.sms.melipayamak.from'),
                    config('shop.sms.melipayamak.body_id') === null
                        ? null
                        : (int) config('shop.sms.melipayamak.body_id'),
                ),
                default => throw new InvalidArgumentException(
                    sprintf('درایور پیامک «%s» شناخته نشد.', $driver)
                ),
            };
        });
    }
}
