"use client";

/**
 * خطایی که از خود چیدمان ریشه می‌آید. چون جای `<html>` را می‌گیرد، استایل
 * سراسری در دسترس نیست و فقط استایل درون‌خطی ساده می‌گذاریم.
 */
export default function GlobalError({
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  return (
    <html lang="fa" dir="rtl">
      <body
        style={{
          fontFamily: "system-ui, sans-serif",
          display: "grid",
          placeItems: "center",
          minHeight: "100vh",
          margin: 0,
          textAlign: "center",
        }}
      >
        <div>
          <h1>مشکلی پیش آمد</h1>
          <p>سایت موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.</p>
          <button type="button" onClick={reset} style={{ padding: "8px 20px" }}>
            تلاش دوباره
          </button>
        </div>
      </body>
    </html>
  );
}
