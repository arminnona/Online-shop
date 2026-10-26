<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\CacheShopResponse;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\LimitSearchTerm;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         | احراز هویت با کوکی Sanctum. فرانت و API روی یک دامنه‌اند، پس
         | نه CORS لازم است و نه توکن در localStorage.
         |
         | statefulApi خودش پشته کوکی، نشست و CSRF را اجرا می‌کند — ولی
         | فقط برای درخواستی که هدر Origin یا Referer آن با
         | SANCTUM_STATEFUL_DOMAINS بخواند. پس StartSession را دستی اضافه
         | نمی‌کنیم: این کار نشست را بی CSRF و بی کوکی‌های صف‌شده روشن
         | می‌کرد و خروج کاربر درست عمل نمی‌کرد.
         */
        $middleware->statefulApi();

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'search.limit' => LimitSearchTerm::class,
            'shop.cache' => CacheShopResponse::class,
        ]);

        /*
         | مهمان هیچ‌وقت ریدایرکت نمی‌شود.
         |
         | لاراول برای درخواستی که JSON نمی‌خواهد، آدرس `route('login')`
         | را **پیش از** ساختن استثنا حساب می‌کند. این برنامه مسیری به
         | نام `login` ندارد (ورود یک صفحه نکست است و یک مسیر API)، پس
         | آن فراخوانی خودش `RouteNotFoundException` می‌انداخت و پاسخ
         | ۵۰۰ می‌شد — جای ۴۰۱.
         |
         | این حالت تئوری نیست: لینک فاکتور PDF در تب تازه باز می‌شود و
         | ناوبری مرورگر هدر `Accept: application/json` ندارد. مشتری که
         | نشستش تمام شده و آن لینک را باز می‌کند، «خطای سرور» می‌دید.
         */
        $middleware->redirectGuestsTo(fn (): ?string => null);

        /*
         | پشت Caddy اجرا می‌شود، پس هدرهای forwarded باید معتبر شمرده شوند —
         | ولی فقط از پراکسی‌های شناخته‌شده، نه هر کسی (با '*' مهاجم می‌توانست
         | X-Forwarded-For جعل کند و محدودیت نرخ و لاگ IP را دور بزند).
         |
         | TRUSTED_PROXIES: فهرست جداشده با ویرگول از IP یا CIDR. پیش‌فرض
         | بازه‌های خصوصی است که شبکه داخلی docker را می‌پوشاند.
         */
        $middleware->trustProxies(at: array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'TRUSTED_PROXIES',
                '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,127.0.0.1',
            )),
        ))));

        // کاربر غیرفعال‌شده با نشست باز، در هر درخواست بیرون انداخته می‌شود.
        $middleware->api(append: [EnsureUserIsActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // این API هیچ‌وقت HTML یا ریدایرکت برنمی‌گرداند.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);

        // خطای قاعده‌ی کسب‌وکار (۴xx) پاسخ عادی به کاربر است، نه خرابی؛
        // ثبتش در لاگ با سطح ERROR فقط لاگ را پر می‌کرد. ۵xx همچنان ثبت می‌شود.
        $exceptions->report(function (ApiException $e) {
            if ($e->status < 500) {
                return false;
            }
        });

        $exceptions->render(function (ApiException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->errors, $e->meta);
        });

        $exceptions->render(function (ValidationException $e) {
            return ApiResponse::error(
                ErrorCode::VALIDATION_FAILED,
                $e->getMessage(),
                422,
                $e->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $e) {
            return ApiResponse::error(ErrorCode::UNAUTHENTICATED, 'برای این کار باید وارد شوید.', 401);
        });

        $exceptions->render(function (AuthorizationException $e) {
            return ApiResponse::error(ErrorCode::FORBIDDEN, 'به این بخش دسترسی ندارید.', 403);
        });

        // دسترسی‌ندارد، چه از abort(403) و چه از میان‌افزار spatie.
        $exceptions->render(function (AccessDeniedHttpException|UnauthorizedException $e) {
            return ApiResponse::error(ErrorCode::FORBIDDEN, 'به این بخش دسترسی ندارید.', 403);
        });

        $exceptions->render(function (ModelNotFoundException $e) {
            return ApiResponse::error(ErrorCode::NOT_FOUND, 'موردی که خواستید پیدا نشد.', 404);
        });

        $exceptions->render(function (NotFoundHttpException $e) {
            return ApiResponse::error(ErrorCode::NOT_FOUND, 'این آدرس وجود ندارد.', 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e) {
            return ApiResponse::error(ErrorCode::METHOD_NOT_ALLOWED, 'این روش برای این آدرس مجاز نیست.', 405);
        });

        /*
         | خطای CSRF.
         |
         | لاراول `TokenMismatchException` را قبل از رسیدن به این
         | رندرکننده‌ها به `HttpException` با کد ۴۱۹ تبدیل می‌کند، پس
         | تطبیق روی خود استثنا کافی نیست و وضعیت ۴۱۹ هم بررسی می‌شود.
         | بدون این، پاسخ قالب استاندارد و `code` را نداشت و فرانت
         | نمی‌فهمید که باید کوکی تازه بگیرد و یک بار دوباره بفرستد.
         */
        $exceptions->render(function (Throwable $e): ?JsonResponse {
            $isCsrf = $e instanceof TokenMismatchException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419);

            if (! $isCsrf) {
                return null;
            }

            return ApiResponse::error(
                ErrorCode::CSRF_TOKEN_MISMATCH,
                'نشست شما تازه‌سازی لازم دارد. صفحه را دوباره باز کنید.',
                419,
            );
        });

        $exceptions->render(function (TooManyRequestsHttpException $e) {
            return ApiResponse::error(
                ErrorCode::TOO_MANY_REQUESTS,
                'تعداد درخواست‌ها زیاد بود. کمی بعد دوباره تلاش کنید.',
                429,
            );
        });

        // هر خطای دیگر: در production جزئیات فاش نمی‌شود.
        $exceptions->render(function (Throwable $e, Request $request) {
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            if ($status < 500) {
                return null;
            }

            if (config('app.debug')) {
                return null;
            }

            return ApiResponse::error(
                ErrorCode::SERVER_ERROR,
                'خطای غیرمنتظره در سرور. اگر تکرار شد به پشتیبانی خبر دهید.',
                500,
            );
        });
    })->create();
