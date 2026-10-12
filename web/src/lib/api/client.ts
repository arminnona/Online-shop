import { ApiError, type ApiErrorBody } from "./errors";

/**
 * هنگام ۴۰۱ روی درخواستی غیر از /me، نشست تمام شده است؛ برنامه (QueryProvider)
 * یک شنونده می‌گذارد تا کش کاربر خالی شود و رابط به حالت «وارد نشده» برگردد.
 */
let onUnauthenticated: (() => void) | null = null;

export function setUnauthenticatedHandler(handler: (() => void) | null): void {
  onUnauthenticated = handler;
}

/**
 * تنها راه حرف زدن با بک‌اند.
 *
 * - فرانت و API روی یک دامنه‌اند، پس کوکی Sanctum کافی است و توکنی در
 *   مرورگر ذخیره نمی‌شود.
 * - در رندر سمت سرور، درخواست از داخل شبکه داکر به سرویس `api` می‌رود.
 * - هیچ محاسبه قیمت یا موجودی اینجا انجام نمی‌شود؛ همه منطق در Laravel است.
 *
 * @see docs/ARCHITECTURE.md بخش ۱ و ۵
 */

/** قالب پاسخ موفق بک‌اند. */
export interface ApiResult<T> {
  data: T;
  meta?: ApiMeta;
}

export interface ApiMeta {
  page?: number;
  per_page?: number;
  total?: number;
  last_page?: number;
  [key: string]: unknown;
}

export interface RequestOptions extends Omit<RequestInit, "body" | "method"> {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  /** بدنه به JSON تبدیل می‌شود. برای آپلود فایل FormData بدهید. */
  body?: unknown;
  /** پارامترهای query؛ مقدار undefined حذف می‌شود. */
  query?: Record<string, string | number | boolean | undefined | null>;
  /**
   * کلید یکتای درخواست‌های حساس (ثبت سفارش، تأیید پرداخت) تا ارسال دوباره
   * باعث ثبت تکراری نشود.
   */
  idempotencyKey?: string;
}

const isServer = typeof window === "undefined";

/**
 * در مرورگر آدرس نسبی است (همان دامنه). در سرور باید آدرس کامل داخل شبکه
 * داکر باشد، چون fetch سمت سرور آدرس نسبی را نمی‌فهمد.
 */
function baseUrl(): string {
  if (isServer) {
    return process.env.INTERNAL_API_URL ?? "http://api:8080/api/v1";
  }
  return process.env.NEXT_PUBLIC_API_URL ?? "/api/v1";
}

function buildUrl(path: string, query?: RequestOptions["query"]): string {
  const base = baseUrl().replace(/\/+$/, "");
  const suffix = path.startsWith("/") ? path : `/${path}`;
  let url = `${base}${suffix}`;

  if (query) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined && value !== null && value !== "") {
        params.append(key, String(value));
      }
    }
    const qs = params.toString();
    if (qs) {
      url += `?${qs}`;
    }
  }

  return url;
}

/**
 * آدرس یک مسیر API برای لینک‌ها و دانلودهای مرورگر. همیشه پایه عمومی است
 * (`NEXT_PUBLIC_API_URL`)، حتی هنگام رندر سمت سرور، تا HTML سرور و کلاینت
 * یکی باشند و آدرس داخلی داکر به مرورگر نرسد.
 */
export function apiUrl(path: string, query?: RequestOptions["query"]): string {
  const base = (process.env.NEXT_PUBLIC_API_URL ?? "/api/v1").replace(/\/+$/, "");
  const suffix = path.startsWith("/") ? path : `/${path}`;
  const qs = new URLSearchParams();

  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== undefined && value !== null && value !== "") {
      qs.append(key, String(value));
    }
  }

  return `${base}${suffix}${qs.size > 0 ? `?${qs.toString()}` : ""}`;
}

/** مسیر گرفتن کوکی CSRF. زیر /api نیست، پس آدرسش را جدا می‌سازیم. */
const CSRF_COOKIE_PATH = "/sanctum/csrf-cookie";

function readCookie(name: string): string | undefined {
  if (isServer) return undefined;

  const match = document.cookie.match(new RegExp(`(^|;\\s*)${name}=([^;]*)`));
  return match ? decodeURIComponent(match[2]) : undefined;
}

/**
 * کوکی CSRF را از سرور می‌گیرد.
 *
 * جریان استاندارد Sanctum برای SPA: قبل از اولین درخواست تغییردهنده،
 * مرورگر این را می‌زند و بعد مقدار کوکی XSRF-TOKEN را در هدر می‌فرستد.
 */
async function fetchCsrfCookie(): Promise<void> {
  if (isServer) return;

  await fetch(CSRF_COOKIE_PATH, {
    credentials: "include",
    headers: { Accept: "application/json" },
  });
}

export async function apiFetch<T>(
  path: string,
  options: RequestOptions = {},
): Promise<ApiResult<T>> {
  try {
    return await sendRequest<T>(path, options);
  } catch (error) {
    // توکن CSRF کهنه شده بود (مثلاً تب مدت‌ها باز مانده). یک بار کوکی
    // تازه می‌گیریم و دوباره می‌فرستیم؛ اگر باز هم نشد، خطا را می‌دهیم.
    if (error instanceof ApiError && error.isCsrfMismatch && !isServer) {
      await fetchCsrfCookie();

      return sendRequest<T>(path, options);
    }

    throw error;
  }
}

async function sendRequest<T>(
  path: string,
  options: RequestOptions = {},
): Promise<ApiResult<T>> {
  const { method = "GET", body, query, idempotencyKey, headers, ...rest } = options;

  const isFormData = typeof FormData !== "undefined" && body instanceof FormData;

  const requestHeaders = new Headers(headers);
  requestHeaders.set("Accept", "application/json");
  // لاراول با این هدر تشخیص می‌دهد درخواست AJAX است و JSON برمی‌گرداند.
  requestHeaders.set("X-Requested-With", "XMLHttpRequest");

  if (body !== undefined && !isFormData) {
    requestHeaders.set("Content-Type", "application/json");
  }

  if (idempotencyKey) {
    requestHeaders.set("Idempotency-Key", idempotencyKey);
  }

  // لاراول توکن CSRF را از این هدر می‌خواند و با کوکی مقایسه می‌کند.
  const xsrfToken = readCookie("XSRF-TOKEN");
  if (xsrfToken !== undefined) {
    requestHeaders.set("X-XSRF-TOKEN", xsrfToken);
  }

  const response = await fetch(buildUrl(path, query), {
    ...rest,
    method,
    headers: requestHeaders,
    // کوکی نشست باید همراه هر درخواست برود
    credentials: "include",
    body:
      body === undefined
        ? undefined
        : isFormData
          ? (body as FormData)
          : JSON.stringify(body),
  });

  if (response.status === 204) {
    return { data: undefined as T };
  }

  const text = await response.text();
  let payload: unknown = undefined;

  if (text) {
    try {
      payload = JSON.parse(text);
    } catch {
      // پاسخی که JSON نیست یعنی چیزی جلوتر از API خراب شده (مثلاً پروکسی)
      throw new ApiError(response.status, "SERVER_ERROR", "پاسخ سرور قابل خواندن نبود.");
    }
  }

  if (!response.ok) {
    const error = (payload ?? {}) as ApiErrorBody;

    // خود /me و درخواست‌های ورود ۴۰۱ می‌دهند و این حالت عادی است؛ بقیه یعنی
    // نشست وسط کار تمام شده. بدون این استثنا، پاسخ /me دوباره خودش را صدا می‌زد.
    if (
      response.status === 401 &&
      !isServer &&
      !path.startsWith("/shop/auth/")
    ) {
      onUnauthenticated?.();
    }

    throw new ApiError(
      response.status,
      error.code ?? "SERVER_ERROR",
      error.message ?? "خطای نامشخص",
      error.errors ?? {},
      error.meta ?? {},
    );
  }

  return (payload ?? { data: undefined }) as ApiResult<T>;
}

/**
 * درخواست POST که پاسخش فایل (مثلاً PDF) است.
 *
 * بدنه JSON است و پاسخ Blob؛ خطاها همان `ApiError` معمولی‌اند. برای
 * خروجی‌هایی که انتخاب سفارش‌ها در بدنه می‌آید و در آدرس جا نمی‌شود.
 */
export async function apiBlob(path: string, body: unknown): Promise<Blob> {
  const send = async (): Promise<Response> => {
    const headers = new Headers({
      Accept: "application/pdf, application/json",
      "Content-Type": "application/json",
      "X-Requested-With": "XMLHttpRequest",
    });
    const xsrfToken = readCookie("XSRF-TOKEN");
    if (xsrfToken !== undefined) headers.set("X-XSRF-TOKEN", xsrfToken);

    return fetch(buildUrl(path), {
      method: "POST",
      headers,
      credentials: "include",
      body: JSON.stringify(body),
    });
  };

  let response = await send();

  if (response.status === 419 && !isServer) {
    await fetchCsrfCookie();
    response = await send();
  }

  if (!response.ok) {
    let error: ApiErrorBody = {} as ApiErrorBody;

    try {
      error = (await response.json()) as ApiErrorBody;
    } catch {
      // پاسخ JSON نبود؛ پیام کلی کافی است.
    }

    throw new ApiError(
      response.status,
      error.code ?? "SERVER_ERROR",
      error.message ?? "ساخت فایل ممکن نشد.",
      error.errors ?? {},
      error.meta ?? {},
    );
  }

  return response.blob();
}

/** کوتاه‌نویس‌های پرکاربرد. */
export const api = {
  get: <T>(path: string, options?: Omit<RequestOptions, "method" | "body">) =>
    apiFetch<T>(path, { ...options, method: "GET" }),

  post: <T>(
    path: string,
    body?: unknown,
    options?: Omit<RequestOptions, "method" | "body">,
  ) => apiFetch<T>(path, { ...options, method: "POST", body }),

  put: <T>(
    path: string,
    body?: unknown,
    options?: Omit<RequestOptions, "method" | "body">,
  ) => apiFetch<T>(path, { ...options, method: "PUT", body }),

  patch: <T>(
    path: string,
    body?: unknown,
    options?: Omit<RequestOptions, "method" | "body">,
  ) => apiFetch<T>(path, { ...options, method: "PATCH", body }),

  delete: <T>(path: string, options?: Omit<RequestOptions, "method" | "body">) =>
    apiFetch<T>(path, { ...options, method: "DELETE" }),
};
