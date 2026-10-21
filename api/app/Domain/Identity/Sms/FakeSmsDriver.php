<?php

declare(strict_types=1);

namespace App\Domain\Identity\Sms;

use PHPUnit\Framework\Assert;

/**
 * درایور تست: پیام‌ها را در حافظه نگه می‌دارد تا تست بتواند بررسی کند
 * چه چیزی به چه شماره‌ای رفت.
 *
 * بدون این، تست OTP مجبور بود لاگ را بخواند یا هش را حدس بزند.
 */
final class FakeSmsDriver implements SmsDriver
{
    /** @var list<array{mobile: string, message: string}> */
    private array $sent = [];

    /** اگر true باشد، هر ارسال شکست می‌خورد — برای تست مسیر خطا. */
    public bool $shouldFail = false;

    public function send(string $mobile, string $message): void
    {
        if ($this->shouldFail) {
            throw new SmsDeliveryException('ارسال پیامک شکست خورد (تست).');
        }

        $this->sent[] = ['mobile' => $mobile, 'message' => $message];
    }

    public function sendOtp(string $mobile, string $code, string $message): void
    {
        $this->send($mobile, $message);
    }

    public function name(): string
    {
        return 'fake';
    }

    /** @return list<array{mobile: string, message: string}> */
    public function sent(): array
    {
        return $this->sent;
    }

    public function count(): int
    {
        return count($this->sent);
    }

    /** @return array{mobile: string, message: string}|null */
    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[count($this->sent) - 1];
    }

    /**
     * کد ورودی که در آخرین پیام آمده است.
     *
     * تست نمی‌تواند کد را از دیتابیس بخواند (فقط هش ذخیره می‌شود)، پس
     * آن را از متن پیام برمی‌دارد — همان کاری که کاربر واقعی می‌کند.
     */
    public function lastCode(): string
    {
        $last = $this->last();

        Assert::assertNotNull($last, 'هیچ پیامکی فرستاده نشده است.');

        preg_match('/\d{4,8}/', $last['message'], $matches);

        Assert::assertNotEmpty($matches, 'در متن پیامک کدی پیدا نشد: '.$last['message']);

        return $matches[0];
    }

    public function reset(): void
    {
        $this->sent = [];
        $this->shouldFail = false;
    }
}
