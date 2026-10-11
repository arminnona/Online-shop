/**
 * سطح مشتری، امتیاز و سقف چک — پنل ادمین.
 *
 * @see docs/LOYALTY_PLAN.md
 * @see api/app/Http/Controllers/Api/V1/Admin/LoyaltyLevelController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/CustomerLoyaltyController.php
 */

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api } from "@/lib/api/client";

/* ─── سطح‌ها ──────────────────────────────────────────────────────────── */

export interface LoyaltyLevel {
  id: number;
  name: string;
  min_points: number;
  /** ریال؛ صفر یعنی بدون چک. */
  cheque_limit_rial: number;
  sort: number;
  is_base: boolean;
  /** فقط در فهرست و ویرایش می‌آید. */
  customers_count?: number;
}

export interface LoyaltyLevelInput {
  name: string;
  min_points: number;
  cheque_limit_rial: number;
  sort?: number;
}

export function useLoyaltyLevels() {
  return useQuery({
    queryKey: ["loyalty", "levels"],
    queryFn: async () => (await api.get<LoyaltyLevel[]>("/admin/loyalty/levels")).data,
  });
}

export function useSaveLoyaltyLevel() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, input }: { id: number | null; input: LoyaltyLevelInput }) =>
      (
        await (id === null
          ? api.post<LoyaltyLevel>("/admin/loyalty/levels", input)
          : api.put<LoyaltyLevel>(`/admin/loyalty/levels/${id}`, input))
      ).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["loyalty", "levels"] });
    },
  });
}

export function useDeleteLoyaltyLevel() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/admin/loyalty/levels/${id}`);
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["loyalty", "levels"] });
    },
  });
}

/* ─── امتیاز و سطح یک مشتری ───────────────────────────────────────────── */

export type PointsEntryType =
  "purchase" | "return" | "penalty" | "penalty_reversal" | "manual";

/** برچسب فارسی نوع ردیف؛ اگر سرور نوع تازه‌ای بفرستد، `type_label` خودش نشان داده می‌شود. */
export const POINTS_TYPE_LABELS: Record<string, string> = {
  purchase: "خرید",
  return: "مرجوعی",
  penalty: "جریمه",
  penalty_reversal: "برگشت جریمه",
  manual: "دستی",
};

export interface PointsEntry {
  id: number;
  points: number;
  type: string;
  type_label: string;
  order_id: number | null;
  payment_id: number | null;
  reason: string | null;
  user_name: string | null;
  created_at: string;
}

/** خلاصه‌ای که هم در فهرست امتیاز (meta) و هم بعد از تغییر می‌آید. */
export interface CustomerLoyaltySummary {
  balance: number;
  level: LoyaltyLevel | null;
  level_locked: boolean;
  cheque_limit_override_rial: number | null;
  effective_cheque_limit_rial: number;
}

export function useCustomerPoints(customerId: number, page: number) {
  return useQuery({
    queryKey: ["customers", "points", customerId, page],
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<PointsEntry[]>(
        `/admin/customers/${customerId}/points`,
        {
          query: { page },
        },
      );
      const meta = result.meta;

      return {
        entries: result.data,
        lastPage: meta?.last_page ?? 1,
        total: meta?.total ?? result.data.length,
        summary: {
          balance: Number(meta?.balance ?? 0),
          level: (meta?.level ?? null) as LoyaltyLevel | null,
          level_locked: meta?.level_locked === true,
          cheque_limit_override_rial: (meta?.cheque_limit_override_rial ?? null) as
            number | null,
          effective_cheque_limit_rial: Number(meta?.effective_cheque_limit_rial ?? 0),
        } satisfies CustomerLoyaltySummary,
      };
    },
  });
}

function useInvalidateCustomerLoyalty() {
  const queryClient = useQueryClient();

  return (customerId: number) => {
    void queryClient.invalidateQueries({ queryKey: ["customers", "points", customerId] });
    void queryClient.invalidateQueries({ queryKey: ["customers", "detail", customerId] });
    void queryClient.invalidateQueries({ queryKey: ["customers", "list"] });
  };
}

export function useAdjustPoints() {
  const invalidate = useInvalidateCustomerLoyalty();

  return useMutation({
    mutationFn: async ({
      customerId,
      points,
      reason,
    }: {
      customerId: number;
      points: number;
      reason: string;
    }) =>
      (await api.post(`/admin/customers/${customerId}/points`, { points, reason })).data,
    onSuccess: (_data, variables) => invalidate(variables.customerId),
  });
}

export interface CustomerLoyaltyInput {
  level_id?: number;
  level_locked?: boolean;
  /** ریال؛ null یعنی بدون override. */
  cheque_limit_override_rial?: number | null;
}

export function useSetCustomerLoyalty() {
  const invalidate = useInvalidateCustomerLoyalty();

  return useMutation({
    mutationFn: async ({
      customerId,
      input,
    }: {
      customerId: number;
      input: CustomerLoyaltyInput;
    }) =>
      (
        await api.put<CustomerLoyaltySummary>(
          `/admin/customers/${customerId}/loyalty`,
          input,
        )
      ).data,
    onSuccess: (_data, variables) => invalidate(variables.customerId),
  });
}
