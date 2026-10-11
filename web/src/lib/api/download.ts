import { apiUrl, type RequestOptions } from "@/lib/api/client";
import { ApiError, type ApiErrorBody } from "@/lib/api/errors";

/**
 * دانلود فایل از API با fetch و Blob.
 *
 * لینک ساده `<a href>` اگر نشست تمام شده یا دسترسی نباشد، صفحه JSON خطا را
 * نشان می‌دهد. اینجا خطا مثل بقیه درخواست‌ها `ApiError` می‌شود تا کنار دکمه
 * قابل نمایش باشد.
 */
export async function downloadApiFile(
  path: string,
  query?: RequestOptions["query"],
  fallbackName = "download",
): Promise<void> {
  const response = await fetch(apiUrl(path, query), {
    credentials: "include",
    headers: { Accept: "*/*", "X-Requested-With": "XMLHttpRequest" },
  });

  if (!response.ok) {
    let body: ApiErrorBody | undefined;

    try {
      body = (await response.json()) as ApiErrorBody;
    } catch {
      body = undefined;
    }

    throw new ApiError(
      response.status,
      body?.code ?? "SERVER_ERROR",
      body?.message ?? "دریافت فایل ممکن نشد.",
      body?.errors ?? {},
    );
  }

  const disposition = response.headers.get("Content-Disposition") ?? "";
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
  let filename = fallbackName;

  if (match !== null) {
    try {
      filename = decodeURIComponent(match[1]);
    } catch {
      filename = match[1];
    }
  }

  const url = URL.createObjectURL(await response.blob());
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
}
