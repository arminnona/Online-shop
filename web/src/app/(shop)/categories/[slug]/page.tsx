"use client";

import { useParams } from "next/navigation";
import { useState } from "react";

import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useCategoryPage, type ShopFilter } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * فهرست یک دسته، با فیلتر مشخصات.
 *
 * **گزینه‌های فیلتر از سرور می‌آیند** و فقط مشخصه‌هایی که دسته «قابل
 * فیلتر» تعریف کرده. ساختن فهرست از روی کالاهای همین صفحه غلط بود:
 * صفحه دوم گزینه‌های دیگری می‌داد.
 *
 * فیلتر که عوض شود صفحه به ۱ برمی‌گردد. ماندن روی صفحه ۵ با فیلتر تازه
 * یعنی فهرستی خالی که دلیلش معلوم نیست.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function CategoryPage() {
  const params = useParams<{ slug: string }>();
  const slug = decodeURIComponent(params.slug);

  const [attr, setAttr] = useState<Record<string, string>>({});
  const [page, setPage] = useState(1);

  const result = useCategoryPage(slug, { attr, page });

  const pick = (key: string, value: string) => {
    setPage(1);
    setAttr((old) => {
      const next = { ...old };

      // زدن روی گزینه فعال، همان فیلتر را برمی‌دارد.
      if (next[key] === value) {
        delete next[key];
      } else {
        next[key] = value;
      }

      return next;
    });
  };

  const category = result.data?.category;
  const filters = result.data?.filters ?? [];
  const items = result.data?.items ?? [];
  const chosen = Object.keys(attr).length;

  return (
    <div className="space-y-6">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold">{category?.name ?? "…"}</h1>

        {category?.description !== null && category?.description !== undefined && (
          <p className="text-ink-muted max-w-2xl text-sm leading-6">
            {category.description}
          </p>
        )}

        {result.data !== undefined && (
          <p className="text-ink-muted text-xs">
            {toPersianDigits(result.data.meta.total ?? items.length)} کالا
          </p>
        )}
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      {filters.length > 0 && (
        <FilterBar
          filters={filters}
          chosen={attr}
          onPick={pick}
          onClear={
            chosen > 0
              ? () => {
                  setAttr({});
                  setPage(1);
                }
              : undefined
          }
        />
      )}

      {result.isLoading ? (
        <CardGridSkeleton />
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
            total={result.data?.meta.total ?? 0}
            onChange={setPage}
          />
        </>
      )}
    </div>
  );
}

/**
 * نوار فیلتر.
 *
 * مشخصه‌ای که گزینه‌های از پیش تعیین‌شده ندارد (متن آزاد، عدد) فیلتر
 * دکمه‌ای نمی‌گیرد: ساختن فهرست گزینه از مقدارهای واقعی یک پرسش سنگین
 * روی jsonb می‌خواست و فایده‌اش فقط حذف گزینه‌های بی‌نتیجه بود.
 */
function FilterBar({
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
  const usable = filters.filter((one) => one.options !== null && one.options.length > 0);

  if (usable.length === 0) {
    return null;
  }

  return (
    <section className="glass-card space-y-3 rounded-2xl p-3">
      {usable.map((filter) => (
        <div key={filter.key} className="flex flex-wrap items-center gap-2">
          <span className="text-ink-muted w-24 shrink-0 text-xs">
            {filter.name}
            {filter.unit_label !== null && ` (${filter.unit_label})`}
          </span>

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
                    : "border-line hover:bg-page-tint",
                )}
              >
                {option}
              </button>
            );
          })}
        </div>
      ))}

      {onClear !== undefined && (
        <Button variant="ghost" size="sm" onClick={onClear}>
          برداشتن همه فیلترها
        </Button>
      )}
    </section>
  );
}
