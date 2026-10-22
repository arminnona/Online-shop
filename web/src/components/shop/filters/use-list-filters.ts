"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useMemo } from "react";

import type { ListFilters } from "@/lib/api/shop";

/**
 * فیلترهای فهرست **در آدرس**، نه در state.
 *
 * نتیجهٔ فیلترشده باید قابل اشتراک و بوکمارک باشد و دکمهٔ بازگشت مرورگر
 * فیلتر قبلی را برگرداند. قیمت در آدرس به **تومان** است (خواناتر)، در
 * `ListFilters` و API به ریال.
 *
 * هر تغییری جز صفحه، به صفحهٔ اول برمی‌گرداند: صفحهٔ ۵ِ نتیجهٔ قبلی برای
 * فیلتر تازه معنا ندارد.
 */
export function useListFilters(sorts: readonly string[]) {
  const params = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();

  const filters = useMemo(() => readFilters(params, sorts), [params, sorts]);

  const change = useCallback(
    (patch: Partial<ListFilters>) => {
      const next = { ...filters, ...patch };
      if (!("page" in patch)) next.page = 1;

      const written = writeFilters(next);
      // پارامترهایی که مال این فیلترها نیستند (مثل `attr[...]` مشخصه‌های دسته) می‌مانند.
      for (const [key, value] of params.entries()) {
        if (key.startsWith("attr[")) written.append(key, value);
      }
      const query = written.toString();
      router.replace(query === "" ? pathname : `${pathname}?${query}`, { scroll: false });
    },
    [filters, params, pathname, router],
  );

  const reset = useCallback(
    () =>
      change({
        category: undefined,
        brands: [],
        inStock: false,
        discounted: false,
        cheque: false,
        minRial: undefined,
        maxRial: undefined,
        minDays: undefined,
      }),
    [change],
  );

  return { filters, change, reset };
}

/** تعداد فیلترهای فعال (بی‌حساب عبارت جستجو، مرتب‌سازی و صفحه). */
export function activeFilterCount(filters: ListFilters): number {
  return (
    (filters.category ? 1 : 0) +
    filters.brands.length +
    (filters.inStock ? 1 : 0) +
    (filters.discounted ? 1 : 0) +
    (filters.cheque ? 1 : 0) +
    (filters.minRial !== undefined || filters.maxRial !== undefined ? 1 : 0) +
    (filters.minDays ? 1 : 0)
  );
}

function readFilters(params: URLSearchParams, sorts: readonly string[]): ListFilters {
  const toman = (key: string) => {
    const value = Number((params.get(key) ?? "").replace(/\D/g, ""));
    return value > 0 ? value * 10 : undefined;
  };
  const sort = params.get("sort");
  const days = Number(params.get("days") ?? 0);

  return {
    q: params.get("q") ?? "",
    category: params.get("category") || undefined,
    brands: (params.get("brands") ?? "")
      .split(",")
      .map((one) => one.trim())
      .filter(Boolean),
    inStock: params.get("in_stock") === "1",
    discounted: params.get("discounted") === "1",
    cheque: params.get("cheque") === "1",
    minRial: toman("min"),
    maxRial: toman("max"),
    minDays: days > 0 ? days : undefined,
    sort: sort !== null && sorts.includes(sort) ? sort : undefined,
    page: Math.max(1, Number(params.get("page") ?? 1) || 1),
  };
}

function writeFilters(filters: ListFilters): URLSearchParams {
  const next = new URLSearchParams();
  const set = (key: string, value: string | number | undefined | false) => {
    if (value !== undefined && value !== false && value !== "")
      next.set(key, String(value));
  };

  set("q", filters.q.trim());
  set("category", filters.category);
  set("brands", filters.brands.join(","));
  set("in_stock", filters.inStock && "1");
  set("discounted", filters.discounted && "1");
  set("cheque", filters.cheque && "1");
  set(
    "min",
    filters.minRial === undefined ? undefined : Math.round(filters.minRial / 10),
  );
  set(
    "max",
    filters.maxRial === undefined ? undefined : Math.round(filters.maxRial / 10),
  );
  set("days", filters.minDays);
  set("sort", filters.sort);
  set("page", filters.page > 1 ? filters.page : undefined);

  return next;
}
