<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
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
        // احراز هویت با کوکی Sanctum. فرانت و API روی یک دامنه‌اند، پس
        // نه CORS لازم است و نه توکن در localStorage.
        $middleware->statefulApi();

        // سشن برای جریان ورود و OTP لازم است.
        $middleware->api(append: [
            StartSession::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);

        // پشت Caddy اجرا می‌شود، پس هدرهای forwarded باید معتبر شمرده شوند.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // این API هیچ‌وقت HTML یا ریدایرکت برنمی‌گرداند.
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);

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

        $exceptions->render(function (ModelNotFoundException $e) {
            return ApiResponse::error(ErrorCode::NOT_FOUND, 'موردی که خواستید پیدا نشد.', 404);
        });

        $exceptions->render(function (NotFoundHttpException $e) {
            return ApiResponse::error(ErrorCode::NOT_FOUND, 'این آدرس وجود ندارد.', 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e) {
            return ApiResponse::error(ErrorCode::METHOD_NOT_ALLOWED, 'این روش برای این آدرس مجاز نیست.', 405);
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
