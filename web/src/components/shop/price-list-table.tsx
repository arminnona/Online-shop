"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";

import { IconSearch } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { inputClass } from "@/components/ui/field";
import { Money } from "@/components/ui/money";
import { Pagination } from "@/components/ui/pagination";
import { apiUrl } from "@/lib/api/client";
import { errorMessage } from "@/lib/api/errors";
import {
  itemHref,
  usePriceList,
  type ListFilters,
  type PriceListRow,
} from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * جدول «لیست کالا»: کالا، موجودی، قیمت نقد، و قیمت چکی در ۱، ۲، ۳، … ماه، با
 * پیوند صفحهٔ کالا.
 *
 * ستون‌های ماه از پاسخ سرور (`max_months`) ساخته می‌شوند. کالایی که سقف مدتش
 * کوتاه‌تر است برای ماه‌های بالاتر «—» می‌گیرد. اگر بیننده اجازهٔ دیدن قیمت
 * چکی را نداشته باشد (تنظیم `cheque.price_visibility`)، ستون‌های ماه نمی‌آیند و
 * فقط نشان «چک» روی کالاهای چکی می‌ماند؛ عدد را سرور اصلاً نمی‌فرستد.
 *
 * `compact` برای جاسازی در صفحهٔ شرایط: بدون جستجو و بدون نوار فیلتر.
 *
 * با `filters` (صفحهٔ لیست قیمت)، جستجو و فیلترها بیرون از جدول‌اند
 * (`FilterLayout`) و جدول همان‌ها را می‌خواند؛ پرسش با صفحه یکی است و React
 * Query یک درخواست بیشتر نمی‌فرستد.
 */
export function PriceListTable({
  onlyCheque = false,
  perPage = 50,
  compact = false,
  filters,
  onPage,
}: {
  onlyCheque?: boolean;
  perPage?: number;
  compact?: boolean;
  filters?: ListFilters;
  onPage?: (page: number) => void;
}) {
  const [term, setTerm] = useState("");
  const [chequeOnly, setChequeOnly] = useState(onlyCheque);
  const [localPage, setLocalPage] = useState(1);
  const debounced = useDebouncedValue(toEnglishDigits(term).trim());
  const external = filters !== undefined;

  const list = usePriceList(
    external
      ? { filters, perPage }
      : { q: debounced, page: localPage, perPage, onlyCheque: chequeOnly },
  );
  const setPage = (page: number) =>
    onPage === undefined ? setLocalPage(page) : onPage(page);

  const rows = list.data?.items ?? [];
  const monthCount = list.data?.max_months ?? 0;
  const canView = list.data?.can_view_cheque_prices === true;
  const canBuy = list.data?.can_buy_cheque === true;
  const signedIn = list.data?.signed_in === true;
  const total = Number(list.data?.meta.total ?? 0);
  const { ref: scrollRef, atEnd, onScroll, touched } = useScrollHint(rows.length > 0);

  return (
    <div className="space-y-4">
      {external && (
        <div className="flex justify-end">
          <a
            href={apiUrl("/shop/price-list/pdf", {
              q: filters.q.trim() || undefined,
              only_cheque: filters.cheque ? 1 : undefined,
            })}
            target="_blank"
            rel="noopener"
            className="border-line hover:bg-page-tint inline-flex items-center rounded-xl border px-4 py-2 text-sm font-medium transition"
          >
            دانلود PDF
          </a>
        </div>
      )}

      {!compact && !external && (
        <div className="flex flex-wrap items-center gap-3">
          <div className="relative min-w-56 flex-1">
            <IconSearch className="text-ink-muted pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
            <input
              value={term}
              onChange={(event) => {
                setTerm(event.target.value);
                setLocalPage(1);
              }}
              placeholder="جستجوی نام کالا"
              aria-label="جستجوی کالا"
              className={`${inputClass} ps-9`}
            />
          </div>

          <label className="flex cursor-pointer items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={chequeOnly}
              onChange={(event) => {
                setChequeOnly(event.target.checked);
                setLocalPage(1);
              }}
            />
            فقط کالاهای خرید اعتباری
          </label>

          {/* همان فیلترهای جدول، کل فهرست (نه فقط این صفحه) */}
          <a
            href={apiUrl("/shop/price-list/pdf", {
              q: debounced || undefined,
              only_cheque: chequeOnly ? 1 : undefined,
            })}
            target="_blank"
            rel="noopener"
            className="border-line hover:bg-page-tint inline-flex items-center rounded-xl border px-4 py-2 text-sm font-medium transition"
          >
            دانلود PDF
          </a>
        </div>
      )}

      {list.isError && <Alert tone="error">{errorMessage(list.error)}</Alert>}

      {list.data !== undefined &&
        !canView &&
        rows.some((row) => row.cheque_available) && (
          <Alert tone="info" title="قیمت چکی برای شما نمایش داده نمی‌شود">
            <p className="leading-7">
              {signedIn
                ? "قیمت چکی فقط برای مشتریانی که خرید اعتباری برایشان فعال است نشان داده می‌شود. "
                : "قیمت چکی فقط پس از ورود نشان داده می‌شود. "}
              کالاهای دارای نشان «چک» را می‌شود چکی خرید.
            </p>
            {!signedIn && (
              <Link
                href="/login?next=%2Fprice-list"
                className="text-brand mt-2 inline-block font-bold underline"
              >
                ورود یا ثبت‌نام
              </Link>
            )}
          </Alert>
        )}

      {list.data !== undefined &&
        canView &&
        !canBuy &&
        rows.some((row) => row.cheque_available) && (
          <Alert tone="info">
            خرید اعتباری برای حساب شما فعال نیست.{" "}
            <Link href="/cheque/terms" className="text-brand font-bold underline">
              دیدن شرایط
            </Link>
          </Alert>
        )}

      <div className="relative">
        <div
          ref={scrollRef}
          onScroll={onScroll}
          onPointerDown={touched}
          // `relative` لازم است: متن مخفی صفحه‌خوان (`sr-only`، absolute) داخل
          // ردیف‌ها بی آن از این قاب بیرون می‌زد و کل صفحه را روی گوشی پهن می‌کرد.
          className="plain-surface relative overflow-x-auto overscroll-x-contain rounded-2xl"
        >
          <table className="w-full min-w-160 text-sm">
            <thead>
              <tr className="border-line text-ink-muted border-b text-xs">
                <th className="bg-surface w-44 min-w-44 px-3 py-3 text-start font-medium lg:sticky lg:start-0 lg:z-10 lg:w-auto lg:min-w-60 lg:shadow-[-10px_0_14px_-12px_rgb(0_0_0/0.35)]">
                  کالا
                </th>
                <th className="px-3 py-3 text-start font-medium">موجودی</th>
                <th className="px-3 py-3 text-start font-medium">قیمت نقد</th>
                {canView &&
                  Array.from({ length: monthCount }, (_, index) => (
                    <th
                      key={index}
                      className="px-3 py-3 text-start font-medium whitespace-nowrap"
                    >
                      {toPersianDigits(index + 1)} ماهه
                    </th>
                  ))}
                {canView && monthCount > 0 && (
                  <th className="px-3 py-3 text-start font-medium whitespace-nowrap">
                    سقف مدت
                  </th>
                )}
                {!canView && (
                  <th className="px-3 py-3 text-start font-medium">خرید اعتباری</th>
                )}
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {list.isLoading &&
                Array.from({ length: 8 }, (_, index) => (
                  <tr key={index} aria-hidden>
                    <td colSpan={4 + monthCount} className="px-3 py-3">
                      <span className="skeleton block h-5 rounded-lg" />
                    </td>
                  </tr>
                ))}

              {rows.map((row) => (
                <Row
                  key={`${row.type}-${row.id}`}
                  row={row}
                  monthCount={monthCount}
                  canView={canView}
                />
              ))}

              {!list.isLoading && rows.length === 0 && (
                <tr>
                  <td
                    colSpan={4 + monthCount}
                    className="text-ink-muted px-3 py-8 text-center"
                  >
                    کالایی پیدا نشد.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {/* لبهٔ محو سمت چپ: «ستون‌های بیشتری آن طرف است». ته جدول که رسید، می‌رود. */}
        <span
          aria-hidden
          className={cn(
            "from-surface pointer-events-none absolute inset-y-px end-px w-10 rounded-e-2xl bg-linear-to-r to-transparent transition-opacity duration-300",
            atEnd ? "opacity-0" : "opacity-100",
          )}
        />
      </div>

      <Pagination
        page={Number(list.data?.meta.page ?? 1)}
        lastPage={Number(list.data?.meta.last_page ?? 1)}
        total={total}
        noun="کالا"
        onChange={setPage}
      />
    </div>
  );
}

function Row({
  row,
  monthCount,
  canView,
}: {
  row: PriceListRow;
  monthCount: number;
  canView: boolean;
}) {
  const months = row.cheque?.months ?? [];

  return (
    <tr className="hover:bg-page-tint/60 transition">
      <td className="bg-surface w-44 min-w-44 px-3 py-2.5 lg:sticky lg:start-0 lg:z-10 lg:w-auto lg:min-w-60 lg:shadow-[-10px_0_14px_-12px_rgb(0_0_0/0.35)]">
        <Link
          href={itemHref(row)}
          className="hover:text-brand-fg flex items-center gap-2 font-medium"
        >
          <span className="line-clamp-2">{row.name}</span>
        </Link>
        {row.type === "package" && row.contents !== null && row.contents.length > 0 ? (
          // پکیج: به‌جای نوشتن «پکیج»، اجزا و تعدادشان
          <ul className="text-ink-muted mt-0.5 space-y-0.5 text-[11px]">
            {row.contents.map((part, index) => (
              <li key={index}>
                {toPersianDigits(part.qty)} × {part.name}
              </li>
            ))}
          </ul>
        ) : (
          <span className="text-ink-muted text-[11px]">
            {row.type === "package" ? "پکیج" : (row.sku ?? "")}
            {row.unit_name ? ` · هر ${row.unit_name}` : ""}
          </span>
        )}
      </td>

      <td className="px-3 py-2.5 whitespace-nowrap">
        {row.stock > 0 ? (
          <span data-numeric>{toPersianDigits(row.stock)} عدد</span>
        ) : (
          <span className="font-medium text-red-600 dark:text-red-400">ناموجود</span>
        )}
      </td>

      <td className="px-3 py-2.5 font-bold whitespace-nowrap">
        <Money rial={row.cash_rial} />
        {row.compare_at_rial !== null && row.compare_at_rial > row.cash_rial && (
          <span className="text-ink-muted ms-1 text-[11px] font-normal line-through">
            <Money rial={row.compare_at_rial} />
          </span>
        )}
      </td>

      {canView &&
        Array.from({ length: monthCount }, (_, index) => {
          const price = months[index];

          return (
            <td
              key={index}
              className={cn(
                "px-3 py-2.5 whitespace-nowrap",
                price === undefined && "text-ink-muted",
              )}
            >
              {price === undefined ? "—" : <Money rial={price.price_rial} />}
            </td>
          );
        })}

      {canView && monthCount > 0 && (
        <td className="px-3 py-2.5 whitespace-nowrap">
          {row.cheque === null ? (
            <span className="text-ink-muted">—</span>
          ) : (
            <span>
              <Money rial={row.cheque.max_price_rial} />
              <span className="text-ink-muted ms-1 text-[11px]">
                ({toPersianDigits(row.cheque.max_days)} روز)
              </span>
            </span>
          )}
        </td>
      )}

      {!canView && (
        <td className="px-3 py-2.5">
          {row.cheque_available ? (
            <span className="text-brand-fg text-xs font-medium">چکی هم می‌شود</span>
          ) : (
            <span className="text-ink-muted">—</span>
          )}
        </td>
      )}
    </tr>
  );
}

/**
 * راهنمای «این جدول به چپ می‌رود» روی گوشی.
 *
 * دو و نیم ثانیه بعد از رسیدن ردیف‌ها، جدول یک بار نرم کمی به چپ می‌لغزد و
 * برمی‌گردد. فقط اگر واقعاً ستونی بیرون از دید باشد و مشتری خودش هنوز دست
 * نزده باشد؛ و در هر نشست مرورگر فقط یک بار، که آزاردهنده نشود.
 *
 * راست‌به‌چپ: `scrollLeft` از ۰ شروع می‌شود و به سمت چپ منفی می‌شود.
 */
function useScrollHint(ready: boolean) {
  const ref = useRef<HTMLDivElement>(null);
  const touchedRef = useRef(false);
  const [atEnd, setAtEnd] = useState(false);

  const measure = () => {
    const el = ref.current;
    if (el === null) return;
    setAtEnd(el.scrollWidth - el.clientWidth - Math.abs(el.scrollLeft) < 4);
  };

  useEffect(() => {
    if (!ready) return;
    const el = ref.current;
    if (el === null) return;

    const KEY = "shop.price-list.hinted";
    let frame = 0;

    const timer = window.setTimeout(() => {
      measure();
      const hidden = el.scrollWidth - el.clientWidth;
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      let seen = false;
      try {
        seen = sessionStorage.getItem(KEY) === "1";
        sessionStorage.setItem(KEY, "1");
      } catch {
        // بدون حافظهٔ نشست، راهنما هر بار می‌آید؛ ایرادی نیست.
      }
      if (hidden < 24 || seen || reduce || touchedRef.current || el.scrollLeft !== 0)
        return;

      const distance = Math.min(72, hidden);
      const duration = 1400;
      const start = performance.now();
      const step = (now: number) => {
        if (touchedRef.current) return;
        const t = Math.min(1, (now - start) / duration);
        // رفت و برگشت روی یک نیم‌موج سینوسی، با شروع و پایان آرام.
        el.scrollLeft =
          -distance * Math.sin(Math.PI * (0.5 - 0.5 * Math.cos(Math.PI * t)));
        if (t < 1) frame = requestAnimationFrame(step);
      };
      frame = requestAnimationFrame(step);
    }, 2500);

    return () => {
      window.clearTimeout(timer);
      cancelAnimationFrame(frame);
    };
  }, [ready]);

  return {
    ref,
    atEnd,
    onScroll: measure,
    touched: () => {
      touchedRef.current = true;
    },
  };
}
