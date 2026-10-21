<?php

declare(strict_types=1);

namespace App\Domain\Identity\Sms;

use App\Domain\Identity\Mobile;
use Illuminate\Log\LogManager;

/**
 * درایور توسعه: پیام را در لاگ می‌نویسد و چیزی نمی‌فرستد.
 *
 * شماره ماسک می‌شود، ولی **متن پیام کامل** نوشته می‌شود — چون توسعه‌دهنده
 * باید کد ورود را از لاگ بردارد. همین دلیل است که این درایور فقط برای
 * توسعه است و روی سرور واقعی نباید فعال بماند.
 *
 * @see docs/SPEC.md بخش ۱
 */
final readonly class LogSmsDriver implements SmsDriver
{
    public function __construct(private LogManager $log) {}

    public function send(string $mobile, string $message): void
    {
        $this->log->info('[sms] '.$message, [
            'mobile' => Mobile::mask($mobile),
            'driver' => $this->name(),
        ]);
    }

    public function sendOtp(string $mobile, string $code, string $message): void
    {
        $this->send($mobile, $message);
    }

    public function name(): string
    {
        return 'log';
    }
}
