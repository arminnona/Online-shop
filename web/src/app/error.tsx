"use client";

import Link from "next/link";

/** خطای پیش‌بینی‌نشده در رندر یک صفحه. */
export default function ErrorPage({
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  return (
    <main className="mx-auto flex w-full max-w-lg flex-1 flex-col justify-center px-4 py-16 text-center">
      <div className="glass rounded-3xl p-8 shadow-lg">
        <h1 className="text-brand text-xl font-bold">مشکلی پیش آمد</h1>
        <p className="text-ink-muted mt-3 text-sm leading-7">
          صفحه درست بارگذاری نشد. دوباره تلاش کنید؛ اگر تکرار شد کمی بعد برگردید.
        </p>
        <div className="mt-6 flex flex-wrap justify-center gap-2">
          <button
            type="button"
            onClick={reset}
            className="bg-brand hover:bg-brand-soft rounded-xl px-5 py-2.5 text-sm font-medium text-white transition"
          >
            تلاش دوباره
          </button>
          <Link
            href="/"
            className="border-line hover:bg-page-tint rounded-xl border px-5 py-2.5 text-sm transition"
          >
            بازگشت به فروشگاه
          </Link>
        </div>
      </div>
    </main>
  );
}
