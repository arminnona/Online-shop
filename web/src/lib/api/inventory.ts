/**
 * نوع‌ها و hookهای انبار: شرکا، رسید ورود، موجودی و حرکت‌ها.
 *
 * مبالغ همه ریال و عدد صحیح‌اند؛ تبدیل به تومان فقط در لحظه نمایش.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/StockController.php — docs/SPEC.md بخش ۹
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export type OwnerType = "core" | "regular";

export interface Owner {
  id: number;
  name: string;
  type: OwnerType;
  type_label: string;

  /** درصدها به صدم درصد: ۱۲٪ یعنی ۱۲۰۰. */
  commission_rate_bp: number;
  core_share_bp: number;

  is_active: boolean;
  sort: number;
  /** موبایل حساب ورود به پنل شریک؛ null یعنی ندارد. */
  account_mobile: string | null;
  account_has_password: boolean;
}

export interface OwnerInput {
  name: string;
  type: OwnerType;
  commission_rate_percent?: number | null;
  core_share_percent?: number | null;
  is_active?: boolean;
  /** خالی یعنی جدا کردن حساب. */
  account_mobile?: string;
  /** خالی یعنی رمز فعلی دست نخورد. */
  account_password?: string;
}

export interface StockRow {
  product_id: number;
  name: string;
  unit_symbol: string | null;
  on_hand: number;
  reserved: number;
  reserved_for_packages: number;

  /** آزاد برای **فروش تکی**: رزرو و کنارگذاشته‌شده برای پکیج کم شده‌اند. */
  free: number;

  low_stock_threshold: number;
  is_low: boolean;
  value_rial: number;
}

export interface StockLot {
  id: number;
  owner_id: number;
  owner_name: string;
  unit_cost_rial: number;
  qty_on_hand: number;
  qty_reserved: number;
  free: number;
  batch_no: string | null;
  expires_at: string | null;
}

export interface StockMovement {
  id: number;
  created_at: string;
  type: string;
  type_label: string;
  product_id: number;
  product_name: string;
  owner_name: string;
  stock_lot_id: number;
  qty: number;
  unit_cost_rial: number;
  reason: string | null;
}

export interface ReceiptRow {
  id: number;
  received_at: string;
  note: string | null;
  created_by_name: string | null;
  line_count: number;
  total_qty: number;
  total_cost_rial: number;
}

export interface ReceiptInput {
  note: string | null;
  lines: {
    product_id: number;
    owner_id: number;
    qty: string;
    unit_cost_rial: number;
    batch_no: string | null;
    expires_at: string | null;
  }[];
}

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const inventoryKeys = {
  all: ["inventory"] as const,
  owners: ["inventory", "owners"] as const,
  stock: (filters: { search?: string; lowStock?: boolean; page?: number }) =>
    ["inventory", "stock", filters] as const,
  lots: (productId: number) => ["inventory", "lots", productId] as const,
  movements: (filters: { productId?: number; type?: string; page?: number }) =>
    ["inventory", "movements", filters] as const,
  receipts: (page: number) => ["inventory", "receipts", page] as const,
  receiptOptions: ["inventory", "receipt-options"] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useOwners(enabled = true) {
  return useQuery({
    queryKey: inventoryKeys.owners,
    enabled,
    queryFn: async () => {
      const result = await api.get<Owner[]>("/admin/owners");

      return {
        owners: result.data,
        // جمع درصد سهم شرکای اصلی؛ پنل با آن هشدار می‌دهد.
        coreShareTotalBp: Number(result.meta?.core_share_total_bp ?? 0),
        coreShareBalanced: result.meta?.core_share_balanced === true,
      };
    },
  });
}

export function useStock(
  filters: {
    search?: string;
    lowStock?: boolean;
    page?: number;
  },
  enabled = true,
) {
  return useQuery({
    enabled,
    queryKey: inventoryKeys.stock(filters),
    queryFn: async () => {
      const result = await api.get<StockRow[]>("/admin/stock", {
        query: {
          q: filters.search,
          low_stock: filters.lowStock === true ? 1 : undefined,
          page: filters.page,
        },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useStockLots(productId: number | null, enabled = true) {
  return useQuery({
    queryKey: inventoryKeys.lots(productId ?? 0),
    enabled: enabled && productId !== null,
    queryFn: async () =>
      (
        await api.get<{
          product: { id: number; name: string; unit_symbol: string | null };
          lots: StockLot[];
        }>(`/admin/stock/products/${productId}/lots`)
      ).data,
  });
}

export function useStockMovements(filters: {
  productId?: number;
  type?: string;
  page?: number;
}) {
  return useQuery({
    queryKey: inventoryKeys.movements(filters),
    queryFn: async () => {
      const result = await api.get<StockMovement[]>("/admin/stock/movements", {
        query: {
          product_id: filters.productId,
          type: filters.type,
          page: filters.page,
        },
      });

      return {
        rows: result.data,
        meta: result.meta ?? ({} as ApiMeta),
        types: (result.meta?.types ?? []) as { value: string; label: string }[],
      };
    },
  });
}

export function useReceipts(page: number) {
  return useQuery({
    queryKey: inventoryKeys.receipts(page),
    queryFn: async () => {
      const result = await api.get<ReceiptRow[]>("/admin/receipts", {
        query: { page },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useReceiptOptions() {
  return useQuery({
    queryKey: inventoryKeys.receiptOptions,
    queryFn: async () =>
      (
        await api.get<{ owners: { id: number; name: string; type_label: string }[] }>(
          "/admin/receipts/form-options",
        )
      ).data,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/**
 * هر نوشتنی **کل** شاخه انبار را باطل می‌کند.
 *
 * یک رسید، موجودی و حرکت‌ها و ارزش انبار را با هم عوض می‌کند؛ باطل
 * کردن انتخابی یعنی یکی از آن سه صفحه عدد قدیمی را نشان بدهد.
 */
function useInventoryMutation<TInput, TOutput>(
  mutationFn: (input: TInput) => Promise<TOutput>,
) {
  const queryClient = useQueryClient();

  return useMutation<TOutput, unknown, TInput>({
    mutationFn,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: inventoryKeys.all });
    },
  });
}

export function useSaveOwner() {
  return useInventoryMutation<{ id: number | null; input: OwnerInput }, Owner>(
    async ({ id, input }) =>
      (
        await (id === null
          ? api.post<{ owner: Owner }>("/admin/owners", input)
          : api.put<{ owner: Owner }>(`/admin/owners/${id}`, input))
      ).data.owner,
  );
}

export function useDeleteOwner() {
  return useInventoryMutation<number, void>(async (id) => {
    await api.delete(`/admin/owners/${id}`);
  });
}

export function useCreateReceipt() {
  return useInventoryMutation<ReceiptInput, { id: number }>(
    async (input) =>
      (await api.post<{ receipt: { id: number } }>("/admin/receipts", input)).data
        .receipt,
  );
}

export function useAdjustLot() {
  return useInventoryMutation<{ lotId: number; delta: string; reason: string }, void>(
    async ({ lotId, delta, reason }) => {
      await api.post(`/admin/stock/lots/${lotId}/adjust`, { delta, reason });
    },
  );
}
