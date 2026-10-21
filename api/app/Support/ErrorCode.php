<?php

declare(strict_types=1);

namespace App\Support;

/**
 * کدهای خطای ثابت و انگلیسی که فرانت با آن‌ها پیام فارسی مناسب نشان می‌دهد.
 *
 * قرارداد: هر پاسخ خطا یک `code` دارد. متن `message` ممکن است عوض شود،
 * ولی `code` قرارداد API است و بدون نسخه جدید تغییر نمی‌کند.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */
final class ErrorCode
{
    // ─── عمومی ──────────────────────────────────────────────────────
    public const VALIDATION_FAILED = 'VALIDATION_FAILED';

    public const UNAUTHENTICATED = 'UNAUTHENTICATED';

    public const FORBIDDEN = 'FORBIDDEN';

    public const NOT_FOUND = 'NOT_FOUND';

    public const METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';

    public const TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';

    /**
     * توکن CSRF نداشت یا منقضی شده بود. فرانت باید
     * GET /sanctum/csrf-cookie را بزند و درخواست را دوباره بفرستد.
     */
    public const CSRF_TOKEN_MISMATCH = 'CSRF_TOKEN_MISMATCH';

    public const CONFLICT = 'CONFLICT';

    public const SERVER_ERROR = 'SERVER_ERROR';

    public const SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    // ─── هویت و ورود ────────────────────────────────────────────────
    public const INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';

    public const OTP_INVALID = 'OTP_INVALID';

    public const OTP_EXPIRED = 'OTP_EXPIRED';

    public const OTP_LOCKED = 'OTP_LOCKED';

    public const ACCOUNT_INACTIVE = 'ACCOUNT_INACTIVE';

    // ─── سقف خرید ───────────────────────────────────────────────────
    public const LIMIT_MIN_QTY = 'LIMIT_MIN_QTY';

    public const LIMIT_PER_ORDER_EXCEEDED = 'LIMIT_PER_ORDER_EXCEEDED';

    public const LIMIT_MONTHLY_EXCEEDED = 'LIMIT_MONTHLY_EXCEEDED';

    public const LIMIT_STEP_MISMATCH = 'LIMIT_STEP_MISMATCH';

    // ─── کاتالوگ و موجودی ───────────────────────────────────────────
    public const ITEM_NOT_PURCHASABLE = 'ITEM_NOT_PURCHASABLE';

    public const OUT_OF_STOCK = 'OUT_OF_STOCK';

    public const INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';

    public const PACKAGE_CAPACITY_EXCEEDED = 'PACKAGE_CAPACITY_EXCEEDED';

    // ─── سفارش و پرداخت ─────────────────────────────────────────────
    public const CART_EMPTY = 'CART_EMPTY';

    public const PRICE_CHANGED = 'PRICE_CHANGED';

    public const ORDER_NOT_CANCELLABLE = 'ORDER_NOT_CANCELLABLE';

    public const PAYMENT_METHOD_NOT_ALLOWED = 'PAYMENT_METHOD_NOT_ALLOWED';

    public const CHEQUE_NOT_ALLOWED = 'CHEQUE_NOT_ALLOWED';

    /** سفارش چکی خواسته شد ولی بعضی ردیف‌ها قیمت چکی ندارند. */
    public const CHEQUE_PRICE_MISSING = 'CHEQUE_PRICE_MISSING';

    /** سهم چکی از سقف باقی‌مانده یا مبلغ سفارش بیشتر است. */
    public const CHEQUE_LIMIT_EXCEEDED = 'CHEQUE_LIMIT_EXCEEDED';

    /** ثبت برای مشتری از حد استاندارد چک گذشته و کارمند هنوز تأیید نکرده است. */
    public const BEYOND_STANDARD_UNCONFIRMED = 'BEYOND_STANDARD_UNCONFIRMED';

    public const PAYMENT_AMOUNT_MISMATCH = 'PAYMENT_AMOUNT_MISMATCH';

    // ─── اعتبار ─────────────────────────────────────────────────────
    public const CREDIT_INSUFFICIENT = 'CREDIT_INSUFFICIENT';

    public const CREDIT_NOT_SPENDABLE = 'CREDIT_NOT_SPENDABLE';

    // ─── فایل و تصویر ───────────────────────────────────────────────
    /** فایل تصویر نبود، خراب بود، یا قالبش پشتیبانی نمی‌شود. */
    public const UPLOAD_INVALID = 'UPLOAD_INVALID';

    // ─── دفتر مالی ──────────────────────────────────────────────────
    /** تلاش برای UPDATE یا DELETE روی دفتری که فقط درج می‌پذیرد. */
    public const LEDGER_IMMUTABLE = 'LEDGER_IMMUTABLE';

    public const IDEMPOTENCY_KEY_REUSED = 'IDEMPOTENCY_KEY_REUSED';
}
