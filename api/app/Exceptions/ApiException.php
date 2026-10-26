<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\ErrorCode;
use RuntimeException;
use Throwable;

/**
 * خطای تجاری با کد ثابت. هر جای منطق که قاعده‌ای نقض شود این را پرت می‌کند
 * و exception handler آن را به قالب استاندارد پاسخ خطا تبدیل می‌کند.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */
class ApiException extends RuntimeException
{
    /**
     * @param  string  $errorCode  یکی از ثابت‌های ErrorCode
     * @param  string  $message  پیام فارسی برای نمایش، در صورت نبود نگاشت در فرانت
     * @param  int  $status  کد وضعیت HTTP
     * @param  array<string, array<int, string>>  $errors  خطای فیلد‌به‌فیلد
     * @param  array<string, mixed>  $meta  داده کمکی (مثلاً سقف مجاز و مقدار فعلی)
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $errors = [],
        public readonly array $meta = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function conflict(string $message, string $code = ErrorCode::CONFLICT, array $meta = []): self
    {
        return new self($code, $message, 409, meta: $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function forbidden(string $message, string $code = ErrorCode::FORBIDDEN, array $meta = []): self
    {
        return new self($code, $message, 403, meta: $meta);
    }

    /**
     * ۴۰۴ — نبودن، و همین‌طور «مال کس دیگری بودن»: پاسخ جدا برای دومی تأیید
     * می‌کرد که آن شناسه وجود دارد.
     */
    public static function notFound(string $message): self
    {
        return new self(ErrorCode::NOT_FOUND, $message, 404);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $meta
     */
    public static function unprocessable(string $code, string $message, array $errors = [], array $meta = []): self
    {
        return new self($code, $message, 422, $errors, $meta);
    }
}
