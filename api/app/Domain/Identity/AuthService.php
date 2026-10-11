<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * ورود و خروج.
 *
 * دو راه ورود وجود دارد و هر دو به همین‌جا می‌رسند، تا قاعده «کاربر
 * مسدود وارد نمی‌شود» و ثبت زمان آخرین ورود یک جا باشد.
 *
 * @see docs/SPEC.md بخش ۱
 */
final readonly class AuthService
{
    public function __construct(private OtpService $otp) {}

    /**
     * ورود با کد یک‌بارمصرف.
     *
     * اگر شماره حساب نداشته باشد، حساب خودکار در گروه «عمومی» ساخته
     * می‌شود — همان چیزی که برای خرید مهمان لازم است.
     *
     * @see docs/DECISIONS.md تصمیم ۳۳
     *
     * @throws ApiException
     */
    public function loginWithOtp(string $mobile, string $code): User
    {
        $this->otp->verify($mobile, $code);

        $user = DB::transaction(function () use ($mobile): User {
            $user = User::query()->where('mobile', $mobile)->first();

            if ($user !== null) {
                // کارمند به داده مالی دسترسی دارد؛ ورود او فقط با رمز است،
                // نه با پیامکی که سیم‌کارتش را می‌شود جابه‌جا کرد.
                if ($user->type === UserType::Staff) {
                    throw new ApiException(
                        ErrorCode::FORBIDDEN,
                        'حساب کارمندی فقط با نام کاربری و رمز وارد می‌شود.',
                        403,
                    );
                }

                return $user;
            }

            return $this->registerCustomer($mobile);
        });

        $this->guardActive($user);
        $this->completeLogin($user);

        return $user;
    }

    /**
     * ورود با نام کاربری (یا موبایل) و رمز.
     *
     * @throws ApiException
     */
    public function loginWithPassword(string $identifier, string $password): User
    {
        $key = $this->throttleKey($identifier);

        $this->guardNotLockedOut($key);

        $user = $this->findByIdentifier($identifier);

        // پیام خطا برای «کاربر نیست» و «رمز غلط» یکی است، تا نتوان با
        // آزمون‌وخطا فهمید کدام شماره در سیستم حساب دارد.
        $genericFailure = new ApiException(
            ErrorCode::INVALID_CREDENTIALS,
            'شماره موبایل، نام کاربری یا رمز درست نیست.',
            422,
        );

        if ($user === null || ! $user->canLoginWithPassword()) {
            // زمان پاسخ را با یک هش الکی نزدیک حالت موفق نگه می‌داریم.
            Hash::check($password, '$2y$10$'.str_repeat('0', 53));

            $this->recordFailure($key);

            throw $genericFailure;
        }

        if (! Hash::check($password, (string) $user->password)) {
            $this->recordFailure($key);

            throw $genericFailure;
        }

        $this->guardActive($user);

        RateLimiter::clear($key.':fails');
        RateLimiter::clear($key.':lock');

        $this->completeLogin($user);

        return $user;
    }

    /**
     * کلید محدودیت: شناسه ورود + IP. شناسه کوچک‌حرف و یکسان می‌شود تا
     * «Admin» و «admin » دو سطل جدا نشوند.
     */
    private function throttleKey(string $identifier): string
    {
        $mobile = Mobile::normalize($identifier);
        $normalized = $mobile ?? mb_strtolower(trim($identifier));

        return 'login:'.sha1($normalized.'|'.request()->ip());
    }

    /**
     * @throws ApiException
     */
    private function guardNotLockedOut(string $key): void
    {
        if (RateLimiter::tooManyAttempts($key.':lock', 1)) {
            $wait = RateLimiter::availableIn($key.':lock');

            throw new ApiException(
                ErrorCode::TOO_MANY_REQUESTS,
                sprintf('تلاش‌های ناموفق زیاد بود. %d ثانیه دیگر دوباره تلاش کنید.', $wait),
                429,
                meta: ['retry_after_seconds' => $wait],
            );
        }
    }

    /**
     * قفل پلکانی: از پنجمین شکست، ۳۰ ثانیه؛ هر شکست بعدی دو برابر (تا ۱ ساعت).
     * شمارنده شکست یک ساعت می‌ماند و با ورود موفق پاک می‌شود.
     */
    private function recordFailure(string $key): void
    {
        $fails = RateLimiter::hit($key.':fails', 3600);

        if ($fails >= 5) {
            $seconds = (int) min(3600, 30 * (2 ** ($fails - 5)));

            RateLimiter::clear($key.':lock');
            RateLimiter::hit($key.':lock', $seconds);
        }
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();

        // نشست باید باطل و توکن تازه شود، وگرنه کوکی قدیمی دوباره
        // قابل استفاده می‌ماند.
        if (request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        /*
         | نگهبان sanctum کاربر را در حافظه خودش کش می‌کند و با خروج از
         | نگهبان web پاک نمی‌شود. در حالت معمولی هر درخواست پروسه تازه
         | دارد و اهمیتی ندارد، ولی FrankenPHP می‌تواند در حالت worker
         | برنامه را بین درخواست‌ها در حافظه نگه دارد — و آن وقت کاربر
         | خارج‌شده در درخواست بعدی هنوز وارد به نظر می‌رسید.
         */
        Auth::forgetGuards();
    }

    /**
     * مشتری تازه در گروه عمومی. رمز ندارد: فقط با کد پیامکی وارد می‌شود.
     */
    public function registerCustomer(string $mobile, ?string $name = null): User
    {
        $user = User::query()->create([
            'name' => $name,
            'mobile' => $mobile,
            'password' => null,
            'type' => UserType::Customer,
            'is_active' => true,
        ]);

        Customer::query()->create([
            'user_id' => $user->id,
            'group_id' => CustomerGroup::default()->id,
            'credit_rate_bp' => 0,
            'level_id' => LoyaltyLevel::base()->id,
        ]);

        $user->assignRole(Roles::CUSTOMER);

        return $user;
    }

    private function findByIdentifier(string $identifier): ?User
    {
        $mobile = Mobile::normalize($identifier);

        if ($mobile !== null) {
            return User::query()->where('mobile', $mobile)->first();
        }

        return User::query()->where('username', trim($identifier))->first();
    }

    /**
     * @throws ApiException
     */
    private function guardActive(User $user): void
    {
        if (! $user->is_active) {
            throw new ApiException(
                ErrorCode::ACCOUNT_INACTIVE,
                'این حساب غیرفعال است. با پشتیبانی تماس بگیرید.',
                403,
            );
        }
    }

    /**
     * درخواست، نشست دارد.
     *
     * Sanctum فقط درخواستی را stateful می‌کند که هدر Origin یا Referer
     * آن با `SANCTUM_STATEFUL_DOMAINS` بخواند — و **پورت هم بخشی از
     * مقدار است**. اگر تنظیم غلط باشد، `request()->session()` خطای
     * RuntimeException می‌داد و کاربر پاسخ ۵۰۰ می‌دید؛ پیام روشن بهتر
     * از آن است.
     *
     * @throws ApiException
     */
    private function guardStatefulRequest(): void
    {
        if (request()->hasSession()) {
            return;
        }

        throw new ApiException(
            ErrorCode::SERVICE_UNAVAILABLE,
            'ورود از این آدرس ممکن نیست. تنظیم SANCTUM_STATEFUL_DOMAINS باید شامل دامنه و پورت سایت باشد.',
            503,
        );
    }

    private function completeLogin(User $user): void
    {
        $this->guardStatefulRequest();

        /*
         | بدون «مرا به خاطر بسپار».
         |
         | آن گزینه یک کوکی بلندمدت می‌سازد که مستقل از نشست، کاربر را
         | وارد نگه می‌دارد. برای حسابی که می‌تواند سفارش اعتباری و چکی
         | ثبت کند، نشست ۱۲۰ دقیقه‌ای (config/session.php) امن‌تر است و
         | SPEC هم چنین چیزی نخواسته. نتیجه این انتخاب: خروج کاربر فقط
         | نشست را باطل می‌کند و چیزی برای جا ماندن نمی‌گذارد.
         */
        Auth::guard('web')->login($user);

        // نشست تازه پس از ورود، جلوی session fixation را می‌گیرد.
        request()->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
