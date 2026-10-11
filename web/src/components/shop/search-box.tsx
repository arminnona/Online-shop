"use client";

import { useRouter } from "next/navigation";
import { useEffect, useId, useRef, useState } from "react";

import { IconClose, IconSearch } from "@/components/shop/icons";
import { cn } from "@/lib/cn";

/**
 * جستجوی فروشگاه.
 *
 * **با Enter به صفحه جستجو می‌رود و نتیجه را درجا نشان نمی‌دهد.**
 * پیشنهاد زنده یعنی یک درخواست به ازای هر حرف، و نتیجه جستجو آدرس قابل
 * اشتراک لازم دارد.
 *
 * ولی **جستجوهای اخیر** نشان داده می‌شوند و این یکی هیچ درخواستی
 * نمی‌خواهد: فهرست در `localStorage` همین مرورگر است. در خرید عمده،
 * مشتری چند بار در هفته دنبال همان چند قلم می‌گردد و تایپ دوباره نام
 * کالای پزشکی روی گوشی آزاردهنده است.
 *
 * جستجوها **در مرورگر** می‌مانند و به سرور نمی‌روند: چیزی که مشتری
 * دنبالش گشته، اطلاعات خودش است و دلیلی برای ذخیره‌اش روی سرور نداریم.
 *
 * @see docs/SPEC.md بخش ۱۸
 */

const STORE_KEY = "shop.recent-searches";
const MAX_RECENT = 6;

function readRecent(): string[] {
  if (typeof window === "undefined") return [];

  try {
    const raw = window.localStorage.getItem(STORE_KEY);
    if (raw === null) return [];

    const parsed: unknown = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];

    return parsed.filter((one): one is string => typeof one === "string");
  } catch {
    // localStorage می‌تواند پر یا خاموش باشد؛ نبودِ تاریخچه خطا نیست.
    return [];
  }
}

function writeRecent(terms: string[]): void {
  try {
    window.localStorage.setItem(STORE_KEY, JSON.stringify(terms));
  } catch {
    /* همان دلیل بالا */
  }
}

export function SearchBox({
  className,
  autoFocus = false,
  onDone,
}: {
  className?: string;
  autoFocus?: boolean;
  onDone?: () => void;
}) {
  const router = useRouter();
  const listId = useId();

  const [term, setTerm] = useState("");
  const [open, setOpen] = useState(false);

  /*
   | تاریخچه در **مقداردهی اولیه** خوانده می‌شود و نه در یک افکت.
   |
   | روی سرور `localStorage` وجود ندارد و `readRecent` آنجا [] می‌دهد،
   | ولی این اختلاف به خروجی نمی‌رسد: فهرست فقط وقتی رندر می‌شود که
   | `open` درست باشد و آن از false شروع می‌کند. پس هم hydration سالم
   | می‌ماند و هم یک رندر اضافه به صفحه تحمیل نمی‌شود.
   */
  const [recent, setRecent] = useState<string[]>(readRecent);

  const box = useRef<HTMLDivElement>(null);

  // کلیک بیرون، فهرست را می‌بندد.
  useEffect(() => {
    if (!open) return;

    const close = (event: MouseEvent) => {
      if (box.current !== null && !box.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };

    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);

  const go = (value: string) => {
    const clean = value.trim();
    if (clean === "") return;

    const next = [clean, ...recent.filter((one) => one !== clean)].slice(0, MAX_RECENT);
    setRecent(next);
    writeRecent(next);

    setOpen(false);
    onDone?.();
    router.push(`/search?q=${encodeURIComponent(clean)}`);
  };

  const forget = (value: string) => {
    const next = recent.filter((one) => one !== value);
    setRecent(next);
    writeRecent(next);
  };

  return (
    <div ref={box} className={cn("relative", className)}>
      <form
        role="search"
        onSubmit={(event) => {
          event.preventDefault();
          go(term);
        }}
      >
        <div
          className={cn(
            "border-line bg-surface/70 flex h-11 items-center gap-2 rounded-2xl border px-3",
            "focus-within:border-brand focus-within:ring-brand-ring transition focus-within:ring-4",
          )}
        >
          <IconSearch className="text-ink-muted size-4 shrink-0" />

          <input
            type="search"
            value={term}
            autoFocus={autoFocus}
            onChange={(event) => setTerm(event.target.value)}
            onFocus={() => setOpen(true)}
            role="combobox"
            aria-autocomplete="list"
            placeholder="نام کالا، برند یا کد…"
            aria-label="جستجوی کالا"
            aria-expanded={open && recent.length > 0}
            aria-controls={open && recent.length > 0 ? listId : undefined}
            className="min-w-0 flex-1 bg-transparent text-sm outline-none"
          />

          {term !== "" && (
            <button
              type="button"
              aria-label="پاک کردن"
              onClick={() => setTerm("")}
              className="text-ink-muted hover:text-ink"
            >
              <IconClose className="size-4" />
            </button>
          )}
        </div>
      </form>

      {open && recent.length > 0 && (
        <div
          id={listId}
          className="glass-card shadow-pop absolute inset-x-0 top-full z-50 mt-2 rounded-2xl p-2"
        >
          <p className="text-ink-muted px-2 pb-1 text-[11px]">جستجوهای اخیر شما</p>

          <ul>
            {recent.map((one) => (
              <li key={one} className="flex items-center">
                <button
                  type="button"
                  onClick={() => go(one)}
                  className="hover:bg-page-tint min-w-0 flex-1 truncate rounded-lg px-2 py-2 text-start text-sm"
                >
                  {one}
                </button>

                <button
                  type="button"
                  aria-label={`حذف «${one}» از تاریخچه`}
                  onClick={() => forget(one)}
                  className="text-ink-muted hover:text-ink rounded-lg p-2"
                >
                  <IconClose className="size-3.5" />
                </button>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
