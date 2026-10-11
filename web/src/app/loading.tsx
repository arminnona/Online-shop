/** حالت بارگذاری ساده برای جابجایی بین صفحه‌ها. */
export default function Loading() {
  return (
    <div className="flex flex-1 items-center justify-center py-16" role="status">
      <span className="sr-only">در حال بارگذاری…</span>
      <div className="skeleton h-24 w-full max-w-md rounded-3xl" aria-hidden />
    </div>
  );
}
