/**
 * دفتر مالکیت و تسویه شرکا — فاز ۲.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/OwnershipController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/SettlementController.php
 * @see docs/SPEC.md بخش ۱۱ و ۱۸
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";
import { orderKeys } from "@/lib/api/orders";

/* ─── تسویه و مانده ──────────────────────────────────────────────────── */

export interface OwnerBalance {
  owner_id: number;
  owner_name: string;
  type: "core" | "regular";
  is_active: boolean;
  earned_rial: number;
  settled_rial: number;
  balance_rial: number;
  /** سود سفارش‌های کامل‌پرداخت‌شده که هنوز چک پاس‌نشده دارند؛ جزء مانده نیست. */
  pending_rial: number;
}

export interface Settlement {
  id: number;
  created_at: string;
  amount_rial: number;
  method: string | null;
  reference: string | null;
  reason: string | null;
}

export const ledgerKeys = {
  balances: ["ledger", "balances"] as const,
  settlements: (ownerId: number) => ["ledger", "settlements", ownerId] as const,
  transfers: (filters: Record<string, unknown>) =>
    ["ledger", "transfers", filters] as const,
  allocations: (lineId: number) => ["ledger", "allocations", lineId] as const,
};

export function useOwnerBalances() {
  return useQuery({
    queryKey: ledgerKeys.balances,
    queryFn: async () => (await api.get<OwnerBalance[]>("/admin/settlements")).data,
  });
}

export function useOwnerSettlements(ownerId: number | null) {
  return useQuery({
    queryKey: ledgerKeys.settlements(ownerId ?? 0),
    enabled: ownerId !== null,
    queryFn: async () =>
      (
        await api.get<{
          owner: { id: number; name: string };
          balance: {
            earned_rial: number;
            settled_rial: number;
            balance_rial: number;
            pending_rial: number;
          };
          settlements: Settlement[];
        }>(`/admin/settlements/${ownerId}`)
      ).data,
  });
}

export function useRecordSettlement() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      ownerId,
      amount_rial,
      method,
      reference,
      reason,
    }: {
      ownerId: number;
      amount_rial: number;
      method?: string;
      reference?: string;
      reason?: string;
    }) =>
      (
        await api.post<{ settlement_id: number }>(`/admin/settlements/${ownerId}`, {
          amount_rial,
          method,
          reference,
          reason,
        })
      ).data,
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: ledgerKeys.balances });
      void queryClient.invalidateQueries({
        queryKey: ledgerKeys.settlements(variables.ownerId),
      });
    },
  });
}

/* ─── انتقال مالکیت مستقیم ───────────────────────────────────────────── */

export interface OwnershipTransfer {
  id: number;
  created_at: string;
  product_id: number;
  product_name: string;
  from_owner_id: number;
  from_owner_name: string;
  to_owner_id: number;
  to_owner_name: string;
  qty: number;
  unit_price_rial: number;
  reason: string;
}

export function useOwnershipTransfers(filters: {
  productId?: number;
  ownerId?: number;
  page?: number;
}) {
  return useQuery({
    queryKey: ledgerKeys.transfers(filters),
    queryFn: async () => {
      const result = await api.get<OwnershipTransfer[]>("/admin/ownership/transfers", {
        query: {
          product_id: filters.productId,
          owner_id: filters.ownerId,
          page: filters.page,
        },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useCreateOwnershipTransfer() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: {
      from_stock_lot_id: number;
      to_owner_id: number;
      qty: number;
      unit_price_rial: number;
      reason: string;
    }) =>
      (await api.post<{ transfer_id: number }>("/admin/ownership/transfers", input)).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["ledger", "transfers"] });
      void queryClient.invalidateQueries({ queryKey: ["inventory"] });
    },
  });
}

/* ─── جابجایی دستی تخصیص یک ردیف سفارش ───────────────────────────────── */

export interface OrderAllocationRow {
  id: number;
  owner_id: number;
  owner_name: string;
  stock_lot_id: number;
  qty: number;
  unit_cost_rial: number;
  net_share_rial: number;
  profit_rial: number;
  commission_rial: number;
  owner_profit_rial: number;
}

export function useLineAllocations(lineId: number | null) {
  return useQuery({
    queryKey: ledgerKeys.allocations(lineId ?? 0),
    enabled: lineId !== null,
    queryFn: async () =>
      (
        await api.get<{
          order_line: {
            id: number;
            item_name: string;
            qty: number;
            returned_qty: number;
          };
          allocations: OrderAllocationRow[];
        }>(`/admin/ownership/lines/${lineId}/allocations`)
      ).data,
  });
}

export function useReassignAllocation() {
  const queryClient = useQueryClient();

  return useMutation({
    // `lineId` فقط برای باطل کردن کش در onSuccess است و به سرور نمی‌رود.
    mutationFn: async (variables: {
      allocationId: number;
      lineId: number;
      to_stock_lot_id: number;
      qty: number;
      reason: string;
    }) =>
      (
        await api.post<{ reassignment_id: number }>(
          `/admin/ownership/allocations/${variables.allocationId}/reassign`,
          {
            to_stock_lot_id: variables.to_stock_lot_id,
            qty: variables.qty,
            reason: variables.reason,
          },
        )
      ).data,
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({
        queryKey: ledgerKeys.allocations(variables.lineId),
      });
      void queryClient.invalidateQueries({ queryKey: ["orders"] });
      void queryClient.invalidateQueries({ queryKey: ["inventory"] });
    },
  });
}

/* ─── مرجوعی ──────────────────────────────────────────────────────────── */

export function useReturnOrderLine() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      orderId,
      lineId,
      qty,
      reason,
    }: {
      orderId: number;
      lineId: number;
      qty: number;
      reason: string;
    }) =>
      (
        await api.post<{ return_id: number; returned_qty: number }>(
          `/admin/orders/${orderId}/lines/${lineId}/return`,
          { qty, reason },
        )
      ).data,
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({
        queryKey: orderKeys.detail(variables.orderId),
      });
      void queryClient.invalidateQueries({
        queryKey: ledgerKeys.allocations(variables.lineId),
      });
      void queryClient.invalidateQueries({ queryKey: ["inventory"] });
    },
  });
}
