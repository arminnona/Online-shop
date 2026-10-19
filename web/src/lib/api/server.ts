/**
 * خواندن API از سمت سرور Next (برای متادیتا، sitemap و initialData).
 *
 * آدرس: `API_INTERNAL_URL`، بعد `INTERNAL_API_URL`، بعد `NEXT_PUBLIC_API_URL`
 * (فقط اگر مطلق باشد). اگر API در دسترس نباشد `null` برمی‌گردد و صفحه
 * بدون داده اولیه رندر می‌شود، نه با خطا.
 */

function serverBase(): string {
  const candidates = [
    process.env.API_INTERNAL_URL,
    process.env.INTERNAL_API_URL,
    process.env.NEXT_PUBLIC_API_URL,
  ];

  for (const value of candidates) {
    if (value !== undefined && /^https?:\/\//.test(value)) {
      return value.replace(/\/+$/, "");
    }
  }

  return "http://api:8080/api/v1";
}

export interface ServerResult<T> {
  status: number;
  data: T | null;
  meta?: Record<string, unknown>;
}

/** GET سمت سرور با کش ۶۰ ثانیه‌ای؛ هیچ‌وقت نمی‌اندازد. */
export async function serverGet<T>(
  path: string,
  query?: Record<string, string | number | undefined>,
): Promise<ServerResult<T> | null> {
  try {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query ?? {})) {
      if (value !== undefined) params.append(key, String(value));
    }
    const qs = params.toString();

    const response = await fetch(`${serverBase()}${path}${qs ? `?${qs}` : ""}`, {
      headers: { Accept: "application/json" },
      next: { revalidate: 60 },
      signal: AbortSignal.timeout(4000),
    });

    if (!response.ok) {
      return { status: response.status, data: null };
    }

    const payload = (await response.json()) as {
      data: T;
      meta?: Record<string, unknown>;
    };

    return { status: response.status, data: payload.data, meta: payload.meta };
  } catch {
    return null;
  }
}

/** آدرس عمومی سایت برای sitemap و آدرس‌های مطلق. */
export function siteUrl(): string {
  return (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost").replace(/\/+$/, "");
}
