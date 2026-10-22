"use client";

import { useParams } from "next/navigation";
import { Suspense } from "react";

import { BrandMark } from "@/components/shop/brand-chip";
import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { FilterLayout, type SortOption } from "@/components/shop/filters/filter-layout";
import {
  activeFilterCount,
  useListFilters,
} from "@/components/shop/filters/use-list-filters";
import { CardGridSkeleton, ProductCard } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useShopBrandPage } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحهٔ یک برند: سربرگ با لوگو و کشور، و کالاهایش با همان فیلترهای جستجو
 * (دسته، قیمت، موجود، تخفیف، چک). فیلترها در آدرس‌اند تا صفحه قابل اشتراک باشد.
 */
export default function BrandPage() {
  // `useSearchParams` مرز رندر سمت کلاینت می‌خواهد.
  return (
    <Suspense fallback={<CardGridSkeleton />}>
      <BrandResults />
    </Suspense>
  );
}

const SORTS: SortOption[] = [
  { value: undefined, label: "تازه‌ترین" },
  { value: "price_asc", label: "ارزان‌ترین" },
  { value: "price_desc", label: "گران‌ترین" },
  { value: "name", label: "الفبا" },
];

const SORT_KEYS = SORTS.flatMap((one) => (one.value === undefined ? [] : [one.value]));

function BrandResults() {
  const params = useParams<{ slug: string }>();
  const slug = decodeURIComponent(params.slug);
  const { filters, change, reset } = useListFilters(SORT_KEYS);

  const result = useShopBrandPage(slug, filters);
  const brand = result.data?.brand;
  const items = result.data?.items ?? [];
  const total = Number(result.data?.meta.total ?? items.length);

  if (result.isError) {
    return <Alert tone="error">{errorMessage(result.error)}</Alert>;
  }

  return (
    <div className="space-y-6">
      <Breadcrumbs
        trail={[
          { label: "فروشگاه", href: "/" },
          { label: "برندها", href: "/brands" },
          { label: brand?.name ?? "…" },
        ]}
      />

      <header className="glass-card flex items-center gap-4 rounded-3xl p-4 sm:p-5">
        {brand === undefined ? (
          <span className="skeleton size-20 rounded-3xl" />
        ) : (
          <BrandMark brand={brand} size="lg" />
        )}

        <div className="min-w-0 flex-1">
          <h1 className="truncate text-xl font-bold sm:text-2xl">{brand?.name ?? " "}</h1>
          <p className="text-ink-muted mt-0.5 flex flex-wrap gap-x-3 text-sm">
            {brand?.name_en != null && <span dir="ltr">{brand.name_en}</span>}
            {brand?.country != null && <span>ساخت {brand.country}</span>}
            {!result.isLoading && <span data-numeric>{toPersianDigits(total)} کالا</span>}
          </p>
          {brand?.description != null && (
            <p className="text-ink-muted mt-2 line-clamp-2 text-xs leading-6">
              {brand.description}
            </p>
          )}
        </div>
      </header>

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
          brand: false,
          toggles: ["in_stock", "discounted", "cheque"],
        }}
      >
        {result.isLoading ? (
          <CardGridSkeleton count={4} />
        ) : items.length === 0 ? (
          <Alert tone="info">
            {activeFilterCount(filters) > 0 ? (
              <>
                با این فیلترها کالایی پیدا نشد.{" "}
                <button
                  type="button"
                  className="text-brand font-bold underline"
                  onClick={reset}
                >
                  پاک کردن فیلترها
                </button>
              </>
            ) : (
              "فعلاً کالایی از این برند موجود نیست."
            )}
          </Alert>
        ) : (
          <div
            className={cn(
              "space-y-5 transition-opacity duration-300",
              result.isPlaceholderData && "opacity-60",
            )}
          >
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
    </div>
  );
}
