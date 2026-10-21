/**
 * ثبت سفارش برای مشتری (پنل ادمین).
 *
 * ادمین روی سبد و سفارش خود مشتری کار می‌کند. هیچ قاعدهٔ قیمت، سقف یا
 * رأسی اینجا حساب نمی‌شود؛ پیش‌نمایش زنده از همان کد ثبت سفارش در بک‌اند
 * می‌آید و فقط نمایش داده می‌شود.
 *
 * مبالغ همه ریال و عدد صحیح‌اند.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/CustomerOrderDeskController.php
 */

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api } from "@/lib/api/client";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export interface DeskCustomerHit {
  id: number;
  name: string;
  mobile: string;
  group_name: string;
}

export interface DeskLine {
  id: number;
  item_type: "product" | "package";
  item_id: number;
  name: string;
  qty: number;
  unit_id: number | null;
  unit_name: string | null;
  unit_price_rial: number;
  gross_rial: number;
  available: boolean;
  problem: string | null;
}

export interface DeskTotals {
  items_gross_rial: number;
  shipping_rial: number;
  total_rial: number;
  below_minimum: boolean;
  min_total_rial: number;
}

/** شرایط چک مشتری برای همین سبد — خروجی `ChequeQuote`. */
export interface DeskChequeQuote {
  eligible: boolean;
  reason: string | null;
  reason_label: string | null;
  available_limit_rial: number;
  limit_rial: number;
  used_rial: number;
  /** سقف مدت چک این سبد (رأس)؛ خالی یعنی سبد چکی ندارد. */
  ceiling_days: number | null;
  step: number;
  single_max_days: number | null;
  max_count: number;
  min_amount_rial: number;
  cheque_total_rial: number | null;
  full_cheque_total_rial: number | null;
  max_portion_rial: number;
  cheque_portion_rial: number;
}

export interface DeskAddress {
  id: number;
  province: string;
  city: string;
  address: string;
  postal_code: string | null;
  phone: string | null;
  is_default: boolean;
}

export interface DeskOpenOrder {
  id: number;
  number: string;
  stage_label: string;
  total_rial: number;
  outstanding_rial: number;
  payment_mode: "cash" | "cheque";
  cheque_due_rial: number;
  cash_due_rial: number;
  placed_at: string;
}

export interface Desk {
  customer: {
    id: number;
    name: string;
    mobile: string;
    group: { name: string; allow_cheque: boolean };
  };
  cart: {
    id: number | null;
    lines: DeskLine[];
    totals: DeskTotals;
    last_activity_at: string | null;
  };
  cheque: DeskChequeQuote;
  addresses: DeskAddress[];
  open_orders: DeskOpenOrder[];
  /** دسترسی `orders.exceed_limits`. */
  can_exceed: boolean;
  /** اعتبار قابل‌خرج مشتری، برای پرداخت بخش نقدی. */
  credit_available_rial: number;
}

export interface DeskItemHit {
  item_type: "product" | "package";
  item_id: number;
  name: string;
  sku: string | null;
  unit_price_rial: number;
  units: { id: number; name: string; factor: number }[];
}

/** یک چک در فرم؛ تاریخ میلادی `YYYY-MM-DD` همان که سرور می‌خواهد. */
export interface DeskChequeDraft {
  amount_rial: number;
  due_date: string;
  sayad_id: string;
  bank: string;
  number?: string;
  image?: File | null;
}

/** یک پرداخت نقدیِ همراه ثبت سفارش. */
export interface DeskPaymentDraft {
  key: string;
  method: "receipt" | "card_transfer" | "credit";
  amount_rial: number | null;
  reference: string;
  card_last4: string;
  image: File | null;
}

export interface DeskNewAddress {
  province: string;
  city: string;
  address: string;
  postal_code?: string;
  phone?: string;
}

/** ورودی مشترک پیش‌نمایش و ثبت. */
export interface DeskOrderInput {
  payment_mode: "cash" | "cheque";
  cheque_term_days?: number | null;
  cheque_portion_rial?: number | null;
  /** کل سفارش چکی شود (سرور مبلغ را با مدت و نرخ فعلی حساب می‌کند). */
  cheque_portion_all?: boolean;
  /** فقط وقتی ادمین دستی عوض کرده؛ خالی یعنی نرخ سیستم. */
  markup_percent?: number | null;
  exceed?: boolean;
  confirmed?: boolean;
  address_id?: number | null;
  new_address?: DeskNewAddress | null;
  note?: string;
  cheques?: DeskChequeDraft[];
  payments?: DeskPaymentDraft[];
}

export interface DeskPreview {
  ok: boolean;
  error: string | null;
  errors?: Record<string, string[]>;
  /** هشدارهای عبور از حد استاندارد؛ خالی یعنی همه‌چیز استاندارد است. */
  notes: string[];
  needs_confirmation?: boolean;
  total_rial?: number;
  items_gross_rial?: number;
  shipping_rial?: number;
  cheque_portion_rial?: number;
  cash_portion_rial?: number;
  term_days?: number | null;
  single_max_days?: number | null;
  /** درصد افزودهٔ سبد (پیش از سهم پوشش)؛ پیشنهاد سیستم یا نرخ دستی. */
  markup_percent?: number | null;
}

export interface DeskPlacedOrder {
  id: number;
  number: string;
  stage_label: string;
  total_rial: number;
  payment_mode: "cash" | "cheque";
  cheque_portion_rial: number;
  cheque_term_days: number | null;
  beyond_standard: boolean;
  beyond_notes: string[];
}

/* ─── ساخت بدنه ──────────────────────────────────────────────────────── */

/**
 * بدنهٔ پیش‌نمایش/ثبت. با عکس چک → multipart؛ وگرنه JSON.
 *
 * `includeFiles=false` برای پیش‌نمایش است: عکس هیچ قاعده‌ای را عوض نمی‌کند و
 * هر بار فرستادنش بی‌دلیل سنگین است.
 */
function buildBody(input: DeskOrderInput, includeFiles: boolean): unknown {
  const fields: Record<string, unknown> = {
    payment_mode: input.payment_mode,
    cheque_term_days:
      input.payment_mode === "cheque" ? (input.cheque_term_days ?? undefined) : undefined,
    cheque_portion_rial:
      input.payment_mode === "cheque"
        ? (input.cheque_portion_rial ?? undefined)
        : undefined,
    markup_percent:
      input.payment_mode === "cheque" ? (input.markup_percent ?? undefined) : undefined,
    cheque_portion_all:
      input.payment_mode === "cheque" && input.cheque_portion_all ? 1 : undefined,
    exceed: input.exceed ? 1 : undefined,
    confirmed: input.confirmed ? 1 : undefined,
    address_id: input.address_id ?? undefined,
    note: input.note === "" ? undefined : input.note,
  };

  const cheques = input.payment_mode === "cheque" ? (input.cheques ?? []) : [];
  const payments = input.payments ?? [];
  const withImages =
    includeFiles &&
    (cheques.some((cheque) => cheque.image != null) ||
      payments.some((payment) => payment.image != null));

  if (!withImages) {
    return {
      ...fields,
      payments:
        payments.length === 0
          ? undefined
          : payments.map((payment) => ({
              method: payment.method,
              amount_rial: payment.amount_rial,
              reference: payment.reference === "" ? undefined : payment.reference,
              card_last4: payment.card_last4 === "" ? undefined : payment.card_last4,
            })),
      new_address: input.new_address ?? undefined,
      cheques:
        cheques.length === 0
          ? undefined
          : cheques.map((cheque) => ({
              amount_rial: cheque.amount_rial,
              due_date: cheque.due_date,
              sayad_id: cheque.sayad_id,
              bank: cheque.bank,
              number: cheque.number === "" ? undefined : cheque.number,
            })),
    };
  }

  const form = new FormData();

  for (const [key, value] of Object.entries(fields)) {
    if (value !== undefined && value !== null) form.append(key, String(value));
  }

  if (input.new_address) {
    for (const [key, value] of Object.entries(input.new_address)) {
      if (value) form.append(`new_address[${key}]`, String(value));
    }
  }

  payments.forEach((payment, index) => {
    form.append(`payments[${index}][method]`, payment.method);
    form.append(`payments[${index}][amount_rial]`, String(payment.amount_rial ?? 0));
    if (payment.reference)
      form.append(`payments[${index}][reference]`, payment.reference);
    if (payment.card_last4)
      form.append(`payments[${index}][card_last4]`, payment.card_last4);
    if (payment.image) form.append(`payments[${index}][image]`, payment.image);
  });

  cheques.forEach((cheque, index) => {
    form.append(`cheques[${index}][amount_rial]`, String(cheque.amount_rial));
    form.append(`cheques[${index}][due_date]`, cheque.due_date);
    form.append(`cheques[${index}][sayad_id]`, cheque.sayad_id);
    form.append(`cheques[${index}][bank]`, cheque.bank);
    if (cheque.number) form.append(`cheques[${index}][number]`, cheque.number);
    if (cheque.image) form.append(`cheques[${index}][image]`, cheque.image);
  });

  return form;
}

/* ─── hookها ─────────────────────────────────────────────────────────── */

const base = (customerId: number) => `/admin/order-desk/${customerId}`;

export const deskKeys = {
  all: ["admin", "order-desk"] as const,
  desk: (customerId: number) => ["admin", "order-desk", customerId, "desk"] as const,
  search: (term: string) => ["admin", "order-desk", "customers", term] as const,
};

export function useDeskCustomerSearch(term: string) {
  const trimmed = term.trim();

  return useQuery({
    queryKey: deskKeys.search(trimmed),
    queryFn: async () =>
      (
        await api.get<{ customers: DeskCustomerHit[] }>("/admin/order-desk/customers", {
          query: { q: trimmed },
        })
      ).data.customers,
    enabled: trimmed.length >= 2,
    placeholderData: keepPreviousData,
  });
}

export function useDesk(customerId: number | null) {
  return useQuery({
    queryKey:
      customerId === null ? ["admin", "order-desk", "none"] : deskKeys.desk(customerId),
    queryFn: async () => (await api.get<Desk>(base(customerId as number))).data,
    enabled: customerId !== null,
    // سبد را مشتری هم می‌تواند عوض کند؛ تازه نگهش می‌داریم.
    staleTime: 10_000,
  });
}

export function useDeskItems(customerId: number, term: string) {
  const trimmed = term.trim();

  return useQuery({
    queryKey: ["admin", "order-desk", customerId, "items", trimmed],
    queryFn: async () =>
      (
        await api.get<{ items: DeskItemHit[] }>(`${base(customerId)}/items`, {
          query: { q: trimmed },
        })
      ).data.items,
    enabled: trimmed.length >= 2,
    placeholderData: keepPreviousData,
  });
}

/** افزودن، تغییر تعداد، حذف و خالی کردن سبد؛ هر کدام کل میز کار را برمی‌گردانند. */
export function useDeskCart(customerId: number) {
  const queryClient = useQueryClient();
  const save = (desk: Desk) => queryClient.setQueryData(deskKeys.desk(customerId), desk);

  return {
    add: useMutation({
      mutationFn: async (input: {
        item_type: string;
        item_id: number;
        qty: number;
        unit_id?: number | null;
      }) => (await api.post<Desk>(`${base(customerId)}/cart/items`, input)).data,
      onSuccess: save,
    }),
    setQty: useMutation({
      mutationFn: async (input: { id: number; qty: number }) =>
        (
          await api.put<Desk>(`${base(customerId)}/cart/items/${input.id}`, {
            qty: input.qty,
          })
        ).data,
      onSuccess: save,
    }),
    remove: useMutation({
      mutationFn: async (id: number) =>
        (await api.delete<Desk>(`${base(customerId)}/cart/items/${id}`)).data,
      onSuccess: save,
    }),
    clear: useMutation({
      mutationFn: async () => (await api.delete<Desk>(`${base(customerId)}/cart`)).data,
      onSuccess: save,
    }),
  };
}

/**
 * پیش‌نمایش زنده. کلید شامل امضای سبد است تا با عوض شدن ردیف‌ها دوباره
 * حساب شود، و `placeholderData` تا رسیدن عدد تازه، عدد قبلی را نگه می‌دارد.
 */
export function useDeskPreview(
  customerId: number,
  input: DeskOrderInput,
  cartSignature: string,
  enabled: boolean,
) {
  const body = buildBody(input, false);

  return useQuery({
    queryKey: ["admin", "order-desk", customerId, "preview", cartSignature, body],
    queryFn: async () =>
      (await api.post<{ preview: DeskPreview }>(`${base(customerId)}/preview`, body)).data
        .preview,
    enabled,
    placeholderData: keepPreviousData,
    staleTime: 0,
  });
}

export function usePlaceDeskOrder(customerId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (args: { input: DeskOrderInput; idempotencyKey: string }) =>
      (
        await api.post<{ order: DeskPlacedOrder }>(
          `${base(customerId)}/orders`,
          buildBody(args.input, true),
          { idempotencyKey: args.idempotencyKey },
        )
      ).data.order,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: deskKeys.all });
      void queryClient.invalidateQueries({ queryKey: ["admin", "orders"] });
    },
  });
}
