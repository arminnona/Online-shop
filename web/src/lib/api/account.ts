/**
 * نوع‌ها و hookهای پنل مشتری.
 *
 * سفارش‌ها همان نوع‌های `orders.ts` را دارند — پنل ادمین و پنل مشتری
 * یک شکل می‌گیرند و سرور فقط سود و قیمت خرید شرکا را از پاسخ مشتری
 * برمی‌دارد (`allocations` و `owner_shares` در پنل مشتری نمی‌آیند).
 * نوع جدا ساختن یعنی هر فیلد تازه باید دو جا اضافه شود.
 *
 * @see api/app/Http/Controllers/Api/V1/Account
 * @see docs/SPEC.md بخش ۱۸
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, apiUrl, type ApiMeta } from "@/lib/api/client";
import type { OrderDetail, OrderLine, OrderRow } from "@/lib/api/orders";
import type { PlaceCheque } from "@/lib/api/cart";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

/**
 * فیلدهای سفارش چکی (فاز ۵ وفاداری). در `OrderResource` سرور هستند؛
 * اینجا اضافه می‌شوند تا `orders.ts` (مشترک با پنل ادمین) دست نخورد.
 */
export interface OrderChequeFields {
  payment_mode: "cash" | "cheque";
  /** سهم چکی به ریال؛ برای سفارش نقدی ۰ است. */
  cheque_portion_rial: number;
  /** حداکثر مدت چک به روز پس از ثبت سفارش. */
  cheque_max_days: number | null;
  cheque_exposure_rial: number;
  /** تحویل/ارسال شده ولی چک تأییدشده هنوز پاس نشده. */
  awaiting_cheque_settlement: boolean;
}

export type AccountOrderRow = OrderRow & OrderChequeFields;

export type AccountOrderLine = OrderLine & { price_type: "cash" | "cheque" };

export type AccountOrderDetail = Omit<OrderDetail, "lines"> &
  OrderChequeFields & { lines: AccountOrderLine[] };

export interface AccountSummary {
  awaiting_payment: number;
  overdue: number;
  in_progress: number;
  credit_available_rial: number;
  credit_pending_rial: number;
}

export interface AccountAddress {
  id: number;
  province: string | null;
  city: string | null;
  address: string | null;
  postal_code: string | null;
  phone: string | null;
  is_default: boolean;
}

export interface AddressInput {
  province: string;
  city: string;
  address: string;
  postal_code?: string | null;
  phone?: string | null;
  is_default?: boolean;
}

export interface AccountProfile {
  name: string | null;
  mobile: string;
  invoice_name: string | null;
  national_id: string | null;
  economic_code: string | null;
}

export interface CreditEntryRow {
  id: number;
  amount_rial: number;
  status: string;
  status_label: string;
  source: string;
  reason: string | null;
  order_number: string | null;
  expires_at: string | null;
  created_at: string | null;
}

export interface CreditWallet {
  available_rial: number;
  pending_rial: number;
  rate_bp: number;
  entries: CreditEntryRow[];
}

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const accountKeys = {
  all: ["account"] as const,
  dashboard: ["account", "dashboard"] as const,
  orders: (page: number) => ["account", "orders", page] as const,
  order: (id: number) => ["account", "order", id] as const,
  addresses: ["account", "addresses"] as const,
  profile: ["account", "profile"] as const,
  credit: ["account", "credit"] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useAccountDashboard() {
  return useQuery({
    queryKey: accountKeys.dashboard,
    queryFn: async () =>
      (await api.get<{ summary: AccountSummary }>("/account/dashboard")).data.summary,
  });
}

export function useAccountOrders(page = 1) {
  return useQuery({
    queryKey: accountKeys.orders(page),
    queryFn: async () => {
      const result = await api.get<AccountOrderRow[]>("/account/orders", {
        query: { page },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useAccountOrder(id: number | null) {
  return useQuery({
    queryKey: accountKeys.order(id ?? 0),
    enabled: id !== null,
    refetchOnWindowFocus: true,
    // تا وقتی پرداختی در انتظار بررسی است، هر ۳۰ ثانیه وضعیت تازه می‌شود.
    refetchInterval: (query) =>
      query.state.data?.payments.some((payment) => payment.status === "pending")
        ? 30_000
        : false,
    queryFn: async () =>
      (await api.get<{ order: AccountOrderDetail }>(`/account/orders/${id}`)).data.order,
  });
}

export function useAddresses() {
  return useQuery({
    queryKey: accountKeys.addresses,
    queryFn: async () =>
      (await api.get<{ addresses: AccountAddress[] }>("/account/addresses")).data
        .addresses,
  });
}

export function useProfile() {
  return useQuery({
    queryKey: accountKeys.profile,
    queryFn: async () =>
      (await api.get<{ profile: AccountProfile }>("/account/profile")).data.profile,
  });
}

export function useWallet() {
  return useQuery({
    queryKey: accountKeys.credit,
    queryFn: async () => (await api.get<CreditWallet>("/account/credit")).data,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/**
 * پاسخ هر عمل آدرس، **فهرست کامل** آدرس‌هاست: افزودن یا حذف یک آدرس
 * می‌تواند پرچم «پیش‌فرض» ردیف دیگری را عوض کند، و بازسازی آن در فرانت
 * یعنی همان قاعده در دو جا.
 */
function useAddressMutation<TInput>(
  mutationFn: (input: TInput) => Promise<AccountAddress[]>,
) {
  const queryClient = useQueryClient();

  return useMutation<AccountAddress[], unknown, TInput>({
    mutationFn,
    onSuccess: (addresses) => {
      queryClient.setQueryData(accountKeys.addresses, addresses);
      // صفحه پرداخت فهرست آدرس را در خودش دارد.
      void queryClient.invalidateQueries({ queryKey: ["cart", "checkout"] });
    },
  });
}

export function useSaveAddress() {
  return useAddressMutation<{ id: number | null; input: AddressInput }>(
    async ({ id, input }) =>
      (
        await (id === null
          ? api.post<{ addresses: AccountAddress[] }>("/account/addresses", input)
          : api.put<{ addresses: AccountAddress[] }>(`/account/addresses/${id}`, input))
      ).data.addresses,
  );
}

export function useDeleteAddress() {
  return useAddressMutation<number>(
    async (id) =>
      (await api.delete<{ addresses: AccountAddress[] }>(`/account/addresses/${id}`)).data
        .addresses,
  );
}

export function useSaveProfile() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: Partial<AccountProfile>) =>
      (await api.put<{ profile: AccountProfile }>("/account/profile", input)).data
        .profile,
    onSuccess: (profile) => {
      queryClient.setQueryData(accountKeys.profile, profile);
      // نام در هدر از /me می‌آید، نه از اینجا.
      void queryClient.invalidateQueries({ queryKey: ["auth", "me"] });
    },
  });
}

export interface PaymentOutcome {
  id: number;
  status: string;
  status_label: string;
}

export interface PayOrderResult {
  credit_payment: PaymentOutcome | null;
  remainder_payment: PaymentOutcome | null;
}

export interface PayOrderInput {
  /** تیک «استفاده از اعتبار»؛ پیش‌فرض خاموش است. */
  use_credit?: boolean;
  /** خالی یعنی اعتبار به‌تنهایی کل بدهی را پوشانده یا اصلاً استفاده نشده. */
  method?: "receipt" | "card_transfer" | "cheque";
  reference?: string;
  card_last4?: string;
  cheque_number?: string;
  cheque_sayad_id?: string;
  cheque_bank?: string;
  cheque_due_date?: string;
  note?: string;
  /** عکس فیش یا چک — برای فیش و چک اجباری است. */
  document?: File;
}

/**
 * پرداخت بدهی سفارش — **مبلغ همیشه سمت سرور حساب می‌شود**، نه اینجا:
 * اعتبار قابل‌خرج مشتری خودکار و اول اعمال می‌شود، و اگر باقیمانده‌ای
 * بماند با روش انتخابی (و عکس مدرکش) پرداخت می‌شود.
 *
 * @see api/app/Domain/Payments/PayOutstanding.php
 */
export function usePayOrder(orderId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: PayOrderInput) => {
      const body = new FormData();

      for (const [key, value] of Object.entries(input)) {
        if (value === undefined || value === "") continue;
        body.append(key, typeof value === "boolean" ? (value ? "1" : "0") : value);
      }

      return (await api.post<PayOrderResult>(`/account/orders/${orderId}/payments`, body))
        .data;
    },
    onSuccess: () => {
      // پرداخت از اعتبار بی‌درنگ مانده اعتبار هدیه را هم عوض می‌کند.
      void queryClient.invalidateQueries({ queryKey: accountKeys.all });
    },
  });
}

export interface PayBatchInput {
  /** چند چک یک‌جا، مرحلهٔ «چک و تسویه» (به‌جای `cheque`). */
  cheques?: PlaceCheque[];
  /** سهم چکی؛ برای سفارش چکی که چکش باز است. */
  cheque?: {
    cheque_number: string;
    cheque_due_date: string;
    cheque_sayad_id?: string;
    cheque_bank?: string;
    note?: string;
    document?: File;
  };
  /** سهم نقدی؛ فیش یا کارت‌به‌کارت (و اعتبار). */
  cash?: {
    use_credit?: boolean;
    method?: "receipt" | "card_transfer";
    reference?: string;
    card_last4?: string;
    note?: string;
    document?: File;
  };
}

export interface PayBatchResult {
  cheque_payment: PaymentOutcome | null;
  cheque_payments: PaymentOutcome[];
  credit_payment: PaymentOutcome | null;
  cash_payment: PaymentOutcome | null;
}

/**
 * ثبت هم‌زمان چک و پرداخت نقدی با یک درخواست؛ سرور همه را در یک تراکنش
 * می‌نویسد، پس یا هر دو ثبت می‌شوند یا هیچ‌کدام. خطای فیلدها با پیشوند
 * `cheque.` و `cash.` برمی‌گردد.
 *
 * @see api/app/Domain/Payments/PayBatch.php
 */
export function usePayOrderBatch(orderId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: PayBatchInput) => {
      const body = new FormData();

      (input.cheques ?? []).forEach((cheque, index) => {
        body.append(`cheques[${index}][amount_rial]`, String(cheque.amount_rial));
        body.append(`cheques[${index}][due_date]`, cheque.due_date);
        body.append(`cheques[${index}][sayad_id]`, cheque.sayad_id);
        body.append(`cheques[${index}][bank]`, cheque.bank);
        if (cheque.number) body.append(`cheques[${index}][number]`, cheque.number);
        if (cheque.image) body.append(`cheques[${index}][image]`, cheque.image);
      });

      for (const side of ["cheque", "cash"] as const) {
        const fields: Record<string, string | boolean | File | undefined> | undefined =
          input[side];
        if (fields === undefined) continue;

        for (const [key, value] of Object.entries(fields)) {
          if (value === undefined || value === "") continue;
          body.append(
            `${side}[${key}]`,
            typeof value === "boolean" ? (value ? "1" : "0") : value,
          );
        }
      }

      return (
        await api.post<PayBatchResult>(`/account/orders/${orderId}/payments/batch`, body)
      ).data;
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: accountKeys.all });
    },
  });
}

/** آدرس فاکتور PDF — در تب تازه باز می‌شود، نه با fetch. */
export function accountInvoiceUrl(orderId: number): string {
  return apiUrl(`/account/orders/${orderId}/invoice`);
}

/** نتیجهٔ «سفارش مجدد»: چه چیزی به سبد آمد و چه چیزی نیامد (با دلیل). */
export interface ReorderResult {
  added: number;
  skipped: { name: string; reason: string }[];
  cart_items: number;
}

/**
 * سفارش مجدد: اقلام یک سفارش قبلی به سبد اضافه می‌شود. چیزی ثبت نمی‌شود؛ مشتری
 * سبد را می‌بیند و خودش نهایی می‌کند. قیمت و موجودی را سبد از نو می‌سنجد.
 */
export function useReorder(orderId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () =>
      (await api.post<ReorderResult>(`/account/orders/${orderId}/reorder`)).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["cart"] });
    },
  });
}
