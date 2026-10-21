"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useId, useMemo, useRef, useState } from "react";

import { IconBox, IconClose, IconSearch } from "@/components/shop/icons";
import { useSearchSuggest, useShopCategories } from "@/lib/api/shop";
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
 * **پیشنهاد هنگام تایپ دو بخش دارد و سبک است.** «دسته‌بندی‌ها» بی هیچ
 * درخواستی می‌آید: فهرست دسته‌ها کوچک است و منو همین حالا آن را دارد،
 * پس در مرورگر فیلتر می‌شود. «محصولات» یک درخواست کوچک است (پنج کالا،
 * بدون قیمت) که ۳۰۰ میلی‌ثانیه پس از آخرین حرف می‌رود و از دو حرف
 * به بالا. فهرست کامل پس از Enter در صفحهٔ جستجو است.
 *
 * @see docs/SPEC.md بخش ۱۸
 */

const STORE_KEY = "shop.recent-searches";
const MAX_RECENT = 6;

/** «ي/ك» عربی و فاصله‌ها را یکی می‌کند تا «كيف» با «کیف» یکی باشد. */
function fold(value: string): string {
  return value
    .replace(/ي/g, "ی")
    .replace(/ك/g, "ک")
    .replace(/[\s‌]+/g, " ")
    .trim()
    .toLowerCase();
}

const MAX_CATEGORIES = 4;
const DEBOUNCE_MS = 300;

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

  // عبارتِ با تأخیر: درخواست محصول به آن وصل است، نه به هر حرف.
  const [settled, setSettled] = useState("");

  useEffect(() => {
    const timer = window.setTimeout(() => setSettled(term), DEBOUNCE_MS);

    return () => window.clearTimeout(timer);
  }, [term]);

  const categories = useShopCategories();
  const suggest = useSearchSuggest(settled);

  // دسته‌های مرتبط: همان فهرست کشِ منو، فیلترشده در مرورگر.
  const matchedCategories = useMemo(() => {
    const needle = fold(term);

    if (needle.length < 2 || categories.data === undefined) return [];

    return categories.data
      .filter((one) => fold(one.name).includes(needle))
      .slice(0, MAX_CATEGORIES);
  }, [term, categories.data]);

  const typing = term.trim().length >= 2;
  const products = typing && settled.trim() === term.trim() ? (suggest.data ?? []) : [];
  const showSuggestions = typing && (matchedCategories.length > 0 || products.length > 0);
  const showRecent = !typing && recent.length > 0;
  const expanded = open && (showSuggestions || showRecent);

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
            aria-expanded={expanded}
            aria-controls={expanded ? listId : undefined}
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

      {expanded && (
        <div
          id={listId}
          className="bg-surface border-line shadow-pop absolute inset-x-0 top-full z-50 mt-2 rounded-2xl border p-2"
        >
          {showSuggestions ? (
            <>
              {matchedCategories.length > 0 && (
                <section>
                  <h3 className="text-brand-fg px-2 pt-1 pb-1 text-xs font-bold">
                    دسته‌بندی‌ها
                  </h3>

                  <ul>
                    {matchedCategories.map((one) => (
                      <li key={one.id}>
                        <Link
                          href={`/categories/${encodeURIComponent(one.slug)}`}
                          onClick={() => {
                            setOpen(false);
                            onDone?.();
                          }}
                          className="hover:bg-page-tint block truncate rounded-lg px-2 py-2 text-sm"
                        >
                          {one.name}
                        </Link>
                      </li>
                    ))}
                  </ul>
                </section>
              )}

              {products.length > 0 && (
                <section className={cn(matchedCategories.length > 0 && "mt-1")}>
                  <h3 className="text-brand-fg px-2 pt-1 pb-1 text-xs font-bold">
                    محصولات
                  </h3>

                  <ul>
                    {products.map((one) => (
                      <li key={one.id}>
                        <Link
                          href={`/products/${encodeURIComponent(one.slug)}`}
                          onClick={() => {
                            setOpen(false);
                            onDone?.();
                          }}
                          className="hover:bg-page-tint flex items-center gap-2.5 rounded-lg px-2 py-1.5"
                        >
                          <span className="bg-page-tint grid size-9 shrink-0 place-items-center overflow-hidden rounded-lg">
                            {one.thumb_url === null ? (
                              <IconBox className="text-ink-muted/60 size-4" />
                            ) : (
                              // eslint-disable-next-line @next/next/no-img-element
                              <img
                                src={one.thumb_url}
                                alt=""
                                loading="lazy"
                                className="size-full object-cover"
                              />
                            )}
                          </span>
                          <span className="min-w-0 flex-1 truncate text-sm">
                            {one.name}
                          </span>{" "}
                        </Link>
                      </li>
                    ))}
                  </ul>
                </section>
              )}

              <button
                type="button"
                onClick={() => go(term)}
                className="text-brand-fg hover:bg-page-tint mt-1 w-full rounded-lg px-2 py-2 text-start text-xs font-medium"
              >
                دیدن همهٔ نتایج «{term.trim()}»
              </button>
            </>
          ) : (
            <>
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
            </>
          )}
        </div>
      )}
    </div>
  );
}
