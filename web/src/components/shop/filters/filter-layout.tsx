"use client";

import * as Dialog from "@radix-ui/react-dialog";
import { useState, type ReactNode } from "react";

import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import {
  FilterPanel,
  type FilterConfig,
  type FilterToggle,
} from "@/components/shop/filters/filter-panel";
import { activeFilterCount } from "@/components/shop/filters/use-list-filters";
import { IconClose, IconFilter, IconSort } from "@/components/shop/icons";
import type { ListFacets, ListFilters } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

/** چیپ یک فیلتر فعال بالای نتیجه؛ با یک لمس برداشته می‌شود. */
export interface FilterChip {
  key: string;
  label: string;
  clear: () => void;
}

export interface SortOption {
  /** undefined یعنی مرتب‌سازی پیش‌فرض سرور. */
  value: string | undefined;
  label: string;
}

/**
 * چیدمان فهرست فیلترشده — همهٔ فهرست‌های فروشگاه (جستجو، دسته، برند، خرید
 * اعتباری و لیست قیمت) از همین یکی، تا فیلترها همه‌جا یک شکل باشند.
 *
 * `extra`: بخش‌های اضافهٔ همان صفحه (مثل مشخصه‌های دسته) زیر فیلترهای مشترک، با
 * همان ظاهر؛ `extraActive` و `extraChips` شمار و چیپ‌های فعال همان بخش‌ها.
 *
 * **دسکتاپ:** ستون فیلتر سمت راست، چسبیده هنگام اسکرول، با شمار زندهٔ نتیجه
 * بالایش. مرتب‌سازی و چیپ‌های فیلتر فعال بالای نتیجه.
 *
 * **گوشی:** یک ردیف بالای نتیجه، و بس: دکمهٔ «فیلترها» (با تعداد فعال)،
 * مرتب‌سازی، و چند کلید پرکاربرد که با یک لمس روشن می‌شوند. فیلترهای کامل در
 * یک **برگهٔ پایین** باز می‌شوند که نتیجه پشتش زنده عوض می‌شود و دکمهٔ
 * «نمایش N کالا» می‌بنددش.
 */
export function FilterLayout({
  facets,
  filters,
  change,
  reset,
  config,
  sorts,
  total,
  extra,
  extraActive = 0,
  extraChips = [],
  children,
}: {
  facets: ListFacets | undefined;
  filters: ListFilters;
  change: (patch: Partial<ListFilters>) => void;
  reset: () => void;
  config: FilterConfig;
  sorts?: SortOption[];
  total: number;
  extra?: ReactNode;
  extraActive?: number;
  extraChips?: FilterChip[];
  children: ReactNode;
}) {
  const [sheet, setSheet] = useState(false);
  const active = activeFilterCount(filters) + extraActive;
  const chips = [...extraChips, ...activeChips(filters, facets, change)];

  const panel = (
    <>
      <FilterPanel facets={facets} filters={filters} change={change} config={config} />
      {extra !== undefined && (
        <div className="divide-line/70 border-line/70 divide-y border-t">{extra}</div>
      )}
    </>
  );

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-5 lg:grid-cols-[17.5rem_minmax(0,1fr)] lg:gap-6">
      {/* دسکتاپ: اول در DOM، پس در راست‌به‌چپ ستون راست. */}
      <aside className="max-lg:hidden" aria-label="فیلتر نتایج">
        <div className="glass-card overflow-hidden rounded-3xl">
          <header className="filter-head relative overflow-hidden px-4 pt-4 pb-3.5">
            <div className="relative flex items-center gap-2.5">
              <span className="btn-brand grid size-9 place-items-center rounded-xl">
                <IconFilter className="size-4.5" />
              </span>
              <div className="min-w-0 flex-1">
                <h2 className="text-sm font-bold">فیلترها</h2>
                <p className="text-ink-muted flex items-baseline gap-1 text-[11px]">
                  <RollingNumber
                    value={total}
                    className="text-brand-fg text-xs font-bold"
                  />
                  کالا
                </p>
              </div>
              {active > 0 && (
                <button
                  type="button"
                  onClick={reset}
                  className="text-ink-muted hover:text-brand-fg rounded-lg px-2 py-1 text-[11px] transition hover:bg-white/50"
                >
                  پاک کردن همه
                </button>
              )}
            </div>
          </header>

          <div className="px-4 pb-3">
            {panel}
          </div>
        </div>
      </aside>

      <div className="min-w-0 space-y-4">
        {/* گوشی: یک ردیف کشیدنی. */}
        <div className="rail no-scrollbar -mx-4 gap-2 px-4 lg:hidden">
          <button
            type="button"
            onClick={() => setSheet(true)}
            className={cn(
              "flex h-10 items-center gap-2 rounded-full px-4 text-sm font-bold transition active:scale-95",
              active > 0 ? "btn-brand" : "bg-surface ring-line/70 ring-1",
            )}
          >
            <IconFilter className="size-4" />
            فیلترها
            {active > 0 && (
              <span className="grid min-w-5 place-items-center rounded-full bg-white/25 px-1 text-[11px]">
                {toPersianDigits(active)}
              </span>
            )}
          </button>

          {sorts !== undefined && (
            <SortSelect sorts={sorts} value={filters.sort} change={change} />
          )}

          {(config.toggles ?? []).map((key) => (
            <QuickToggle
              key={key}
              toggle={key}
              filters={filters}
              facets={facets}
              change={change}
            />
          ))}
        </div>

        {/* دسکتاپ: مرتب‌سازی به‌صورت قرص‌ها. */}
        {sorts !== undefined && (
          <div className="flex items-center gap-2 max-lg:hidden">
            <span className="text-ink-muted flex items-center gap-1.5 text-xs">
              <IconSort className="size-4" />
              مرتب‌سازی:
            </span>
            <div className="bg-page-tint/70 flex gap-1 rounded-2xl p-1">
              {sorts.map((one) => {
                const on = filters.sort === one.value;

                return (
                  <button
                    key={one.label}
                    type="button"
                    onClick={() => change({ sort: one.value })}
                    className={cn(
                      "rounded-xl px-3.5 py-1.5 text-xs font-medium transition duration-200",
                      on ? "btn-brand" : "text-ink-muted hover:text-ink",
                    )}
                  >
                    {one.label}
                  </button>
                );
              })}
            </div>
          </div>
        )}

        {chips.length > 0 && (
          <ul className="flex flex-wrap items-center gap-2" aria-label="فیلترهای فعال">
            {chips.map((chip) => (
              <li key={chip.key} className="filter-chip-in">
                <button
                  type="button"
                  onClick={chip.clear}
                  aria-label={`برداشتن فیلتر ${chip.label}`}
                  className="bg-brand-tint text-brand-fg ring-brand/20 hover:ring-brand/40 inline-flex items-center gap-1.5 rounded-full py-1 ps-3 pe-1.5 text-xs font-medium ring-1 transition"
                >
                  {chip.label}
                  <span className="bg-brand/15 grid size-4.5 place-items-center rounded-full">
                    <IconClose className="size-3" />
                  </span>
                </button>
              </li>
            ))}
            <li>
              <button
                type="button"
                onClick={reset}
                className="text-ink-muted hover:text-brand-fg text-xs underline underline-offset-4"
              >
                پاک کردن همه
              </button>
            </li>
          </ul>
        )}

        {children}
      </div>

      {/* گوشی: برگهٔ پایین. */}
      <Dialog.Root open={sheet} onOpenChange={setSheet}>
        <Dialog.Portal>
          <Dialog.Overlay className="sheet-fade fixed inset-0 z-50 bg-slate-950/40 backdrop-blur-[2px] lg:hidden" />
          <Dialog.Content
            aria-describedby={undefined}
            className="sheet-up bg-surface fixed inset-x-0 bottom-0 z-50 flex max-h-[88vh] flex-col rounded-t-[2rem] shadow-[0_-20px_50px_-20px_rgb(0_0_0/0.45)] outline-none lg:hidden"
          >
            <span
              aria-hidden
              className="bg-line mx-auto mt-2.5 h-1.5 w-11 rounded-full"
            />

            <header className="flex items-center gap-2 px-5 pt-3 pb-2">
              <Dialog.Title className="flex-1 text-base font-bold">فیلترها</Dialog.Title>
              {active > 0 && (
                <button
                  type="button"
                  onClick={reset}
                  className="text-brand-fg text-xs font-medium"
                >
                  پاک کردن همه
                </button>
              )}
              <Dialog.Close
                aria-label="بستن"
                className="hover:bg-page-tint grid size-9 place-items-center rounded-xl"
              >
                <IconClose className="size-5" />
              </Dialog.Close>
            </header>

            <div className="min-h-0 flex-1 overflow-y-auto px-5 pb-4">{panel}</div>

            <footer className="border-line/70 border-t px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
              <Dialog.Close className="btn-brand flex h-12 w-full items-center justify-center gap-1.5 rounded-2xl text-base font-bold">
                نمایش
                <RollingNumber value={total} className="font-black" />
                کالا
              </Dialog.Close>
            </footer>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </div>
  );
}

/* ─── قطعه‌ها ─────────────────────────────────────────────────────── */

/** مرتب‌سازی روی گوشی: چیپی که منوی بومی سیستم را باز می‌کند. */
function SortSelect({
  sorts,
  value,
  change,
}: {
  sorts: SortOption[];
  value: string | undefined;
  change: (patch: Partial<ListFilters>) => void;
}) {
  const current = sorts.find((one) => one.value === value) ?? sorts[0];

  return (
    <label className="bg-surface ring-line/70 relative flex h-10 items-center gap-1.5 rounded-full ps-3.5 pe-3 text-sm ring-1">
      <IconSort className="text-brand-fg size-4" />
      <span className="font-medium whitespace-nowrap">{current.label}</span>
      <select
        aria-label="مرتب‌سازی"
        value={value ?? ""}
        onChange={(event) => change({ sort: event.target.value || undefined })}
        className="absolute inset-0 cursor-pointer opacity-0"
      >
        {sorts.map((one) => (
          <option key={one.label} value={one.value ?? ""}>
            {one.label}
          </option>
        ))}
      </select>
    </label>
  );
}

const QUICK: Record<FilterToggle, string> = {
  in_stock: "موجود",
  discounted: "تخفیف‌دار",
  cheque: "خرید اعتباری",
};

function QuickToggle({
  toggle,
  filters,
  facets,
  change,
}: {
  toggle: FilterToggle;
  filters: ListFilters;
  facets: ListFacets | undefined;
  change: (patch: Partial<ListFilters>) => void;
}) {
  const on =
    toggle === "in_stock"
      ? filters.inStock
      : toggle === "discounted"
        ? filters.discounted
        : filters.cheque;
  const count = facets?.counts[toggle];
  const patch = (next: boolean): Partial<ListFilters> =>
    toggle === "in_stock"
      ? { inStock: next }
      : toggle === "discounted"
        ? { discounted: next }
        : { cheque: next };

  if (!on && count === 0) return null;

  return (
    <button
      type="button"
      aria-pressed={on}
      onClick={() => change(patch(!on))}
      className={cn(
        "flex h-10 items-center rounded-full px-4 text-sm whitespace-nowrap ring-1 transition active:scale-95",
        on
          ? "bg-brand-tint text-brand-fg ring-brand/40 font-bold"
          : "bg-surface ring-line/70",
      )}
    >
      {QUICK[toggle]}
    </button>
  );
}

/** چیپ‌های فیلترهای فعال؛ هرکدام با یک لمس برداشته می‌شود. */
function activeChips(
  filters: ListFilters,
  facets: ListFacets | undefined,
  change: (patch: Partial<ListFilters>) => void,
): { key: string; label: string; clear: () => void }[] {
  const chips: { key: string; label: string; clear: () => void }[] = [];

  if (filters.category) {
    const name = facets?.categories.find((one) => one.slug === filters.category)?.name;
    chips.push({
      key: "category",
      label: name ?? "دسته",
      clear: () => change({ category: undefined }),
    });
  }

  for (const brand of filters.brands) {
    chips.push({
      key: `brand-${brand}`,
      label: brand,
      clear: () => change({ brands: filters.brands.filter((one) => one !== brand) }),
    });
  }

  if (filters.minRial !== undefined || filters.maxRial !== undefined) {
    const from =
      filters.minRial === undefined
        ? ""
        : `از ${formatToman(filters.minRial, { withUnit: false })}`;
    const to =
      filters.maxRial === undefined
        ? ""
        : `تا ${formatToman(filters.maxRial, { withUnit: false })}`;
    chips.push({
      key: "price",
      label: `${from} ${to} تومان`.trim(),
      clear: () => change({ minRial: undefined, maxRial: undefined }),
    });
  }

  if (filters.minDays) {
    chips.push({
      key: "days",
      label: `چک دست‌کم ${toPersianDigits(Math.round(filters.minDays / 30))} ماه`,
      clear: () => change({ minDays: undefined }),
    });
  }

  if (filters.inStock)
    chips.push({
      key: "in_stock",
      label: "موجود",
      clear: () => change({ inStock: false }),
    });
  if (filters.discounted)
    chips.push({
      key: "discounted",
      label: "تخفیف‌دار",
      clear: () => change({ discounted: false }),
    });
  if (filters.cheque)
    chips.push({
      key: "cheque",
      label: "خرید اعتباری",
      clear: () => change({ cheque: false }),
    });

  return chips;
}
