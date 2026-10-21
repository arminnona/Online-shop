/**
 * مشتری‌ها و گروه‌های مشتری — SPEC بخش ۲ و ۱۸.
 *
 * گروه‌ها ثابت نیستند: ادمین از همین صفحه هر تعداد گروه تازه که بخواهد
 * می‌سازد، نه فقط گروه‌های عمده‌فروشی نمونه.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/CustomerController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/CustomerGroupController.php
 */

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

/* ─── گروه‌ها ─────────────────────────────────────────────────────────── */

export interface CustomerGroup {
  id: number;
  name: string;
  is_default: boolean;
  allow_cheque: boolean;
  payment_deadline_hours: number;
  default_credit_rate_bp: number;
  default_credit_expiry_days: number | null;
  sort: number;
  customers_count: number;
}

export interface CustomerGroupInput {
  name: string;
  is_default?: boolean;
  allow_cheque?: boolean;
  payment_deadline_hours?: string;
  default_credit_rate_percent?: number;
  /** خالی یعنی «بدون انقضا». */
  default_credit_expiry_days?: number | null;
  sort?: number;
}

export function useCustomerGroups() {
  return useQuery({
    queryKey: ["customer-groups"],
    queryFn: async () => (await api.get<CustomerGroup[]>("/admin/customer-groups")).data,
  });
}

export function useSaveCustomerGroup() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, input }: { id: number | null; input: CustomerGroupInput }) =>
      (
        await (id === null
          ? api.post<{ group: CustomerGroup }>("/admin/customer-groups", input)
          : api.put<{ group: CustomerGroup }>(`/admin/customer-groups/${id}`, input))
      ).data.group,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["customer-groups"] });
    },
  });
}

export function useDeleteCustomerGroup() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/admin/customer-groups/${id}`);
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["customer-groups"] });
    },
  });
}

/* ─── مشتری‌ها ────────────────────────────────────────────────────────── */

export interface CustomerRow {
  id: number;
  name: string | null;
  mobile: string;
  is_active: boolean;
  group_id: number;
  group_name: string;
  credit_rate_bp: number;
  created_at: string;
  orders_count: number;
  total_purchase_rial: number;
  outstanding_rial: number;
  last_order_at: string | null;
}

export interface CustomerSummary {
  total: number;
  active: number;
  new_30d: number;
  total_purchase_rial: number;
  debtors: number;
}

export interface CustomerActivity {
  id: number;
  event: string | null;
  description: string;
  causer_name: string | null;
  created_at: string | null;
}

export interface CustomerDetail extends CustomerRow {
  invoice_name: string | null;
  national_id: string | null;
  economic_code: string | null;
  note: string | null;
  has_password: boolean;
  credit_balance_rial: number;
  addresses: {
    id: number;
    province: string;
    city: string;
    address: string;
    is_default: boolean;
  }[];
}

/** نمای کلی (۳۶۰ درجه) یک مشتری؛ همه از قاعده‌های خود سامانه حساب می‌شود. */
export interface CustomerOverview {
  level_name: string | null;
  cheque: {
    eligible: boolean;
    reason_label: string | null;
    limit_rial: number;
    used_rial: number;
    available_rial: number;
    open_count: number;
    open_rial: number;
    bounced_count: number;
    bounced_rial: number;
  };
  awaiting_payment_orders: number;
  open_tickets: number;
  cart_items: number;
  cart_last_activity_at: string | null;
}

export interface CustomerOrderSummary {
  id: number;
  number: string;
  stage: string;
  stage_label: string;
  total_rial: number;
  placed_at: string | null;
}

export type CustomerSort =
  "name" | "total_purchase" | "orders_count" | "last_order" | "created_at";

export interface CustomerFilters {
  search?: string;
  groupId?: number;
  /** "1" فعال، "0" غیرفعال. */
  isActive?: string;
  hasOrders?: "yes" | "no";
  /** تومان. */
  minTotal?: string;
  maxTotal?: string;
  registeredFrom?: string;
  registeredTo?: string;
  hasDebt?: boolean;
  sort?: CustomerSort;
  dir?: "asc" | "desc";
  page?: number;
  perPage?: number;
}

/** پارامترهای query مشترک بین فهرست و خروجی اکسل. */
export function customerQuery(filters: CustomerFilters) {
  return {
    q: filters.search,
    group_id: filters.groupId,
    is_active: filters.isActive,
    has_orders: filters.hasOrders,
    min_total: filters.minTotal,
    max_total: filters.maxTotal,
    registered_from: filters.registeredFrom,
    registered_to: filters.registeredTo,
    has_debt: filters.hasDebt === true ? 1 : undefined,
    sort: filters.sort,
    dir: filters.dir,
  };
}

export function useCustomers(filters: CustomerFilters) {
  return useQuery({
    queryKey: ["customers", "list", filters],
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<CustomerRow[]>("/admin/customers", {
        query: {
          ...customerQuery(filters),
          page: filters.page,
          per_page: filters.perPage,
        },
      });

      return {
        rows: result.data,
        meta: result.meta ?? ({} as ApiMeta),
        summary: (result.meta?.summary ?? null) as CustomerSummary | null,
      };
    },
  });
}

export function useCustomer(id: number | null) {
  return useQuery({
    queryKey: ["customers", "detail", id ?? 0],
    enabled: id !== null,
    queryFn: async () =>
      (
        await api.get<{
          customer: CustomerDetail;
          overview: CustomerOverview;
          recent_orders: CustomerOrderSummary[];
          activity: CustomerActivity[];
        }>(`/admin/customers/${id}`)
      ).data,
  });
}

export interface CustomerUpdateInput {
  name?: string;
  mobile?: string;
  group_id?: number;
  credit_rate_percent?: number;
  invoice_name?: string;
  national_id?: string;
  economic_code?: string;
  note?: string;
  is_active?: boolean;
}

export interface CustomerCreateInput {
  name: string;
  mobile: string;
  group_id?: number;
  national_id?: string;
  economic_code?: string;
  note?: string;
}

/** ساخت مشتری توسط ادمین؛ بی‌رمز، فقط با کد پیامکی وارد می‌شود. */
export function useCreateCustomer() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: CustomerCreateInput) =>
      (await api.post<{ customer: CustomerRow }>("/admin/customers", input)).data
        .customer,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["customers", "list"] });
    },
  });
}

export function useUpdateCustomer() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, input }: { id: number; input: CustomerUpdateInput }) =>
      (await api.put<{ customer: CustomerRow }>(`/admin/customers/${id}`, input)).data
        .customer,
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: ["customers", "list"] });
      void queryClient.invalidateQueries({
        queryKey: ["customers", "detail", variables.id],
      });
    },
  });
}

export function useSetCustomerPassword() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({
      id,
      password,
      confirmation,
    }: {
      id: number;
      password: string;
      confirmation: string;
    }) =>
      (
        await api.put<{ has_password: boolean }>(`/admin/customers/${id}/password`, {
          password,
          password_confirmation: confirmation,
        })
      ).data,
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({
        queryKey: ["customers", "detail", variables.id],
      });
    },
  });
}
