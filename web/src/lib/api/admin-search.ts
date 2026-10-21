/**
 * جستجوی سراسری پنل (Ctrl+K): سفارش، مشتری و کالا در یک درخواست.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/GlobalSearchController.php
 */

import { keepPreviousData, useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export interface AdminSearchItem {
  id: number;
  title: string;
  subtitle: string;
  href: string;
}

export interface AdminSearchGroup {
  key: "orders" | "customers" | "products";
  label: string;
  items: AdminSearchItem[];
}

export function useAdminSearch(term: string) {
  const clean = term.trim();

  return useQuery({
    queryKey: ["admin", "search", clean],
    enabled: clean.length >= 2,
    placeholderData: keepPreviousData,
    staleTime: 15_000,
    queryFn: async ({ signal }) =>
      (
        await api.get<{ groups: AdminSearchGroup[] }>("/admin/search", {
          query: { q: clean },
          signal,
        })
      ).data.groups,
  });
}
