/**
 * اعتبار مشتری‌ها در پنل ادمین.
 *
 * اعتبار دستی حذف شده — فقط اعتبار خرید می‌ماند که به یک ردیف سفارش
 * و در نتیجه یک مالک مشخص وصل است؛ وقتی منقضی و بی‌مصرف بماند، سودش
 * به حساب همان مالک می‌نشیند (`CreditExpiry`). این فایل فقط نمایش
 * می‌دهد: جستجوی مشتری و دفتر کامل اعتبارش.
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

export interface CreditHolderRow {
  customer_id: number;
  name: string;
  mobile: string;
  group_name: string;
  available_rial: number;
  nearest_expiry_at: string | null;
}

export interface CreditLedgerEntry {
  id: number;
  source: "purchase" | "spend" | "expire";
  source_label: string;
  status: "pending" | "available" | "reversed" | "expired";
  status_label: string;
  amount_rial: number;
  order_id: number | null;
  order_number: string | null;
  reason: string | null;
  expires_at: string | null;
  created_at: string;
}

export interface CreditLedger {
  customer: {
    id: number;
    name: string;
    mobile: string;
    group_name: string;
    credit_rate_bp: number;
  };
  balance: {
    pending_rial: number;
    available_rial: number;
  };
  entries: CreditLedgerEntry[];
}

/* ─── خواندن ─────────────────────────────────────────────────────────── */

/** همه مشتری‌هایی که الان مانده قابل‌خرج دارند — زودترین انقضا اول. */
export function useCreditHolders(page: number) {
  return useQuery({
    queryKey: ["admin-credit", "holders", page],
    queryFn: async () => {
      const result = await api.get<CreditHolderRow[]>("/admin/credit", {
        query: { page },
      });
      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

/**
 * جستجوی مشتری — همان قاعده انتخاب کالا، کمتر از دو حرف درخواستی نمی‌زند.
 */
export function useCreditCustomerSearch(term: string) {
  return useQuery({
    queryKey: ["admin-credit", "customers", term],
    enabled: term.trim().length >= 2,
    queryFn: async () =>
      (
        await api.get<{ customers: CreditCustomerOption[] }>("/admin/credit/customers", {
          query: { q: term },
        })
      ).data.customers,
  });
}

export function useCreditLedger(customerId: number | null) {
  return useQuery({
    queryKey: ["admin-credit", "ledger", customerId ?? 0],
    enabled: customerId !== null,
    queryFn: async () =>
      (await api.get<CreditLedger>(`/admin/customers/${customerId}/credit`)).data,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/** درصد اعتبار پیش‌فرض گروه را روی همه اعضای فعلی‌اش می‌نشاند. */
export function useApplyGroupCreditDefault() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (groupId: number) =>
      (
        await api.post<{ updated: number }>(
          `/admin/customer-groups/${groupId}/apply-credit-default`,
        )
      ).data.updated,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["customers", "list"] });
    },
  });
}
