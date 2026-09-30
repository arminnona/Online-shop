<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Identity\AuthService;
use App\Domain\Identity\Mobile;
use App\Domain\Identity\OtpService;
use App\Domain\Identity\Sms\SmsDeliveryException;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RequestOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\AuthenticatedUserResource;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ورود و خروج.
 *
 * دو راه ورود: کد پیامکی، یا نام کاربری و رمز. احراز هویت با کوکی
 * Sanctum است، پس فرانت توکنی ذخیره نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۱ — docs/ARCHITECTURE.md بخش ۱
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly OtpService $otp,
    ) {}

    /**
     * ارسال کد یک‌بارمصرف.
     *
     * پاسخ نمی‌گوید این شماره حساب دارد یا نه: با این جواب می‌شد فهمید
     * چه کسی مشتری این فروشگاه است.
     */
    public function requestOtp(RequestOtpRequest $request): JsonResponse
    {
        /** @var string $mobile */
        $mobile = $request->normalizedMobile();

        try {
            $ttl = $this->otp->request($mobile, $request->ip());
        } catch (SmsDeliveryException $e) {
            report($e);

            throw new ApiException(
                ErrorCode::SERVICE_UNAVAILABLE,
                'ارسال پیامک ممکن نشد. کمی بعد دوباره تلاش کنید.',
                503,
                previous: $e,
            );
        }

        return ApiResponse::ok([
            'mobile' => Mobile::mask($mobile),
            'expires_in_seconds' => $ttl,
            'resend_after_seconds' => (int) config('shop.otp.resend_after_seconds'),
            'code_length' => (int) config('shop.otp.length'),
        ]);
    }

    /**
     * بررسی کد و ورود.
     *
     * اگر شماره حساب نداشته باشد، حساب خودکار در گروه «عمومی» ساخته
     * می‌شود تا خرید مهمان نیمه‌کاره نماند.
     */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        /** @var string $mobile */
        $mobile = $request->normalizedMobile();

        $user = $this->auth->loginWithOtp($mobile, $request->normalizedCode());

        $user->load('customer.group');

        return ApiResponse::ok([
            'user' => new AuthenticatedUserResource($user),
        ]);
    }

    /** ورود با نام کاربری (یا موبایل) و رمز. */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->loginWithPassword(
            $request->string('identifier')->toString(),
            $request->string('password')->toString(),
        );

        $user->load('customer.group');

        return ApiResponse::ok([
            'user' => new AuthenticatedUserResource($user),
        ]);
    }

    public function logout(): JsonResponse
    {
        $this->auth->logout();

        return ApiResponse::noContent();
    }

    /**
     * کاربر وارد‌شده فعلی. فرانت با این، وضعیت ورود را پس از بازخوانی
     * صفحه تشخیص می‌دهد.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->load('customer.group');

        return ApiResponse::ok([
            'user' => new AuthenticatedUserResource($user),
        ]);
    }
}
