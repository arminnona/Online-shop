/**
 * نگاشت کدهای خطای API به پیام فارسی.
 *
 * بک‌اند `code` انگلیسی و ثابت می‌فرستد و فرانت پیام مناسب نشان می‌دهد.
 * پس تغییر متن پیام‌ها هیچ‌وقت قرارداد API را نمی‌شکند.
 *
 * فهرست کدها با `api/app/Support/ErrorCode.php` یکی است.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */

export type FieldErrors = Record<string, string[]>;

/** بدنه پاسخ خطا، همان‌طور که بک‌اند می‌فرستد. */
export interface ApiErrorBody {
  message: string;
  code?: string;
  errors?: FieldErrors;
  meta?: Record<string, unknown>;
}

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    message: string,
    readonly fieldErrors: FieldErrors = {},
    readonly meta: Record<string, unknown> = {},
  ) {
    super(message);
    this.name = "ApiError";
  }

  /** خطای اعتبارسنجی فیلد است، پس باید کنار همان فیلد نشان داده شود. */
  get isValidation(): boolean {
    return this.code === "VALIDATION_FAILED" || Object.keys(this.fieldErrors).length > 0;
  }

  /** کاربر وارد نشده یا نشستش تمام شده است. */
  get isUnauthenticated(): boolean {
    return this.status === 401;
  }

  /** توکن CSRF کهنه بود؛ با گرفتن کوکی تازه یک بار قابل تکرار است. */
  get isCsrfMismatch(): boolean {
    return this.status === 419 || this.code === "CSRF_TOKEN_MISMATCH";
  }

  /** پیام آماده نمایش: ترجیح فارسیِ نگاشت‌شده بر متن سرور. */
  get displayMessage(): string {
    const mapped = ERROR_MESSAGES[this.code];

    // سقف‌های خرید و خطای اعتبارسنجی جزئیات دقیق (عدد سقف، فیلد) را در پیام
    // یا `meta` سرور می‌آورند؛ متن فارسی نگاشت‌شده آن جزئیات را ندارد.
    if (
      mapped !== undefined &&
      (this.code.startsWith("LIMIT_") || this.code === "VALIDATION_FAILED")
    ) {
      if (this.message !== "" && this.message !== mapped) return this.message;

      const detail = this.meta?.message;
      if (typeof detail === "string" && detail !== "") return `${mapped} ${detail}`;
    }

    return mapped ?? this.message ?? FALLBACK_MESSAGE;
  }
}

export const FALLBACK_MESSAGE = "مشکلی پیش آمد. کمی بعد دوباره تلاش کنید.";

const ERROR_MESSAGES: Record<string, string> = {
  // ─── عمومی ────────────────────────────────────────────────────────
  VALIDATION_FAILED: "اطلاعات فرستاده‌شده کامل یا درست نیست.",
  UNAUTHENTICATED: "برای این کار باید وارد شوید.",
  FORBIDDEN: "به این بخش دسترسی ندارید.",
  NOT_FOUND: "موردی که خواستید پیدا نشد.",
  METHOD_NOT_ALLOWED: "این درخواست مجاز نیست.",
  TOO_MANY_REQUESTS: "تعداد درخواست‌ها زیاد بود. کمی بعد دوباره تلاش کنید.",
  CSRF_TOKEN_MISMATCH: "نشست شما تازه‌سازی لازم داشت. دوباره تلاش کنید.",
  CONFLICT: "این کار با وضعیت فعلی سازگار نیست.",
  SERVER_ERROR: "خطای غیرمنتظره در سرور. اگر تکرار شد به پشتیبانی خبر دهید.",
  SERVICE_UNAVAILABLE: "سرویس موقتاً در دسترس نیست.",

  // ─── هویت و ورود ──────────────────────────────────────────────────
  INVALID_CREDENTIALS: "نام کاربری یا رمز درست نیست.",
  OTP_INVALID: "کد وارد‌شده درست نیست.",
  OTP_EXPIRED: "کد منقضی شده است. کد تازه بگیرید.",
  OTP_LOCKED: "تلاش‌های ناموفق زیاد بود. چند دقیقه بعد دوباره تلاش کنید.",
  ACCOUNT_INACTIVE: "این حساب غیرفعال است. با پشتیبانی تماس بگیرید.",

  // ─── سقف خرید ─────────────────────────────────────────────────────
  LIMIT_MIN_QTY: "تعداد کمتر از حداقل خرید این کالا است.",
  LIMIT_PER_ORDER_EXCEEDED: "از سقف مجاز این کالا در یک سفارش بیشتر است.",
  LIMIT_MONTHLY_EXCEEDED: "از سقف خرید ماهانه این کالا بیشتر است.",
  LIMIT_STEP_MISMATCH: "تعداد باید مضربی از بسته‌بندی این کالا باشد.",

  // ─── کاتالوگ و موجودی ─────────────────────────────────────────────
  ITEM_NOT_PURCHASABLE: "این کالا در حال حاضر قابل خرید نیست.",
  OUT_OF_STOCK: "این کالا موجود نیست.",
  INSUFFICIENT_STOCK: "موجودی به اندازه درخواست شما نیست.",
  PACKAGE_CAPACITY_EXCEEDED: "ظرفیت این پکیج از تعداد درخواستی کمتر است.",

  // ─── سفارش و پرداخت ───────────────────────────────────────────────
  CART_EMPTY: "سبد خرید خالی است.",
  PRICE_CHANGED: "قیمت یکی از کالاها عوض شده است. سبد را بازبینی کنید.",
  ORDER_NOT_CANCELLABLE: "این سفارش در وضعیتی نیست که لغو شود.",
  PAYMENT_METHOD_NOT_ALLOWED: "این روش پرداخت برای شما مجاز نیست.",
  CHEQUE_NOT_ALLOWED: "پرداخت با چک برای گروه شما فعال نیست.",
  PAYMENT_AMOUNT_MISMATCH: "مبلغ پرداخت با مبلغ سفارش نمی‌خواند.",

  // ─── اعتبار ───────────────────────────────────────────────────────
  CREDIT_INSUFFICIENT: "اعتبار هدیهٔ شما برای این مبلغ کافی نیست.",
  CREDIT_NOT_SPENDABLE: "این اعتبار هنوز قابل استفاده نیست.",

  // ─── دفتر مالی ────────────────────────────────────────────────────
  LEDGER_IMMUTABLE: "ردیف‌های دفتر مالی تغییرپذیر نیستند.",
  IDEMPOTENCY_KEY_REUSED: "این درخواست قبلاً ثبت شده است.",
};

/** پیام خطای یک فیلد، برای نشان دادن زیر همان ورودی. */
export function fieldError(error: unknown, field: string): string | undefined {
  if (error instanceof ApiError) {
    return error.fieldErrors[field]?.[0];
  }
  return undefined;
}

/** پیام قابل نمایش از هر خطایی، حتی خطای شبکه. */
export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    return error.displayMessage;
  }
  if (error instanceof Error && error.name === "AbortError") {
    return "درخواست لغو شد.";
  }
  return FALLBACK_MESSAGE;
}
