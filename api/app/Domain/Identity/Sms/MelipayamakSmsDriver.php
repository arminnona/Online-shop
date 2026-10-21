<?php

declare(strict_types=1);

namespace App\Domain\Identity\Sms;

use App\Domain\Identity\Mobile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ارسال کد ورود با «ملی پیامک» (rest.payamak-panel.com).
 *
 * **دو حالت کد تأیید:**
 *
 *   ۱. با `MELIPAYAMAK_BODY_ID` (پیشنهادی): قالب (پترن) تأییدشده روی خط خدماتی
 *      اشتراکی (`SendSMS/BaseServiceNumber`). متن قالب را در پنل می‌نویسید و
 *      فقط کد به‌عنوان متغیر می‌رود؛ خط اختصاصی لازم نیست. صفرهای ابتدای کد
 *      می‌مانند چون متغیر رشته است.
 *   ۲. بدون آن: سرویس «ارسال رمز یک‌بارمصرف» (`SendSMS/SendOtp`) که متن ثابت
 *      خودش را دارد و به شمارهٔ فرستنده (`MELIPAYAMAK_FROM`) نیاز دارد.
 *
 * **متن آزاد** (یادآور چک، تأخیر سفارش، ...) با خط خدماتی اشتراکی ممکن نیست؛
 * فقط قالب مجاز است. تا وقتی خط اختصاصی و ارسال آزاد این‌جا وصل نشود، `send()`
 * خطا می‌دهد و فراخوان‌ها (که آن را می‌گیرند) فقط در لاگ می‌نویسند.
 *
 * رمز عبور حساب می‌تواند «کلید API» پنل باشد (خطای ۱۱۰ همین را می‌خواهد). IP
 * سرور هم باید در پنل بین IPهای مجاز باشد (خطاهای ۱۰۹ و -۱۱۱).
 *
 * رمز، کلید و شمارهٔ کامل هرگز در لاگ یا پیام خطا نمی‌آیند.
 *
 * @see https://www.melipayamak.com/api/
 */
final readonly class MelipayamakSmsDriver implements SmsDriver
{
    private const OTP_URL = 'https://rest.payamak-panel.com/api/SendSMS/SendOtp';

    private const TEMPLATE_URL = 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber';

    public function __construct(
        private string $username,
        private string $password,
        private string $from,
        private ?int $bodyId,
    ) {}

    public function sendOtp(string $mobile, string $code, string $message): void
    {
        if ($this->bodyId !== null) {
            $this->post(self::TEMPLATE_URL, [
                'username' => $this->username,
                'password' => $this->password,
                'text' => $code,
                'to' => $mobile,
                'bodyId' => $this->bodyId,
            ], $mobile);

            return;
        }

        if ($this->from === '') {
            throw new SmsDeliveryException('شمارهٔ فرستندهٔ ملی پیامک (MELIPAYAMAK_FROM) تنظیم نشده است.');
        }

        $this->post(self::OTP_URL, [
            'username' => $this->username,
            'password' => $this->password,
            'from' => $this->from,
            'to' => $mobile,
            'code' => $code,
        ], $mobile);
    }

    public function send(string $mobile, string $message): void
    {
        throw new SmsDeliveryException(
            'ارسال متن آزاد با ملی پیامک وصل نیست (فقط کد ورود با قالب یا سرویس OTP).',
        );
    }

    public function name(): string
    {
        return 'melipayamak';
    }

    /** @param  array<string, scalar>  $fields */
    private function post(string $url, array $fields, string $mobile): void
    {
        try {
            $response = Http::asForm()->timeout(10)->connectTimeout(5)->post($url, $fields);
        } catch (ConnectionException $exception) {
            $this->fail($mobile, 'connection', $exception->getMessage());
        }

        $body = $response->json();
        $value = is_array($body) ? (string) ($body['Value'] ?? '') : '';
        $status = is_array($body) ? ($body['RetStatus'] ?? null) : null;

        // موفق: RetStatus=1 و Value شناسهٔ ارسال (recId، عددی و بلند).
        // خطا: Value یک کد کوتاه یا منفی است (جدول کدها در مستندات).
        $ok = $response->successful() && ($status === 1 || (ctype_digit($value) && strlen($value) > 10));

        if (! $ok) {
            $this->fail($mobile, $value !== '' ? $value : 'http-'.$response->status());
        }
    }

    /** @return never */
    private function fail(string $mobile, string $code, string $detail = ''): void
    {
        // علت دقیق فقط در لاگ (با شمارهٔ ماسک‌شده)؛ پیام خطا برای کاربر جزئیاتی نمی‌دهد.
        Log::warning('[sms] melipayamak failed', [
            'mobile' => Mobile::mask($mobile),
            'code' => $code,
            'detail' => $detail,
        ]);

        throw new SmsDeliveryException('ارسال پیامک شکست خورد.');
    }
}
