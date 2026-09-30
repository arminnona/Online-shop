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

    /** نام درایور، برای لاگ و صفحه تنظیمات. */
    public function name(): string;
}
