import type { Metadata } from "next";

export const metadata: Metadata = {
  title: "بدون اینترنت",
  robots: { index: false, follow: false },
};

/**
 * صفحه‌ای که سرویس‌ورکر وقتی شبکه نیست نشان می‌دهد.
 *
 * ایستا و بدون داده، چون همین HTML در کش می‌ماند. «تلاش دوباره» یک لینک ساده
 * است، نه دکمهٔ جاوااسکریپتی: شاید اسکریپت‌های صفحه در کش نباشند.
 */
export default function OfflinePage() {
  return (
    <main className="shop-bg flex min-h-dvh flex-col items-center justify-center gap-4 px-6 text-center">
      <span className="brand-wash grid size-20 place-items-center rounded-[1.75rem] text-white shadow-lg">
        <svg
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
          strokeLinejoin="round"
          className="size-9"
          aria-hidden
        >
          <path d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0M12 19.5h.01M3 3l18 18" />
        </svg>
      </span>

      <div className="space-y-1.5">
        <h1 className="text-lg font-bold">اتصال اینترنت برقرار نیست</h1>
        <p className="text-ink-muted text-sm leading-6">
          اینترنت گوشی را بررسی کنید و دوباره امتحان کنید.
        </p>
      </div>

      {/* بارگذاری کامل عمداً: Link بدون اسکریپت‌های کش‌نشده کار نمی‌کند. */}
      {/* eslint-disable-next-line @next/next/no-html-link-for-pages */}
      <a
        href="/"
        className="btn-brand flex h-12 items-center justify-center rounded-2xl px-8 text-base font-bold"
      >
        تلاش دوباره
      </a>
    </main>
  );
}
