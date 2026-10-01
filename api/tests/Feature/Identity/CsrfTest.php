<?php

declare(strict_types=1);

use App\Support\ErrorCode;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * خطای CSRF باید قالب استاندارد پاسخ خطا را داشته باشد.
 *
 * لاراول `TokenMismatchException` را پیش از رسیدن به رندرکننده‌های ما
 * به `HttpException` با کد ۴۱۹ تبدیل می‌کند. رندرکننده‌ای که فقط روی
 * خود استثنا تطبیق می‌کرد آن را از دست می‌داد: پاسخ، `code` نداشت و
 * فرانت نمی‌فهمید باید کوکی تازه بگیرد و درخواست را یک بار دوباره
 * بفرستد. این را روی استک واقعی دیدیم.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */
function renderException(Throwable $exception): array
{
    $response = app(ExceptionHandler::class)->render(request(), $exception);

    return [
        'status' => $response->getStatusCode(),
        'body' => json_decode((string) $response->getContent(), true),
    ];
}

it('renders the token mismatch exception with a stable code', function (): void {
    $rendered = renderException(new TokenMismatchException('CSRF token mismatch.'));

    expect($rendered['status'])->toBe(419);
    expect($rendered['body']['code'])->toBe(ErrorCode::CSRF_TOKEN_MISMATCH);
});

it('renders the 419 http exception laravel converts it to, the same way', function (): void {
    $rendered = renderException(new HttpException(419, 'CSRF token mismatch.'));

    expect($rendered['status'])->toBe(419);
    expect($rendered['body']['code'])->toBe(ErrorCode::CSRF_TOKEN_MISMATCH);
    // نه stack trace و نه نام کلاس استثنا به بیرون نمی‌رود.
    expect($rendered['body'])->not->toHaveKey('trace');
    expect($rendered['body'])->not->toHaveKey('exception');
});
