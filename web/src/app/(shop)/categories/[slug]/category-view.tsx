"use client";

import { notFound, usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import {
  FilterLayout,
  type FilterChip,
  type SortOption,
} from "@/components/shop/filters/filter-layout";
import { OptionDropdown, Section } from "@/components/shop/filters/filter-panel";
import {
  activeFilterCount,
  useListFilters,
} from "@/components/shop/filters/use-list-filters";
import { IconGrid } from "@/components/shop/icons";
import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { ApiError, errorMessage } from "@/lib/api/errors";
import {
  SORT_LABELS,
  useCategoryPage,
  type CategoryPageData,
  type ShopFilter,
  type SortKey,
} from "@/lib/api/shop";

/**
 * فهرست یک دسته — با **همان چیدمان فیلتر همهٔ فهرست‌ها** (`FilterLayout`):
 * ستون فیلتر کنار نتیجه روی دسکتاپ، ردیف فیلتر و برگهٔ پایین روی گوشی، چیپ‌های
 * فیلتر فعال و مرتب‌سازی.
 *
 * فیلترهای مشترک (قیمت، برند، موجود، تخفیف، چک) از فست‌های سرورند، و
 * **مشخصه‌های قابل فیلتر دسته** زیرشان، هرکدام یک فهرست بازوبسته‌شو مثل برند.
 * گزینه‌های مشخصه از سرور می‌آیند، نه از کالاهای همین صفحه.
 *
 * همه‌چیز در **آدرس** است (`?brands=&in_stock=&sort=&page=&attr[key]=`)؛ پس
 * لینک قابل اشتراک است و با عوض شدن دسته (key = slug) از نو شروع می‌شود. هر
 * تغییری جز صفحه، به صفحهٔ اول برمی‌گرداند.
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
  const { filters, change, reset } = useListFilters(SORT_KEYS);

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

  const sort = (filters.sort as SortKey | undefined) ?? "newest";
  const page = filters.page;
  const attrCount = Object.keys(attr).length;
  const isDefault =
    attrCount === 0 &&
    activeFilterCount(filters) === 0 &&
    sort === "newest" &&
    page === 1;

  const result = useCategoryPage(
    slug,
    { attr, page, sort, list: filters },
    isDefault ? initialData : undefined,
  );

  // با عوض شدن صفحه، بالای فهرست نشان داده شود.
  useEffect(() => {
    window.scrollTo({ top: 0 });
  }, [page]);

  if (result.error instanceof ApiError && result.error.status === 404) {
    notFound();
  }

  // مشخصه در آدرس؛ بقیهٔ فیلترها دست نمی‌خورند و صفحه به ۱ برمی‌گردد.
  const setAttr = (key: string, value: string | null) => {
    const params = new URLSearchParams(search.toString());
    if (value === null) params.delete(`attr[${key}]`);
    else params.set(`attr[${key}]`, value);
    params.delete("page");
    const qs = params.toString();
    router.replace(qs === "" ? pathname : `${pathname}?${qs}`, { scroll: false });
  };

  // «پاک کردن همه»: فیلترهای مشترک و مشخصه‌ها با هم؛ مرتب‌سازی می‌ماند.
  const resetAll = () => {
    if (attrCount === 0) {
      reset();
      return;
    }
    router.replace(sort === "newest" ? pathname : `${pathname}?sort=${sort}`, {
      scroll: false,
    });
  };

  const category = result.data?.category;
  const attributeFilters = (result.data?.filters ?? []).filter(
    (one) => one.options !== null && one.options.length > 0,
  );
  const items = result.data?.items ?? [];
  const sorts: SortOption[] = (result.data?.sorts ?? ["newest", "name"]).map((key) => ({
    value: key === "newest" ? undefined : key,
    label: SORT_LABELS[key],
  }));
  const total = Number(result.data?.meta.total ?? items.length);
  const hasFilters = activeFilterCount(filters) + attrCount > 0;

  const attrChips: FilterChip[] = Object.entries(attr).map(([key, value]) => {
    const filter = attributeFilters.find((one) => one.key === key);
    return {
      key: `attr-${key}`,
      label: `${filter?.name ?? key}: ${value}`,
      clear: () => setAttr(key, null),
    };
  });

  return (
    <div className="space-y-6">
      <Breadcrumbs
        trail={[
          { label: "فروشگاه", href: "/" },
          { label: "دسته‌ها", href: "/categories" },
          { label: category?.name ?? "…" },
        ]}
      />

      <header className="flex items-center gap-3">
        <span className="bg-brand-tint text-brand grid size-11 shrink-0 place-items-center rounded-2xl">
          <IconGrid />
        </span>
        <div className="min-w-0">
          <h1 className="truncate text-xl font-bold sm:text-2xl">
            {category?.name ?? "…"}
          </h1>
          {category?.description !== null && category?.description !== undefined && (
            <p className="text-ink-muted max-w-2xl text-sm leading-7">
              {category.description}
            </p>
          )}
        </div>
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      <FilterLayout
        facets={result.data?.facets}
        filters={filters}
        change={change}
        reset={resetAll}
        sorts={sorts}
        total={total}
        config={{
          price: true,
          brand: true,
          days: true,
          toggles: ["in_stock", "discounted", "cheque"],
        }}
        extra={
          attributeFilters.length > 0 ? (
            <AttributeSections
              filters={attributeFilters}
              chosen={attr}
              onPick={setAttr}
            />
          ) : undefined
        }
        extraActive={attrCount}
        extraChips={attrChips}
      >
        {result.isLoading ? (
          <CardGridSkeleton count={8} />
        ) : items.length === 0 ? (
          <Alert tone="info">
            {hasFilters ? (
              <>
                با این فیلترها کالایی پیدا نشد.{" "}
                <button
                  type="button"
                  className="text-brand font-bold underline"
                  onClick={resetAll}
                >
                  پاک کردن فیلترها
                </button>
              </>
            ) : (
              "این دسته هنوز کالایی ندارد."
            )}
          </Alert>
        ) : (
          <div className="space-y-5">
            <CardGrid items={items} />
            <Pagination
              page={Number(result.data?.meta.page ?? 1)}
              lastPage={Number(result.data?.meta.last_page ?? 1)}
              total={total}
              noun="کالا"
              onChange={(next) => change({ page: next })}
            />
          </div>
        )}
      </FilterLayout>
    </div>
  );
}

/** هر مشخصهٔ قابل فیلتر یک بخش، با همان فهرست بازوبسته‌شوی برند (تک‌انتخابی). */
function AttributeSections({
  filters,
  chosen,
  onPick,
}: {
  filters: ShopFilter[];
  chosen: Record<string, string>;
  onPick: (key: string, value: string | null) => void;
}) {
  return (
    <>
      {filters.map((filter) => (
        <Section
          key={filter.key}
          icon={<IconGrid />}
          title={
            filter.unit_label === null
              ? filter.name
              : `${filter.name} (${filter.unit_label})`
          }
          onClear={
            chosen[filter.key] !== undefined ? () => onPick(filter.key, null) : undefined
          }
        >
          <OptionDropdown
            multiple={false}
            options={(filter.options ?? []).map((option) => ({
              value: option,
              label: option,
            }))}
            value={chosen[filter.key] === undefined ? [] : [chosen[filter.key]]}
            onChange={(next) => onPick(filter.key, next[0] ?? null)}
            allLabel="همه"
          />
        </Section>
      ))}
    </>
  );
}
