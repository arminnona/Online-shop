"use client";

import { Suspense } from "react";

import { FilterLayout } from "@/components/shop/filters/filter-layout";
import { useListFilters } from "@/components/shop/filters/use-list-filters";
import { PriceListTable } from "@/components/shop/price-list-table";
import { usePriceList } from "@/lib/api/shop";

/**
 * لیست قیمت با فیلتر: جستجو، دسته، برند، موجودی، چکی و حداقل مدت چک.
 *
 * **قیمت فیلتر نمی‌شود:** این فهرست همهٔ کالاهاست و قیمت فقط برای ردیف‌های
 * همان صفحه حساب می‌شود (`PriceListService`)، پس پخش قیمت همه در دست نیست؛
 * نمودار قیمت بی‌پایه یعنی عددی که با جدول نمی‌خواند.
 */
export function PriceListView() {
  return (
    <Suspense fallback={<div className="skeleton h-96 rounded-3xl" />}>
      <Filtered />
    </Suspense>
  );
}

const NO_SORTS: string[] = [];

function Filtered() {
  const { filters, change, reset } = useListFilters(NO_SORTS);
  const list = usePriceList({ filters, perPage: 50 });

  return (
    <FilterLayout
      facets={list.data?.facets}
      filters={filters}
      change={change}
      reset={reset}
      total={Number(list.data?.meta.total ?? 0)}
      config={{
        category: true,
        brand: true,
        days: true,
        toggles: ["in_stock", "cheque"],
      }}
    >
      <PriceListTable
        filters={filters}
        perPage={50}
        onPage={(page) => change({ page })}
      />
    </FilterLayout>
  );
}
