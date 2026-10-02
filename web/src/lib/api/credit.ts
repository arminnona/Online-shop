/**
 * اعتبار دستی در پنل ادمین.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/CreditController.php
 * @see docs/ACCOUNTING.md بخش ۶
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export interface CreditCustomerOption {
  id: number;
  name: string;
  mobile: string;
  group_name: string;
  available_rial: number;
}

export interface ManualCreditRow {
  id: number;
  customer_id: number;
  customer_name: string;
  amount_rial: number;
  reason: string;
  expires_at: string | null;
  created_at: string;
}

export interface GrantCreditResult {
  entry: { id: number; amount_rial: number };
  /** تقسیم هزینه بین شرکای اصلی، همان لحظه. */
  charges: { owner_id: number; amount_rial: number }[];
}

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const creditKeys = {
  all: ["admin-credit"] as const,
  list: (page: number) => ["admin-credit", "list", page] as const,
  customers: (q: string) => ["admin-credit", "customers", q] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useCreditGrants(page: number) {
  return useQuery({
    queryKey: creditKeys.list(page),
    queryFn: async () => {
      const result = await api.get<ManualCreditRow[]>("/admin/credit", {
        query: { page },
      });
      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

/**
 * جستجوی مشتری برای فرم اعتبار دستی.
 *
 * کمتر از دو حرف درخواستی نمی‌زند — همان قاعده انتخاب کالا.
 */
export function useCreditCustomerSearch(term: string) {
  return useQuery({
    queryKey: creditKeys.customers(term),
    enabled: term.trim().length >= 2,
    queryFn: async () =>
      (
        await api.get<{ customers: CreditCustomerOption[] }>("/admin/credit/customers", {
          query: { q: term },
        })
      ).data.customers,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

export function useGrantCredit() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: {
      customerId: number;
      amountRial: number;
      reason: string;
      expiresAt?: string;
    }) =>
      (
        await api.post<GrantCreditResult>("/admin/credit/grant", {
          customer_id: input.customerId,
          amount_rial: input.amountRial,
          reason: input.reason,
          expires_at: input.expiresAt,
        })
      ).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: creditKeys.all });
    },
  });
}
