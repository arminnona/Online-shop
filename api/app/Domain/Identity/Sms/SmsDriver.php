<?php

declare(strict_types=1);

namespace App\Domain\Identity\Sms;

/**
 * سرویس پیامک از طریق این رابط وصل می‌شود.
 *
 * سرویس واقعی در فاز ۲ انتخاب می‌شود؛ تا آن موقع درایور «لاگ» کار
 * می‌کند. کد جای دیگری نباید بداند پیامک با چه سرویسی می‌رود.
 *
 * @see docs/SPEC.md بخش ۱ — docs/DECISIONS.md تصمیم ۲۸
 */
interface SmsDriver
{
    /**
     * یک پیامک می‌فرستد.
     *
     * @param  string  $mobile  شماره یکسان‌شده ۱۱ رقمی
     * @param  string  $message  متن پیام
     *
     * @throws SmsDeliveryException اگر ارسال شکست بخورد
     */
    public function send(string $mobile, string $message): void;

    /**
     * کد ورود (OTP) می‌فرستد.
     *
     * جدا از `send` است چون بعضی سرویس‌ها کد تأیید را با قالب یا سرویس مخصوص
     * می‌فرستند و به خود کد نیاز دارند، نه فقط متن؛ درایورهای لاگ و آزمایشی
     * همان `message` را می‌فرستند.
     *
     * @param  string  $mobile  شماره یکسان‌شده ۱۱ رقمی
     * @param  string  $code  خود کد (صفر ابتدایی حفظ می‌شود)
     * @param  string  $message  متن کامل پیام، برای درایورهایی که متن آزاد می‌فرستند
     *
     * @throws SmsDeliveryException اگر ارسال شکست بخورد
     */
    public function sendOtp(string $mobile, string $code, string $message): void;

    /** نام درایور، برای لاگ و صفحه تنظیمات. */
    public function name(): string;
}
