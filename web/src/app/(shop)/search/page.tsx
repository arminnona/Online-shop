"use client";

import Link from "next/link";
import { Suspense } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { FilterLayout, type SortOption } from "@/components/shop/filters/filter-layout";
import {
  activeFilterCount,
  useListFilters,
} from "@/components/shop/filters/use-list-filters";
import { IconArrowLeft, IconSearch } from "@/components/shop/icons";
import { CardGridSkeleton, ProductCard } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useShopCategories, useShopSearch, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * نتیجه جستجو.
 *
 * عبارت و **فیلترها** در آدرس‌اند و نه در state: نتیجه جستجو باید قابل اشتراک و
 * قابل بوکمارک باشد، و دکمه بازگشت مرورگر باید کار کند.
 *
 * فیلترها همان قالب مشترک فهرست‌هاست (`FilterLayout`): روی دسکتاپ ستون راست با
 * هیستوگرام قیمت، دسته‌ها با نوار نسبت، برندها و کلیدها؛ روی گوشی یک ردیف ساده
 * بالای نتیجه و برگهٔ پایین برای بقیه.
 *
 * یکسان‌سازی «ی/ي» و «ک/ك» و ارقام سمت سرور انجام می‌شود، پس همان
 * قاعده روی داده ذخیره‌شده هم اعمال است (SPEC بخش ۱۸).
 */
export default function SearchPage() {
  // `useSearchParams` مرز رندر سمت کلاینت می‌خواهد.
  return (
    <Suspense fallback={<CardGridSkeleton />}>
      <Results />
    </Suspense>
  );
}

const SORTS: SortOption[] = [
  { value: undefined, label: "مرتبط‌ترین" },
  { value: "price_asc", label: "ارزان‌ترین" },
  { value: "price_desc", label: "گران‌ترین" },
  { value: "name", label: "الفبا" },
];

const SORT_KEYS = SORTS.flatMap((one) => (one.value === undefined ? [] : [one.value]));

function Results() {
  const { filters, change, reset } = useListFilters(SORT_KEYS);
  const term = filters.q;

  const result = useShopSearch(filters);
  const items = result.data?.items ?? [];
  const total = Number(result.data?.meta.total ?? items.length);
  const hasFilters = activeFilterCount(filters) > 0;

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "فروشگاه", href: "/" }, { label: "جستجو" }]} />

      <header className="flex items-center gap-3">
        <span className="bg-brand-tint text-brand grid size-11 shrink-0 place-items-center rounded-2xl">
          <IconSearch />
        </span>

        <div className="min-w-0">
          <h1 className="truncate text-xl font-bold sm:text-2xl">
            {term === "" ? "جستجو" : `«${term}»`}
          </h1>
          {term !== "" && !result.isLoading && (
            <p className="text-ink-muted text-sm" data-numeric>
              {toPersianDigits(total)} کالا پیدا شد
            </p>
          )}
        </div>
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      {term === "" ? (
        <NothingYet />
      ) : (
        <FilterLayout
          facets={result.data?.facets}
          filters={filters}
          change={change}
          reset={reset}
          sorts={SORTS}
          total={total}
          config={{
            price: true,
            category: true,
            brand: true,
            toggles: ["in_stock", "discounted", "cheque"],
          }}
        >
          {result.isLoading ? (
            <CardGridSkeleton count={4} />
          ) : items.length === 0 ? (
            hasFilters ? (
              <Alert tone="info">
                با این فیلترها کالایی پیدا نشد.{" "}
                <button
                  type="button"
                  className="text-brand font-bold underline"
                  onClick={reset}
                >
                  پاک کردن فیلترها
                </button>
              </Alert>
            ) : (
              <NoResults term={term} />
            )
          ) : (
            <div
              className={cn(
                "space-y-5 transition-opacity duration-300",
                result.isPlaceholderData && "opacity-60",
              )}
            >
              <ResultGrid items={items} />
              <Pagination
                page={Number(result.data?.meta.page ?? 1)}
                lastPage={Number(result.data?.meta.last_page ?? 1)}
                total={total}
                noun="کالا"
                onChange={(page) => change({ page })}
              />
            </div>
          )}
        </FilterLayout>
      )}
    </div>
  );
}

/** شبکهٔ کالا در ستون باریک‌تر؛ هر کارت با کمی تأخیر وارد می‌شود. */
function ResultGrid({ items }: { items: ShopCard[] }) {
  return (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
      {items.map((item, index) => (
        <li
          key={`${item.type}-${item.id}`}
          className="animate-fade-up flex"
          style={{ animationDelay: `${Math.min(index, 11) * 35}ms` }}
        >
          <ProductCard item={item} />
        </li>
      ))}
    </ul>
  );
}

function NothingYet() {
  return (
    <div className="glass-card rounded-3xl p-8 text-center">
      <p className="text-ink-muted text-sm">
        عبارتی را در کادر بالای صفحه بنویسید، یا از دسته‌ها پیش بروید.
      </p>
      <Link
        href="/categories"
        className="text-brand mt-3 inline-flex items-center gap-1.5 text-sm font-medium hover:gap-2"
      >
        دیدن دسته‌ها
        <IconArrowLeft className="size-4" />
      </Link>
    </div>
  );
}

/**
 * نتیجه خالی.
 *
 * **پیشنهاد دسته‌ها جای «چیزی پیدا نشد» را می‌گیرد.** مشتری‌ای که نام
 * تجاری یک کالا را اشتباه نوشته، با یک جمله خالی از سایت بیرون می‌رود؛
 * با فهرست دسته‌ها دست‌کم یک راه دیگر دارد.
 */
function NoResults({ term }: { term: string }) {
  const categories = useShopCategories();
  const roots = (categories.data ?? [])
    .filter((one) => one.parent_id === null)
    .slice(0, 8);

  return (
    <div className="space-y-5">
      <Alert tone="info">
        کالایی با «{term}» پیدا نشد. نام کوتاه‌تری امتحان کنید — مثلاً فقط نام کالا بدون
        برند و مدل.
      </Alert>

      {roots.length > 0 && (
        <section className="space-y-3">
          <h2 className="text-sm font-bold">یا از این دسته‌ها شروع کنید</h2>

          <ul className="flex flex-wrap gap-2">
            {roots.map((one) => (
              <li key={one.id}>
                <Link
                  href={`/categories/${encodeURIComponent(one.slug)}`}
                  className="glass-card hover-lift block rounded-full px-4 py-2 text-sm"
                >
                  {one.name}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
