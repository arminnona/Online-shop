import Link from "next/link";

import { cn } from "@/lib/cn";

/**
 * کارت شیشه‌ای که تا ساخته شدن صفحه‌های واقعی جای آن‌ها را نگه می‌دارد و
 * فهرست کارهای باقی‌مانده همان بخش را نشان می‌دهد.
 *
 * با پیش رفتن فاز ۱ این کارت‌ها یکی‌یکی با صفحه واقعی عوض می‌شوند.
 */
export function PanelPlaceholder({
  title,
  description,
  items,
  reference,
  className,
}: {
  title: string;
  description: string;
  items: string[];
  reference: string;
  className?: string;
}) {
  return (
    <main
      className={cn(
        "mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center px-4 py-16",
        className,
      )}
    >
      <div className="glass rounded-3xl p-6 shadow-lg sm:p-10">
        <p className="text-ink-muted text-xs font-medium tracking-wide">
          در حال ساخت — فاز ۱
        </p>

        <h1 className="text-brand mt-2 text-2xl font-bold sm:text-3xl">{title}</h1>

        <p className="text-ink-muted mt-3 leading-7">{description}</p>

        <ul className="mt-6 space-y-2 text-sm">
          {items.map((item) => (
            <li key={item} className="flex gap-2">
              <span
                aria-hidden
                className="bg-accent-500 mt-2 size-1.5 shrink-0 rounded-full"
              />
              <span>{item}</span>
            </li>
          ))}
        </ul>

        <p className="border-line text-ink-muted mt-6 border-t pt-4 text-xs">
          مرجع: {reference}
        </p>
      </div>

      <nav className="mt-6 flex flex-wrap gap-3 text-sm">
        <Link className="text-brand-soft underline-offset-4 hover:underline" href="/">
          فروشگاه
        </Link>
        <Link
          className="text-brand-soft underline-offset-4 hover:underline"
          href="/account"
        >
          پنل مشتری
        </Link>
        <Link
          className="text-brand-soft underline-offset-4 hover:underline"
          href="/partner"
        >
          پنل شریک
        </Link>
        <Link
          className="text-brand-soft underline-offset-4 hover:underline"
          href="/admin"
        >
          پنل ادمین
        </Link>
        <Link
          className="text-brand-soft underline-offset-4 hover:underline"
          href="/health"
        >
          وضعیت سرویس
        </Link>
      </nav>
    </main>
  );
}
