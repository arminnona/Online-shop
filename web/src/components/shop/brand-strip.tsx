"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { IconArrowLeft, IconArrowRight } from "@/components/shop/icons";
import type { PriceListBrand } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * نوار دایره‌ای برندها بالای «لیست کالا»: لوگو در دایره، نام زیرش با رفتن
 * موس (یا وقتی انتخاب شده). زدن روی برند جدول را به همان برند محدود می‌کند و
 * زدن دوباره برمی‌دارد.
 *
 * اگر دایره‌ها در عرض جا نشوند، لبهٔ هر طرفی که برند بیشتری دارد محو می‌شود.
 * روی دسکتاپ با رفتن موس روی نوار، یک فلش کوچک روی همان لبه نرم پیدا می‌شود
 * که نوار را یک صفحه جابجا می‌کند؛ جای جدایی نمی‌گیرد. روی گوشی فلشی نیست و
 * نوار با کشیدن انگشت جابجا می‌شود. برندِ کم، یعنی نه محو و نه فلش.
 */
export function BrandStrip({
  brands,
  selected,
  onPick,
}: {
  brands: PriceListBrand[];
  selected: string[];
  onPick: (name: string) => void;
}) {
  const track = useRef<HTMLUListElement>(null);
  const [edges, setEdges] = useState({ start: false, end: false });

  /** راست‌به‌چپ: scrollLeft از ۰ به منفی می‌رود. */
  const measure = useCallback(() => {
    const el = track.current;
    if (el === null) return;
    const max = el.scrollWidth - el.clientWidth;
    const at = Math.abs(el.scrollLeft);
    setEdges({ start: at > 4, end: max - at > 4 });
  }, []);

  useEffect(() => {
    measure();
    const el = track.current;
    if (el === null) return;
    const observer = new ResizeObserver(measure);
    observer.observe(el);
    return () => observer.disconnect();
  }, [measure, brands.length]);

  if (brands.length === 0) return null;

  /** `dir` یک یعنی جلو (به سمت چپ در راست‌به‌چپ). */
  const page = (dir: 1 | -1) => {
    const el = track.current;
    if (el === null) return;
    el.scrollBy({ left: -dir * el.clientWidth * 0.8, behavior: "smooth" });
  };

  return (
    <div className="group/strip relative">
      <ul
        ref={track}
        onScroll={measure}
        // فاصلهٔ درونی تا حلقه و بالا آمدن دایره با موس، لب قاب اسکرول بریده نشود.
        className="flex snap-x [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain px-1 pt-1.5 pb-1 sm:gap-3 [&::-webkit-scrollbar]:hidden"
      >
        {brands.map((brand) => {
          const on = selected.includes(brand.name);

          return (
            <li key={brand.name} className="shrink-0 snap-start">
              <button
                type="button"
                onClick={() => onPick(brand.name)}
                aria-pressed={on}
                title={brand.name}
                className="group flex w-16 flex-col items-center gap-1 sm:w-20"
              >
                <span
                  className={cn(
                    "bg-surface grid size-12 place-items-center overflow-hidden rounded-full shadow-sm ring-2 transition-all duration-500 ease-out group-hover:-translate-y-0.5 group-hover:shadow-md sm:size-14",
                    on ? "ring-brand" : "ring-line/60 group-hover:ring-brand",
                  )}
                >
                  {brand.logo !== null ? (
                    // لوگو کوچک و از سرور خودمان است.
                    // eslint-disable-next-line @next/next/no-img-element
                    <img
                      src={brand.logo.thumb_url}
                      alt=""
                      className="size-full object-contain p-1.5"
                    />
                  ) : (
                    <span className="text-ink-muted text-lg font-black">
                      {brand.name.slice(0, 1)}
                    </span>
                  )}
                </span>
                <span
                  className={cn(
                    "line-clamp-1 max-w-full text-[11px] font-medium transition-all duration-500 ease-out",
                    on
                      ? "text-brand translate-y-0 opacity-100"
                      : "text-ink -translate-y-1 opacity-0 group-hover:translate-y-0 group-hover:opacity-100 group-focus-visible:translate-y-0 group-focus-visible:opacity-100",
                  )}
                >
                  {brand.name}
                </span>
              </button>
            </li>
          );
        })}
      </ul>

      <Edge side="start" show={edges.start} label="برندهای قبلی" onClick={() => page(-1)}>
        <IconArrowRight className="size-4" />
      </Edge>
      <Edge side="end" show={edges.end} label="برندهای بعدی" onClick={() => page(1)}>
        <IconArrowLeft className="size-4" />
      </Edge>
    </div>
  );
}

/**
 * لبهٔ محو یک سرِ نوار، با فلشی که فقط روی دسکتاپ و با موس روی نوار دیده
 * می‌شود. خودِ لبه کلیک نمی‌گیرد تا دایرهٔ زیرش هنوز زدنی باشد.
 */
function Edge({
  side,
  show,
  label,
  onClick,
  children,
}: {
  side: "start" | "end";
  show: boolean;
  label: string;
  onClick: () => void;
  children: React.ReactNode;
}) {
  return (
    <div
      aria-hidden={!show}
      className={cn(
        "from-page pointer-events-none absolute inset-y-0 flex w-16 items-start pt-4 transition-opacity duration-300 sm:w-20 sm:pt-5",
        side === "start"
          ? "start-0 justify-start bg-linear-to-l"
          : "end-0 justify-end bg-linear-to-r",
        show ? "opacity-100" : "opacity-0",
      )}
    >
      <button
        type="button"
        aria-label={label}
        tabIndex={show ? 0 : -1}
        onClick={onClick}
        className={cn(
          "bg-surface/95 text-brand ring-line/70 hover:bg-brand hidden size-9 place-items-center rounded-full shadow-md ring-1 backdrop-blur transition-all duration-300 hover:text-white sm:grid",
          "scale-90 opacity-0 group-hover/strip:scale-100 group-hover/strip:opacity-100 focus-visible:opacity-100",
          show && "pointer-events-auto",
        )}
      >
        {children}
      </button>
    </div>
  );
}
