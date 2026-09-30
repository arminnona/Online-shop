import Link from "next/link";

export default function NotFound() {
  return (
    <main className="mx-auto flex w-full max-w-lg flex-1 flex-col justify-center px-4 py-16 text-center">
      <div className="glass rounded-3xl p-8 shadow-lg">
        <p data-numeric className="text-brand-300 text-5xl font-bold">
          ۴۰۴
        </p>
        <h1 className="text-brand mt-4 text-xl font-bold">این صفحه پیدا نشد</h1>
        <p className="text-ink-muted mt-3 text-sm leading-7">
          ممکن است آدرس عوض شده باشد یا کالایی که می‌خواستید حذف شده باشد.
        </p>
        <Link
          href="/"
          className="bg-brand hover:bg-brand-soft mt-6 inline-block rounded-xl px-5 py-2.5 text-sm font-medium text-white transition"
        >
          بازگشت به فروشگاه
        </Link>
      </div>
    </main>
  );
}
