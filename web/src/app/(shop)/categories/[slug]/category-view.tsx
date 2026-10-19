"use client";

import { notFound, usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { IconClose, IconFilter, IconSort } from "@/components/shop/icons";
import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Pagination } from "@/components/ui/pagination";
import { ApiError, errorMessage } from "@/lib/api/errors";
import {
  SORT_LABELS,
  useCategoryPage,
  type CategoryPageData,
  type ShopFilter,
  type SortKey,
} from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * فهرست یک دسته، با فیلتر مشخصات و مرتب‌سازی.
 *
 * **گزینه‌های فیلتر از سرور می‌آیند** و فقط مشخصه‌هایی که دسته «قابل
 * فیلتر» تعریف کرده. ساختن فهرست از روی کالاهای همین صفحه غلط بود:
 * صفحه دوم گزینه‌های دیگری می‌داد.
 *
 * **فهرست مرتب‌سازی‌ها هم از سرور می‌آید.** مرتب‌سازی قیمتی برای دسته
 * بزرگ در دسترس نیست (قیمت ستون نیست و باید حساب شود)، و سرور خودش
 * می‌گوید چه چیزی می‌تواند بدهد. فرانت گزینه‌ای نمی‌سازد که کار نکند.
 *
 * **فیلترها روی دسکتاپ یک ستون کنار فهرست‌اند و روی گوشی یک کشو.** نوار
 * افقی قبلی با پنج مشخصه و هر کدام شش گزینه، نصف صفحه را می‌گرفت.
 *
 * فیلتر یا مرتب‌سازی که عوض شود صفحه به ۱ برمی‌گردد. ماندن روی صفحه ۵
 * با فیلتر تازه یعنی فهرستی خالی که دلیلش معلوم نیست.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function CategoryView({
  slug,
  initialData,
}: {
  slug: string;
  initialData?: CategoryPageData;
}) {
  return <CategoryBody key={slug} slug={slug} initialData={initialData} />;
}

const SORT_KEYS: SortKey[] = ["newest", "name", "price_asc", "price_desc"];

/**
 * فیلتر و مرتب‌سازی و صفحه در **آدرس** نگه داشته می‌شوند (`?sort=&page=&attr[key]=`)؛
 * پس لینک قابل اشتراک است و با عوض شدن دسته (key = slug) از نو شروع می‌شود.
 */
function CategoryBody({
  slug,
  initialData,
}: {
  slug: string;
  initialData?: CategoryPageData;
}) {
  const router = useRouter();
  const pathname = usePathname();
  const search = useSearchParams();

  const attrKey = Array.from(search.entries())
    .filter(([key]) => key.startsWith("attr["))
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
    .join("&");
  const attr = useMemo(() => {
    const out: Record<string, string> = {};
    for (const [key, value] of new URLSearchParams(attrKey)) {
      const match = key.match(/^attr\[(.+)\]$/);
      if (match !== null && value !== "") out[match[1]] = value;
    }
    return out;
  }, [attrKey]);

  const sortParam = search.get("sort");
  const sort: SortKey = SORT_KEYS.includes(sortParam as SortKey)
    ? (sortParam as SortKey)
    : "newest";
  const page = Math.max(1, Number(search.get("page")) || 1);

  const [filtersOpen, setFiltersOpen] = useState(false);

  const isDefault = Object.keys(attr).length === 0 && sort === "newest" && page === 1;
  const result = useCategoryPage(
    slug,
    { attr, page, sort },
    isDefault ? initialData : undefined,
  );

  // بازنویسی آدرس بدون اضافه کردن ورودی به تاریخچه.
  const update = (next: {
    attr?: Record<string, string>;
    sort?: SortKey;
    page?: number;
  }) => {
    const params = new URLSearchParams();
    const nextAttr = next.attr ?? attr;
    const nextSort = next.sort ?? sort;
    const nextPage = next.page ?? 1;

    for (const [key, value] of Object.entries(nextAttr))
      params.set(`attr[${key}]`, value);
    if (nextSort !== "newest") params.set("sort", nextSort);
    if (nextPage > 1) params.set("page", String(nextPage));

    const qs = params.toString();
    router.replace(qs === "" ? pathname : `${pathname}?${qs}`, { scroll: false });
  };

  // با عوض شدن صفحه، بالای فهرست نشان داده شود.
  useEffect(() => {
    window.scrollTo({ top: 0 });
  }, [page]);

  if (result.error instanceof ApiError && result.error.status === 404) {
    notFound();
  }

  const pick = (key: string, value: string) => {
    const next = { ...attr };

    // زدن روی گزینه فعال، همان فیلتر را برمی‌دارد.
    if (next[key] === value) {
      delete next[key];
    } else {
      next[key] = value;
    }

    update({ attr: next });
  };

  const clear = () => update({ attr: {} });

  const category = result.data?.category;
  const filters = result.data?.filters ?? [];
  const items = result.data?.items ?? [];
  const sorts = result.data?.sorts ?? ["newest", "name"];
  const chosen = Object.keys(attr).length;
  const total = result.data?.meta.total ?? items.length;

  const usableFilters = filters.filter(
    (one) => one.options !== null && one.options.length > 0,
  );

  return (
    <div className="space-y-6">
      <Breadcrumbs
        trail={[
          { label: "فروشگاه", href: "/" },
          { label: "دسته‌ها", href: "/categories" },
          { label: category?.name ?? "…" },
        ]}
      />

      <header className="space-y-2">
        <h1 className="text-2xl font-bold">{category?.name ?? "…"}</h1>

        {category?.description !== null && category?.description !== undefined && (
          <p className="text-ink-muted max-w-2xl text-sm leading-7">
            {category.description}
          </p>
        )}
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      <div className="grid gap-6 lg:grid-cols-[16rem_1fr] lg:items-start">
        {/* ستون فیلتر — روی دسکتاپ می‌چسبد تا با اسکرول فهرست نرود. */}
        {usableFilters.length > 0 && (
          <aside className="hidden lg:sticky lg:top-40 lg:block">
            <FilterPanel
              filters={usableFilters}
              chosen={attr}
              onPick={pick}
              onClear={chosen > 0 ? clear : undefined}
            />
          </aside>
        )}

        <div className={cn("space-y-4", usableFilters.length === 0 && "lg:col-span-2")}>
          <Toolbar
            total={total}
            chosen={chosen}
            sort={sort}
            sorts={sorts}
            onSort={(next) => update({ sort: next })}
            onOpenFilters={
              usableFilters.length > 0 ? () => setFiltersOpen(true) : undefined
            }
          />

          {chosen > 0 && (
            <ChosenChips
              chosen={attr}
              filters={usableFilters}
              onRemove={(key) => pick(key, attr[key])}
              onClear={clear}
            />
          )}

          {result.isLoading ? (
            <CardGridSkeleton count={8} />
          ) : items.length === 0 ? (
            <Alert tone="info">
              {chosen > 0
                ? "با این فیلترها کالایی پیدا نشد. یکی از فیلترها را بردارید."
                : "این دسته هنوز کالایی ندارد."}
            </Alert>
          ) : (
            <>
              <CardGrid items={items} />

              <Pagination
                page={result.data?.meta.page ?? 1}
                lastPage={result.data?.meta.last_page ?? 1}
                total={total}
                noun="کالا"
                onChange={(next) => update({ page: next })}
              />
            </>
          )}
        </div>
      </div>

      {/* کشوی فیلتر روی گوشی. */}
      {filtersOpen && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <button
            type="button"
            aria-label="بستن فیلترها"
            onClick={() => setFiltersOpen(false)}
            className="absolute inset-0 bg-slate-950/50 backdrop-blur-sm"
          />

          <div className="bg-surface absolute inset-x-0 bottom-0 max-h-[80vh] overflow-y-auto rounded-t-3xl p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <div className="mb-4 flex items-center gap-2">
              <h2 className="flex-1 font-bold">فیلترها</h2>
              <button
                type="button"
                aria-label="بستن"
                onClick={() => setFiltersOpen(false)}
                className="hover:bg-page-tint rounded-xl p-2"
              >
                <IconClose />
              </button>
            </div>

            <FilterPanel
              filters={usableFilters}
              chosen={attr}
              onPick={pick}
              onClear={chosen > 0 ? clear : undefined}
            />

            <Button
              className="mt-4 w-full justify-center"
              onClick={() => setFiltersOpen(false)}
            >
              دیدن {toPersianDigits(total)} کالا
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   نوار ابزار
   ══════════════════════════════════════════════════════════════════════ */

/**
 * شمار نتیجه، مرتب‌سازی، و دکمه فیلتر روی گوشی.
 *
 * مرتب‌سازی یک `select` بومی است و نه یک منوی ساختگی: روی گوشی،
 * انتخابگر بومی چرخ خود سیستم را باز می‌کند که از هر منوی دست‌سازی
 * بهتر کار می‌کند.
 */
function Toolbar({
  total,
  chosen,
  sort,
  sorts,
  onSort,
  onOpenFilters,
}: {
  total: number;
  chosen: number;
  sort: SortKey;
  sorts: SortKey[];
  onSort: (next: SortKey) => void;
  onOpenFilters?: () => void;
}) {
  return (
    <div className="glass-card flex flex-wrap items-center gap-3 rounded-2xl px-3 py-2.5">
      <span className="text-ink-muted text-xs" data-numeric>
        {toPersianDigits(total)} کالا
      </span>

      <div className="ms-auto flex items-center gap-2">
        {onOpenFilters !== undefined && (
          <button
            type="button"
            onClick={onOpenFilters}
            className="border-line hover:bg-page-tint flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs lg:hidden"
          >
            <IconFilter className="size-3.5" />
            فیلتر
            {chosen > 0 && (
              <span className="bg-brand grid size-4 place-items-center rounded-full text-[10px] text-white">
                {toPersianDigits(chosen)}
              </span>
            )}
          </button>
        )}

        <label className="flex items-center gap-1.5">
          <IconSort className="text-ink-muted size-3.5" />
          <span className="sr-only">مرتب‌سازی</span>
          <select
            value={sort}
            onChange={(event) => onSort(event.target.value as SortKey)}
            className="border-line bg-surface/60 rounded-xl border px-2 py-1.5 text-xs outline-none"
          >
            {sorts.map((one) => (
              <option key={one} value={one}>
                {SORT_LABELS[one]}
              </option>
            ))}
          </select>
        </label>
      </div>
    </div>
  );
}

/**
 * فیلترهای انتخاب‌شده، به‌شکل برچسب قابل حذف.
 *
 * فیلتری که فقط در ستون کناری تیک خورده باشد، روی گوشی که ستون پنهان
 * است نامرئی می‌ماند و مشتری نمی‌فهمد چرا فهرست خالی است.
 */
function ChosenChips({
  chosen,
  filters,
  onRemove,
  onClear,
}: {
  chosen: Record<string, string>;
  filters: ShopFilter[];
  onRemove: (key: string) => void;
  onClear: () => void;
}) {
  return (
    <div className="flex flex-wrap items-center gap-2">
      {Object.entries(chosen).map(([key, value]) => {
        const filter = filters.find((one) => one.key === key);

        return (
          <button
            key={key}
            type="button"
            onClick={() => onRemove(key)}
            className="bg-brand-tint text-brand-fg hover:bg-brand-tint-2 flex items-center gap-1.5 rounded-full px-3 py-1 text-xs transition"
          >
            {filter?.name ?? key}: {value}
            <IconClose className="size-3" />
          </button>
        );
      })}

      <button
        type="button"
        onClick={onClear}
        className="text-ink-muted hover:text-ink text-xs underline"
      >
        برداشتن همه
      </button>
    </div>
  );
}

/**
 * ستون فیلترها.
 *
 * مشخصه‌ای که گزینه‌های از پیش تعیین‌شده ندارد (متن آزاد، عدد) فیلتر
 * دکمه‌ای نمی‌گیرد: ساختن فهرست گزینه از مقدارهای واقعی یک پرسش سنگین
 * روی jsonb می‌خواست و فایده‌اش فقط حذف گزینه‌های بی‌نتیجه بود.
 */
function FilterPanel({
  filters,
  chosen,
  onPick,
  onClear,
}: {
  filters: ShopFilter[];
  chosen: Record<string, string>;
  onPick: (key: string, value: string) => void;
  onClear?: () => void;
}) {
  return (
    <div className="glass-card divide-line divide-y rounded-3xl">
      {filters.map((filter) => (
        <fieldset key={filter.key} className="space-y-2 p-4">
          <legend className="text-sm font-medium">
            {filter.name}
            {filter.unit_label !== null && (
              <span className="text-ink-muted"> ({filter.unit_label})</span>
            )}
          </legend>

          <div className="flex flex-wrap gap-1.5">
            {(filter.options ?? []).map((option) => {
              const on = chosen[filter.key] === option;

              return (
                <button
                  key={option}
                  type="button"
                  aria-pressed={on}
                  onClick={() => onPick(filter.key, option)}
                  className={cn(
                    "rounded-full border px-3 py-1 text-xs transition",
                    on
                      ? "bg-brand border-brand text-white"
                      : "border-line hover:border-brand/50 hover:bg-brand-tint",
                  )}
                >
                  {option}
                </button>
              );
            })}
          </div>
        </fieldset>
      ))}

      {onClear !== undefined && (
        <div className="p-3">
          <Button variant="ghost" size="sm" className="w-full" onClick={onClear}>
            برداشتن همه فیلترها
          </Button>
        </div>
      )}
    </div>
  );
}
