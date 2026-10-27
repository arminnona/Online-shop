/**
 * نوع‌ها و hookهای سفارش و پرداخت.
 *
 * مبالغ همه ریال و عدد صحیح‌اند؛ تبدیل به تومان فقط در لحظه نمایش.
 *
 * @see api/app/Http/Resources/OrderResource.php — docs/SPEC.md بخش ۱۳ و ۱۴
 */

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api, apiBlob, apiUrl, type ApiMeta } from "@/lib/api/client";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export type OrderStage =
  | "placed"
  | "awaiting_payment"
  | "payment_review"
  | "confirmed"
  | "picking"
  | "packing"
  | "shipped"
  | "delivered"
  | "closed"
  | "cancelled";

import type { ChequeReview } from "@/components/admin/cheque-review";

export type PaymentMethod = "receipt" | "card_transfer" | "cheque" | "credit";

export type PaymentStatus = "pending" | "approved" | "rejected";

export type ChequeStatus = "received" | "deposited" | "cleared" | "bounced";

export interface Option {
  value: string;
  label: string;
}

/** خلاصه سفارش — همان چیزی که فهرست لازم دارد. */
export interface OrderRow {
  id: number;
  number: string;
  stage: OrderStage;
  stage_label: string;

  customer_name: string;
  customer_mobile: string;
  group_name: string;

  items_gross_rial: number;
  shipping_rial: number;
  total_rial: number;
  paid_rial: number;
  outstanding_rial: number;

  placed_at: string;
  payment_due_at: string | null;

  /** مشتق است و ذخیره نشده؛ قاعده‌اش روی مدل سفارش است. */
  is_overdue: boolean;
  has_uncleared_cheque: boolean;
  /** سطل مشتق «در انتظار تسویه چک»؛ مرحله یا ستون کانبان نیست. */
  awaiting_cheque_settlement: boolean;

  /** نقدی یا چکی بودن سفارش و مشخصات سهم چکی. */
  payment_mode: "cash" | "cheque";
  cheque_portion_rial: number;
  /** سهم نقدی (مبلغ منهای سهم چکی)؛ ۰ یعنی سفارش فقط‌چکی. */
  cash_portion_rial: number;
  cheque_only: boolean;
  cheque_max_days: number | null;
  /** مقدار فعلی اشغال سقف چک توسط این سفارش (۰ برای نقدی/لغوشده). */
  cheque_exposure_rial: number;

  /** مرحله‌های مجاز بعدی؛ پنل (فهرست و کانبان) دکمه‌ها را از همین می‌سازد. */
  next_stages: { value: OrderStage; label: string; permission: string }[];
}

export interface OrderShare {
  product_id: number;
  product_name: string;
  qty: number;
  gross_rial: number;
  net_rial: number;
  vat_rial: number;
  is_tax_exempt: boolean;
}

export interface OrderAllocation {
  id: number;
  owner_id: number;
  owner_name: string;
  stock_lot_id: number;
  qty: number;
  unit_cost_rial: number;
  net_share_rial: number;
  profit_rial: number;
  commission_rial: number;
}

export interface OrderOwnerShare {
  owner_id: number;
  owner_name: string;
  owner_type: "core" | "regular";
  qty: number;
  profit_rial: number;
  commission_paid_rial: number;
  commission_share_rial: number;
  credit_cost_rial: number;
  final_profit_rial: number;
}

export interface OrderLine {
  id: number;
  item_type: string;
  item_id: number;
  item_name: string;
  item_sku: string | null;
  qty: number;
  returned_qty: number;
  base_qty: number;
  unit_name: string | null;

  unit_price_rial: number;
  compare_at_rial: number | null;
  price_source: string;
  price_source_label: string;
  /** اسنپ‌شات نوع قیمت: نقدی یا چکی. */
  price_type: "cash" | "cheque";
  /** ردیف چکی: مدتی که قیمت با آن حساب شد (روز از ثبت سفارش) و درصد افزوده‌اش. */
  cheque_days?: number | null;
  cheque_percent?: number | null;

  gross_rial: number;
  net_rial: number;
  vat_rial: number;
  earned_credit_rial: number;
  /** فقط کارمند: اعتبار موقتِ پیش از پرداخت کامل. */
  provisional_earned_credit_rial?: number;

  shares: OrderShare[];

  /** پنل مشتری این دو را نمی‌گیرد. */
  allocations?: OrderAllocation[];
  owner_shares?: OrderOwnerShare[];
}

export interface OrderPayment {
  id: number;
  method: PaymentMethod;
  method_label: string;
  status: PaymentStatus;
  status_label: string;
  amount_rial: number;
  paid_at: string | null;
  reference: string | null;
  card_last4: string | null;
  document_url: string | null;
  document_thumb_url: string | null;
  cheque: {
    number: string | null;
    sayad_id: string | null;
    bank: string | null;
    due_date: string | null;
    status: ChequeStatus | null;
    status_label: string | null;
    /** فقط برای چک برگشتی. */
    bounced_at: string | null;
    /** مراحل بررسی و خط زمانی */
    review?: ChequeReview;
  } | null;
  reject_reason: string | null;
  reviewed_at: string | null;
  note: string | null;
}

export interface OrderTimelineEntry {
  id: number;
  from_stage: OrderStage | null;
  from_label: string | null;
  to_stage: OrderStage;
  to_label: string;
  note: string | null;
  /** خالی یعنی خود سامانه. */
  user_name: string | null;
  created_at: string;
}

export interface OrderDetail extends OrderRow {
  items_net_rial: number;
  vat_rial: number;
  vat_rate_bp: number;
  credit_used_rial: number;
  /** تا پرداخت کامل سفارش ۰ است. */
  earned_credit_rial: number;
  /** سود شرکا و اعتبار مشتری به‌حساب آمده (سفارش کامل پرداخت شده). */
  earnings_recognized: boolean;
  /** روش‌های پرداختی که گروه این سفارش می‌تواند بزند (چک فقط برای گروه مجاز). */
  allowed_methods: string[];

  /**
   * دو سمت پرداخت: مبلغ باقی‌مانده برای ثبت (با احتساب در انتظار و
   * تأییدشده) و جمع تأییدشده. چک نقد نیست؛ نقد یعنی فیش/کارت/اعتبار.
   */
  cheque_due_rial: number;
  /** سفارش رأس‌دار با چکِ مانده: مبلغ باقی‌مانده و دیرترین تاریخ اگر در یک چک بیاید. */
  cheque_window?: { remaining_rial: number; latest_date: string } | null;
  /** قاعده‌های فرم چند چکی (صفر = بی‌محدودیت)؛ فقط سفارش چکی. */
  cheque_rules?: { max_count: number; min_amount_rial: number } | null;
  /** تاریخ تسویه (رأس چک‌ها)؛ خالی برای سفارش‌های پیش از رأس. */
  cheque_term_days?: number | null;
  cash_due_rial: number;
  cheque_approved_rial: number;
  cash_approved_rial: number;

  customer_note: string | null;
  /** کارمندی که سفارش را به‌جای مشتری ثبت کرده؛ خالی یعنی خود مشتری. */
  placed_by_name?: string | null;
  /** ثبت‌شده با عبور از سقف/تاریخ/نرخ استاندارد چک، و متن همان هشدارها. */
  beyond_standard?: boolean;
  beyond_notes?: string[];
  cancel_reason: string | null;
  cancelled_at: string | null;

  ship_to: {
    name: string | null;
    province: string | null;
    city: string | null;
    address: string | null;
    postal_code: string | null;
    phone: string | null;
  };

  lines: OrderLine[];
  payments: OrderPayment[];
  timeline: OrderTimelineEntry[];
  credit_entries: {
    id: number;
    amount_rial: number;
    status: string;
    status_label: string;
    source: string;
  }[];
  /** استرداد پول مرجوعی؛ null یعنی مرجوعی ندارد. */
  refund: OrderRefundBlock | null;
}

/** استرداد پول مرجوعی (`ReturnRefund` در API). */
export interface OrderRefundBlock {
  /** ارزش کالاهای مرجوعی (با مالیات). */
  returned_rial: number;
  /** چقدر بیش از جمع مؤثر پرداخت شده؛ سفارش ناقص‌پرداخت کمتر از ارزش مرجوعی. */
  owed_rial: number;
  /** سهمی که با اعتبار هدیه پرداخت شده بود؛ خودکار به کیف اعتبار برگشته. */
  credit_refunded_rial: number;
  /** اعتبار هدیهٔ خرج‌شده که با مرجوعی پس گرفته شد و از استرداد کم شد. */
  credit_deducted_rial: number;
  refunded_rial: number;
  /** مبلغی که حسابدار هنوز باید برگرداند. */
  due_rial: number;
  refunds: {
    id: number;
    amount_rial: number;
    method: RefundMethod;
    method_label: string;
    reference: string | null;
    note: string | null;
    created_at: string;
  }[];
}

export type RefundMethod = "bank" | "card" | "cash";

export const REFUND_METHODS: { value: RefundMethod; label: string }[] = [
  { value: "bank", label: "واریز بانکی" },
  { value: "card", label: "کارت‌به‌کارت" },
  { value: "cash", label: "نقدی" },
];

/** ثبت استرداد پول مرجوعی. */
export function useRecordRefund(orderId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: {
      amount_rial: number;
      method: RefundMethod;
      reference?: string;
      note?: string;
    }) =>
      (await api.post<{ refund_id: number }>(`/admin/orders/${orderId}/refunds`, input))
        .data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: orderKeys.detail(orderId) });
    },
  });
}

export interface PaymentRow {
  id: number;
  order_id: number;
  order_number: string;
  customer_name: string;
  method: PaymentMethod;
  method_label: string;
  status: PaymentStatus;
  status_label: string;
  amount_rial: number;
  paid_at: string | null;
  reference: string | null;
  document_url: string | null;
  document_thumb_url: string | null;
  cheque_status: ChequeStatus | null;
  cheque_status_label: string | null;
  cheque_due_date: string | null;
  bounced_at: string | null;
  cheque_number: string | null;
  reject_reason: string | null;
}

/** فیلترهای مشترک فهرست، کانبان و عملیات گروهی (همان `OrderFilters` بک‌اند). */
export type OrderFilterValues = {
  q?: string;
  stage?: string;
  stages?: string[];
  overdue?: boolean;
  uncleared_cheque?: boolean;
  /** چک نقدنشده‌ای که سررسیدش نزدیک (`cheque.due_soon_days`) یا گذشته است. */
  cheque_due_soon?: boolean;
  awaiting_cheque_settlement?: boolean;
  payment_mode?: "cash" | "cheque";
  payment_state?: "unpaid" | "partial" | "paid" | "outstanding";
  group_id?: number;
  province?: string;
  city?: string;
  /** تاریخ شمسی `YYYY-MM-DD`. */
  from?: string;
  to?: string;
  min_total_rial?: number;
  max_total_rial?: number;
  has_note?: boolean;
  sort?: "newest" | "oldest" | "total_desc" | "total_asc";
};

export type OrderFilters = OrderFilterValues & { page?: number };

/** فیلترهای کانبان: مرحله را خود ستون‌ها تعیین می‌کنند. */
export type BoardFilters = Omit<OrderFilterValues, "stage" | "stages" | "sort">;

/** فیلتر → آبجکت تمیز (بدون مقدار خالی/false) برای query و بدنهٔ JSON. */
export function cleanFilters<T extends OrderFilterValues>(filters: T): Partial<T> {
  const out: Record<string, unknown> = {};

  for (const [key, value] of Object.entries(filters)) {
    if (value === undefined || value === null || value === "" || value === false)
      continue;
    if (Array.isArray(value) && value.length === 0) continue;
    out[key] = value === true ? 1 : value;
  }

  return out as Partial<T>;
}

export type PaymentFilters = {
  status?: string;
  method?: string;
  cheque_status?: string;
  due_within_days?: number;
  page?: number;
};

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const orderKeys = {
  all: ["orders"] as const,
  list: (filters: OrderFilters) => ["orders", "list", filters] as const,
  board: (filters: BoardFilters) => ["orders", "board", cleanFilters(filters)] as const,
  detail: (id: number) => ["orders", "detail", id] as const,
  payments: (filters: PaymentFilters) => ["orders", "payments", filters] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useOrders(filters: OrderFilters, enabled = true) {
  return useQuery({
    queryKey: orderKeys.list(filters),
    enabled,
    queryFn: async () => {
      const { page, ...rest } = filters;

      const result = await api.get<OrderRow[]>("/admin/orders", {
        query: { ...flattenQuery(cleanFilters(rest)), page },
      });

      return {
        rows: result.data,
        meta: result.meta ?? ({} as ApiMeta),
        stages: (result.meta?.stages ?? []) as Option[],
      };
    },
  });
}

export interface OrderBoardColumn {
  stage: OrderStage;
  label: string;
  /** تعداد واقعی این ستون؛ می‌تواند از طول `orders` بیشتر باشد (سقف نمایش). */
  total: number;
  orders: OrderRow[];
}

/**
 * نمای کانبان — همان فهرست، چیده‌شده در ستون هر مرحله.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/OrderController.php — docs/ROADMAP.md
 */
export interface BoardResponse {
  columns: OrderBoardColumn[];
  /** تحویل‌شده‌هایی که فقط منتظر پاس شدن چک‌اند؛ از ستون «تحویل‌شده» کنار رفته‌اند. */
  awaiting_cheque_total: number;
}

function boardQuery(filters: BoardFilters) {
  return {
    queryKey: orderKeys.board(filters),
    queryFn: async () =>
      (
        await api.get<BoardResponse>("/admin/orders/board", {
          query: flattenQuery(cleanFilters(filters)),
        })
      ).data,
  };
}

export function useOrderBoard(filters: BoardFilters, enabled = true) {
  return useQuery({
    ...boardQuery(filters),
    enabled,
    select: (data) => data.columns,
  });
}

/** آرایه‌ها (`stages`) را به کلیدهای `stages[0]` تبدیل می‌کند تا query-string لاراول بفهمد. */
function flattenQuery(
  values: Record<string, unknown>,
): Record<string, string | number | boolean> {
  const out: Record<string, string | number | boolean> = {};

  for (const [key, value] of Object.entries(values)) {
    if (Array.isArray(value)) {
      value.forEach((item, index) => {
        out[`${key}[${index}]`] = String(item);
      });
    } else if (value !== undefined && value !== null) {
      out[key] = value as string | number | boolean;
    }
  }

  return out;
}

export function useOrder(id: number | null) {
  return useQuery({
    queryKey: orderKeys.detail(id ?? 0),
    enabled: id !== null,
    queryFn: async () =>
      (await api.get<{ order: OrderDetail }>(`/admin/orders/${id}`)).data.order,
  });
}

export function usePayments(filters: PaymentFilters, enabled = true) {
  return useQuery({
    queryKey: orderKeys.payments(filters),
    enabled,
    // گزینه‌های فیلتر از همین پاسخ می‌آیند و هنگام بارگذاری نباید خالی شوند.
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<PaymentRow[]>("/admin/payments", {
        query: { ...filters },
      });

      return {
        rows: result.data,
        meta: result.meta ?? ({} as ApiMeta),
        methods: (result.meta?.methods ?? []) as Option[],
        statuses: (result.meta?.statuses ?? []) as Option[],
        chequeStatuses: (result.meta?.cheque_statuses ?? []) as Option[],
      };
    },
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/**
 * هر نوشتنی **کل** شاخه سفارش را باطل می‌کند.
 *
 * یک تأیید پرداخت، مبلغ پرداخت‌شده و مرحله سفارش و فهرست پرداخت‌ها را
 * با هم عوض می‌کند؛ باطل کردن انتخابی یعنی یکی از آن سه عدد قدیمی را
 * نشان بدهد. موجودی هم باطل می‌شود، چون ارسال رزرو را به خروج تبدیل
 * می‌کند.
 */
function useOrderMutation<TInput, TOutput>(
  mutationFn: (input: TInput) => Promise<TOutput>,
) {
  const queryClient = useQueryClient();

  return useMutation<TOutput, unknown, TInput>({
    mutationFn,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: orderKeys.all });
      void queryClient.invalidateQueries({ queryKey: ["inventory"] });
    },
  });
}

export function useAdvanceStage() {
  return useOrderMutation<
    {
      orderId: number;
      stage: OrderStage;
      note?: string;
    },
    OrderDetail
  >(
    async ({ orderId, stage, note }) =>
      (
        await api.post<{ order: OrderDetail }>(`/admin/orders/${orderId}/stage`, {
          stage,
          note,
        })
      ).data.order,
  );
}

export function useRecordPayment() {
  return useOrderMutation<
    { orderId: number; input: Record<string, unknown> },
    { id: number }
  >(
    async ({ orderId, input }) =>
      (
        await api.post<{ payment: { id: number } }>(
          `/admin/orders/${orderId}/payments`,
          input,
        )
      ).data.payment,
  );
}

export function useApprovePayment() {
  return useOrderMutation<number, unknown>(
    async (paymentId) => await api.post(`/admin/payments/${paymentId}/approve`),
  );
}

export function useRejectPayment() {
  return useOrderMutation<{ paymentId: number; reason: string }, unknown>(
    async ({ paymentId, reason }) =>
      await api.post(`/admin/payments/${paymentId}/reject`, { reason }),
  );
}

/**
 * `bouncedAt` فقط با وضعیت «برگشتی» معنا دارد: تاریخ میلادی `YYYY-MM-DD`
 * (امروز یا گذشته). خالی یعنی همین لحظه.
 */
export function useUpdateChequeStatus() {
  return useOrderMutation<
    { paymentId: number; status: ChequeStatus; bouncedAt?: string },
    unknown
  >(
    async ({ paymentId, status, bouncedAt }) =>
      await api.post(`/admin/payments/${paymentId}/cheque`, {
        cheque_status: status,
        bounced_at: status === "bounced" ? bouncedAt : undefined,
      }),
  );
}

/** ویرایش تاریخ برگشت چکِ برگشتی؛ مبنای جریمه امتیاز روزانه. */
export function useUpdateBouncedAt() {
  return useOrderMutation<{ paymentId: number; bouncedAt: string }, unknown>(
    async ({ paymentId, bouncedAt }) =>
      await api.patch(`/admin/payments/${paymentId}/bounced-at`, {
        bounced_at: bouncedAt,
      }),
  );
}

/**
 * رنگ نشان مرحله سفارش.
 *
 * `statusTone` وضعیت **کالا** را رنگ می‌کند (فعال/پیش‌نویس/مخفی) و
 * مرحله سفارش معنای دیگری دارد، پس نقشه جدا است و نه شرط اضافه در آن
 * یکی.
 *
 * منطق: کاری که دست **ما**ست آبی، کاری که منتظر **مشتری** است زرد،
 * تمام‌شده سبز، و لغو خاکستری. قرمز فقط برای معوق می‌ماند، که مرحله
 * نیست و مشتق است.
 */
export function stageTone(
  stage: OrderStage,
): "neutral" | "brand" | "success" | "warning" {
  switch (stage) {
    case "awaiting_payment":
    case "payment_review":
      return "warning";
    case "delivered":
    case "closed":
      return "success";
    case "cancelled":
      return "neutral";
    default:
      return "brand";
  }
}

/** آدرس فاکتور PDF — در تب تازه باز می‌شود، نه با fetch. */
export function invoiceUrl(orderId: number): string {
  return apiUrl(`/admin/orders/${orderId}/invoice`);
}

/* ─── خروجی و عملیات گروهی ───────────────────────────────────────────── */

/** سفارش‌های یک عملیات گروهی: تیک‌زده‌ها، یا «همهٔ نتیجهٔ فیلتر». */
export type OrderSelectionBody =
  { ids: number[] } | { filters: Partial<OrderFilterValues> };

export type OrderExportKind = "post" | "picking" | "invoices";

export const ORDER_EXPORT_LABELS: Record<OrderExportKind, string> = {
  post: "خروجی پست",
  picking: "برگه انبار",
  invoices: "فاکتورها",
};

/**
 * PDF گروهی را می‌سازد و در تب تازه باز می‌کند.
 *
 * تب **پیش از** درخواست باز می‌شود: مرورگر بازکردن پنجره پس از یک
 * await را مسدود می‌کند، ولی پنجره‌ای که همان لحظهٔ کلیک باز شده و
 * بعد آدرسش عوض می‌شود، مشکلی ندارد.
 */
export async function openOrderPdf(
  kind: OrderExportKind,
  selection: OrderSelectionBody,
): Promise<void> {
  const tab = window.open("", "_blank");

  try {
    const blob = await apiBlob(`/admin/orders/export/${kind}`, selection);
    const url = URL.createObjectURL(blob);

    if (tab !== null) {
      tab.location.href = url;
    } else {
      const link = document.createElement("a");
      link.href = url;
      link.download = `${kind}.pdf`;
      link.click();
    }

    // آدرس بعد از مدتی آزاد می‌شود؛ تب تا آن موقع بارگذاری‌اش را کرده است.
    setTimeout(() => URL.revokeObjectURL(url), 5 * 60 * 1000);
  } catch (error) {
    tab?.close();
    throw error;
  }
}

export interface BulkStageResult {
  moved: number;
  failed: { number: string; message: string }[];
}

export function useBulkStage() {
  return useOrderMutation<
    { selection: OrderSelectionBody; stage: OrderStage; note?: string },
    BulkStageResult
  >(
    async ({ selection, stage, note }) =>
      (
        await api.post<BulkStageResult>("/admin/orders/bulk-stage", {
          ...selection,
          stage,
          note,
        })
      ).data,
  );
}
