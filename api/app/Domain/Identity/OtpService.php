<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Identity\Sms\SmsDriver;
use App\Exceptions\ApiException;
use App\Models\OtpCode;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ساخت، ارسال و بررسی کد یک‌بارمصرف ورود.
 *
 * محدودیت‌ها (SPEC بخش ۱):
 *   • حداکثر ۱ کد در هر ۲ دقیقه برای هر شماره
 *   • حداکثر ۵ کد در ساعت برای هر شماره
 *   • کد پس از ۲ دقیقه منقضی می‌شود
 *   • پس از ۵ تلاش اشتباه، کد سوخته است
 *
 * شمارش از روی ردیف‌های `otp_codes` انجام می‌شود، نه از کش: با ریستارت
 * Redis محدودیت کسی پاک نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۱ — docs/ARCHITECTURE.md بخش ۷
 */
final readonly class OtpService
{
    public function __construct(private SmsDriver $sms) {}

    /**
     * کد تازه می‌سازد و پیامک می‌کند.
     *
     * @param  string  $mobile  شماره یکسان‌شده ۱۱ رقمی
     * @return int ثانیه‌های باقی‌مانده تا انقضای کد
     *
     * @throws ApiException اگر از محدودیت نرخ گذشته باشد
     */
    public function request(string $mobile, ?string $ip = null): int
    {
        $this->guardRateLimits($mobile, $ip);

        $length = (int) config('shop.otp.length');
        $ttl = (int) config('shop.otp.ttl_seconds');

        // عدد تصادفی امن با طول ثابت؛ صفر ابتدا حفظ می‌شود.
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        // ثبت و ارسال در یک تراکنش: اگر پیامک نرود، ردیف هم نمی‌ماند.
        // وگرنه کاربری که پیامکی نگرفته، دو دقیقه در محدودیت ارسال گیر
        // می‌کرد و راهی برای تلاش دوباره نداشت.
        DB::transaction(function () use ($mobile, $code, $ttl, $ip): void {
            OtpCode::query()->create([
                'mobile' => $mobile,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addSeconds($ttl),
                'request_ip' => $ip,
            ]);

            $this->sms->sendOtp($mobile, $code, $this->message($code, $ttl));
        });

        return $ttl;
    }

    /**
     * کد را بررسی و مصرف می‌کند.
     *
     * @throws ApiException اگر کد اشتباه، منقضی یا سوخته باشد
     */
    public function verify(string $mobile, string $code): void
    {
        $code = Digits::toLatin(trim($code));

        /*
         | خطا پرت نمی‌شود، بلکه برگردانده می‌شود و بعد از پایان تراکنش
         | پرت می‌شود.
         |
         | دلیل: شمردن تلاش اشتباه باید **ثبت بماند**. اگر خطا از داخل
         | تراکنش پرت شود، افزایش `attempts` هم برمی‌گردد و قاعده «پس از
         | ۵ تلاش اشتباه کد می‌سوزد» هیچ‌وقت عمل نمی‌کند.
         */
        $failure = DB::transaction(function () use ($mobile, $code): ?ApiException {
            // ردیف را قفل می‌کنیم تا دو درخواست هم‌زمان نتوانند یک کد را
            // دو بار مصرف کنند یا شمارنده تلاش را خراب کنند.
            $otp = OtpCode::query()
                ->where('mobile', $mobile)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return new ApiException(
                    ErrorCode::OTP_INVALID,
                    'کدی برای این شماره فرستاده نشده است.',
                    422,
                );
            }

            if ($otp->isLocked()) {
                return new ApiException(
                    ErrorCode::OTP_LOCKED,
                    'تلاش‌های ناموفق زیاد بود. کد تازه بگیرید.',
                    429,
                );
            }

            if ($otp->isExpired()) {
                return new ApiException(
                    ErrorCode::OTP_EXPIRED,
                    'کد منقضی شده است. کد تازه بگیرید.',
                    422,
                );
            }

            if (! Hash::check($code, $otp->code_hash)) {
                $otp->increment('attempts');

                $remaining = max(0, (int) config('shop.otp.max_attempts') - $otp->attempts);

                return new ApiException(
                    ErrorCode::OTP_INVALID,
                    'کد وارد‌شده درست نیست.',
                    422,
                    meta: ['remaining_attempts' => $remaining],
                );
            }

            $otp->update(['consumed_at' => now()]);

            return null;
        });

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * ثانیه‌های باقی‌مانده تا اجازه ارسال کد بعدی؛ صفر یعنی همین حالا.
     */
    public function secondsUntilResend(string $mobile): int
    {
        $last = OtpCode::query()
            ->where('mobile', $mobile)
            ->orderByDesc('id')
            ->first();

        if ($last === null) {
            return 0;
        }

        $allowedAt = $last->created_at->addSeconds((int) config('shop.otp.resend_after_seconds'));

        // diffInSeconds در Carbon 3 اعشاری برمی‌گرداند، پس بدون تبدیل
        // صریح، نوع بازگشتی int نقض می‌شود.
        return max(0, (int) ceil(now()->diffInSeconds($allowedAt, false)));
    }

    /**
     * @throws ApiException
     */
    private function guardRateLimits(string $mobile, ?string $ip): void
    {
        $wait = $this->secondsUntilResend($mobile);

        if ($wait > 0) {
            throw new ApiException(
                ErrorCode::TOO_MANY_REQUESTS,
                sprintf('برای دریافت کد تازه %d ثانیه صبر کنید.', $wait),
                429,
                meta: ['retry_after_seconds' => $wait],
            );
        }

        $this->guardDailyCaps($mobile, $ip);

        $perHour = (int) config('shop.otp.max_per_hour');

        $sentInLastHour = OtpCode::query()
            ->where('mobile', $mobile)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($sentInLastHour >= $perHour) {
            throw new ApiException(
                ErrorCode::TOO_MANY_REQUESTS,
                'تعداد کدهای درخواستی در یک ساعت زیاد بود. کمی بعد دوباره تلاش کنید.',
                429,
                meta: ['retry_after_seconds' => 3600],
            );
        }
    }

    /**
     * سقف روزانه: شمارنده از ردیف‌های `otp_codes` می‌آید، پس ریستارت
     * Redis آن را صفر نمی‌کند.
     *
     * @throws ApiException
     */
    private function guardDailyCaps(string $mobile, ?string $ip): void
    {
        $since = now()->subDay();

        $perMobile = OtpCode::query()
            ->where('mobile', $mobile)
            ->where('created_at', '>=', $since)
            ->count();

        $overMobile = $perMobile >= (int) config('shop.otp.max_per_mobile_per_day');

        $overIp = $ip !== null && OtpCode::query()
            ->where('request_ip', $ip)
            ->where('created_at', '>=', $since)
            ->count() >= (int) config('shop.otp.max_per_ip_per_day');

        if ($overMobile || $overIp) {
            throw new ApiException(
                ErrorCode::TOO_MANY_REQUESTS,
                'سقف درخواست کد امروز پر شده است. فردا دوباره تلاش کنید.',
                429,
                meta: ['retry_after_seconds' => 86400],
            );
        }
    }

    private function message(string $code, int $ttlSeconds): string
    {
        $shop = config('app.name');
        $minutes = (int) ceil($ttlSeconds / 60);

        // قالب پیام‌ها در فاز ۲ از تنظیمات خوانده می‌شود.
        return sprintf(
            "%s\nکد ورود شما: %s\nتا %d دقیقه اعتبار دارد.\nاین کد را به کسی ندهید.",
            $shop,
            $code,
            $minutes,
        );
    }
}
