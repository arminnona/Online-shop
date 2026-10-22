/**
 * سبد خرید و پرداخت.
 *
 * **هر عمل سبد، کل سبد را برمی‌گرداند** و فرانت حالت را از صفر
 * می‌گیرد. دلیلش این است که افزودن یک ردیف می‌تواند قیمت پله‌ای همان
 * ردیف را عوض کند و مبلغ ارسال و حد نصاب را هم؛ بازسازی آن در مرورگر
 * یعنی همان قاعده در دو جا.
 *
 * هیچ مبلغی در سبد ذخیره نشده: سرور هر بار همه ردیف‌ها را دوباره
 * قیمت‌گذاری می‌کند، چون قیمت گروه و پله و جشنواره بین افزودن و پرداخت
 * عوض می‌شوند.
 *
 * @see api/app/Http/Controllers/Api/V1/Shop/CartController.php
 * @see docs/SPEC.md بخش ۱۲ و ۱۳
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api } from "@/lib/api/client";
import type { ItemType } from "@/lib/api/shop";
import type { ChequePoint } from "@/lib/cheque-math";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export interface CartLine {
  id: number;
  item_type: ItemType;
  item_id: number;
  name: string;
  slug: string;
  qty: number;
  /** تعداد به واحد پایه — سقف‌ها با این سنجیده می‌شوند. */
  base_qty: number;
  factor: number;
  unit_id: number | null;
  unit_name: string | null;
  unit_price_rial: number;
  compare_at_rial: number | null;
  price_source: string;
  price_source_label: string;
  gross_rial: number;
  net_rial: number;
  vat_rial: number;
  available: number | null;
  /** دلیل اینکه این ردیف خریدنی نیست، یا null. */
  problem: string | null;
  /** قیمت چکی هر واحد انتخابی؛ فقط برای مشتری مجاز به خرید اعتباری. */
  cheque_price?: { unit_price_rial: number; max_cheque_days: number | null } | null;
  /** امکان خرید اعتباری (نشان «چک»)؛ برای همه، جدا از دیدن قیمت چکی. */
  cheque_available?: boolean;
  /** حالتی که مشتری برای این ردیف انتخاب کرده. */
  payment_type: PaymentType;
  /** حالتی که واقعاً حساب شد (ردیف چکیِ کسی که الان نمی‌تواند چکی بخرد، نقدی است). */
  priced_as: PaymentType;
  /** مدت چک این ردیف (روز از امروز)؛ فقط ردیف چکی. */
  cheque_days: number | null;
  cheque_percent: number | null;
  /** چرا ردیفِ چکی نقدی حساب شد. */
  cheque_notice: string | null;
  /** دادهٔ نمودار مدت؛ null یعنی این بیننده این کالا را چکی نمی‌خرد. */
  cheque_plan: ChequePlanData | null;
}

export type PaymentType = "cash" | "cheque";

export interface ChequePlanData {
  /** قیمت نقدِ پایهٔ هر واحد پایه، مبنای درصدها */
  cash_unit_rial: number;
  points: ChequePoint[];
  step: number;
  max_days: number;
}

export type ChequeReason = "group_not_allowed" | "bounced_unsettled" | "no_limit";

/**
 * حساب سبدی که هر ردیفش نقدی یا چکیِ خودش است (`ChequeQuote::chosen` سرور).
 *
 * ردیف‌ها قیمت کامل چکیِ مدت خودشان را نشان می‌دهند؛ اگر جمع چکی از سقف
 * اعتبار بیشتر باشد، بخش اضافه به یک نسبت از همه نقد می‌شود و فقط در همین
 * جمع‌ها دیده می‌شود.
 */
export interface ChequeQuote {
  /** دست‌کم یک ردیف چکی حساب شده است. */
  has_cheque: boolean;
  /** مبلغ کل سفارش (بعد از نقد شدنِ بالای سقف) */
  total_rial: number;
  /** جمع ردیف‌های چکی با سود کامل (+ ارسال اگر ردیف نقدی نباشد) */
  full_cheque_rial: number;
  /** سهمی که با چک پرداخت می‌شود */
  cheque_portion_rial: number;
  /** سهمی که نقد پرداخت می‌شود: ردیف‌های نقدی + بالای سقف */
  cash_portion_rial: number;
  /** سودی که از بخشِ بالای سقف گرفته نشد */
  interest_waived_rial: number;
  coverage: number;
  /** رأس: میانگین وزنیِ روز ردیف‌های چکی */
  term_days: number | null;
  /** دورترین روزی که یک چک می‌تواند داشته باشد. */
  single_max_days: number | null;
  /** صفر یعنی بی‌محدودیت. */
  max_count: number;
  min_amount_rial: number;
  shipping_rial: number;
  signed_in: boolean;
  /** null برای مهمان */
  eligible: boolean | null;
  reason: ChequeReason | null;
  reason_label: string | null;
  /** null برای مهمان: سقفی معلوم نیست */
  available_limit_rial: number | null;
  limit_rial: number | null;
  used_rial: number | null;
}

export interface CartTotals {
  items_gross_rial: number;
  items_net_rial: number;
  vat_rial: number;
  shipping_rial: number;
  total_rial: number;
  vat_rate_bp: number;
  base_unit_count: number;
  /** یک ردیف دست‌کم مشکل دارد و از جمع بیرون است. */
  has_problem: boolean;
  below_minimum: boolean;
  min_total_rial: number;
}

export interface Cart {
  id: number | null;
  lines: CartLine[];
  totals: CartTotals;
  /** برای سبد خالی null است. */
  cheque?: ChequeQuote | null;
}

export interface CheckoutAddress {
  id: number;
  province: string | null;
  city: string | null;
  address: string | null;
  postal_code: string | null;
  phone: string | null;
  is_default: boolean;
}

export interface CheckoutInfo {
  customer_name: string | null;
  /** کد ملی یا اقتصادی خریدار برای فاکتور؛ `required` یعنی هنوز ثبت نشده است. */
  buyer_id?: {
    national_id: string | null;
    economic_code: string | null;
    required: boolean;
  };
  totals: CartTotals;
  cheque?: ChequeQuote | null;
  blocked_lines: { name: string; problem: string | null }[];
  addresses: CheckoutAddress[];
  group: {
    allow_cheque: boolean;
    allowed_methods: string[];
    payment_deadline_hours: number | null;
  };
}

export interface PlacedOrder {
  id: number;
  number: string;
  stage: string;
  stage_label: string;
  payment_mode?: "cash" | "cheque";
  cheque_portion_rial?: number;
  cash_portion_rial?: number;
  cheque_only?: boolean;
  cheque_max_days?: number | null;
  cheque_term_days?: number | null;
}

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const cartKeys = {
  cart: ["cart"] as const,
  checkout: ["cart", "checkout"] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useCart() {
  return useQuery({
    queryKey: cartKeys.cart,
    queryFn: async () => (await api.get<{ cart: Cart }>("/shop/cart")).data.cart,
  });
}

export function useCheckout(enabled = true) {
  return useQuery({
    queryKey: cartKeys.checkout,
    enabled,
    queryFn: async () => (await api.get<CheckoutInfo>("/shop/checkout")).data,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/*
 | عمل‌های سبد پشت‌سرهم اجرا می‌شوند، نه هم‌زمان: دو کلیک سریع روی «+»
 | دو درخواست موازی می‌ساخت و پاسخی که دیرتر برمی‌گشت (نه لزوماً آخرین
 | درخواست) سبد را می‌نوشت. با صف، ترتیب اجرا همان ترتیب فرستادن است و
 | فقط پاسخ **آخرین** درخواست در کش می‌نشیند.
 */
let queue: Promise<unknown> = Promise.resolve();
let lastIssued = 0;

function enqueue<T>(task: () => Promise<T>): Promise<T> {
  const run = queue.then(task, task);
  queue = run.catch(() => undefined);

  return run;
}

/**
 * پاسخ هر عمل، خودِ سبد تازه است و مستقیم در کش می‌نشیند — یک رفت‌وبرگشت
 * کمتر از «باطل کن و دوباره بگیر».
 */
function useCartMutation<TInput>(mutationFn: (input: TInput) => Promise<Cart>) {
  const queryClient = useQueryClient();

  return useMutation<Cart, unknown, TInput>({
    mutationFn: async (input) => {
      const mine = ++lastIssued;

      // خواندن سبدی که هنوز در راه است، بعد از نوشتن ما کهنه می‌شود.
      await queryClient.cancelQueries({ queryKey: cartKeys.cart });

      const cart = await enqueue(() => mutationFn(input));

      // اگر درخواست تازه‌تری فرستاده شده، پاسخ او آخرین حرف را می‌زند.
      if (mine === lastIssued) {
        queryClient.setQueryData(cartKeys.cart, cart);
      }

      return cart;
    },
    onSuccess: () => {
      // صفحه پرداخت هم جمع و ردیف‌های مشکل‌دار را از همین سبد می‌سازد.
      void queryClient.invalidateQueries({ queryKey: cartKeys.checkout });
    },
  });
}

/** کالا با همان حالتی که مشتری انتخاب کرده به سبد می‌رود: نقدی، یا چکی با مدت. */
export function useAddToCart() {
  return useCartMutation<{
    itemType: ItemType;
    itemId: number;
    qty: number;
    unitId?: number | null;
    paymentType?: PaymentType;
    /** مدت چک (روز از امروز)؛ فقط برای چکی */
    chequeDays?: number | null;
  }>(
    async ({ itemType, itemId, qty, unitId, paymentType = "cash", chequeDays }) =>
      (
        await api.post<{ cart: Cart }>("/shop/cart/items", {
          item_type: itemType,
          item_id: itemId,
          qty,
          unit_id: unitId ?? undefined,
          payment_type: paymentType,
          cheque_days: paymentType === "cheque" ? (chequeDays ?? undefined) : undefined,
        })
      ).data.cart,
  );
}

/** تعداد، نقدی/چکی یا مدت چکِ یک ردیف؛ هر کدام نیامده باشد دست نمی‌خورد. */
export function useUpdateCartLine() {
  return useCartMutation<{
    lineId: number;
    qty?: number;
    paymentType?: PaymentType;
    chequeDays?: number | null;
  }>(
    async ({ lineId, qty, paymentType, chequeDays }) =>
      (
        await api.put<{ cart: Cart }>(`/shop/cart/items/${lineId}`, {
          qty,
          payment_type: paymentType,
          cheque_days: chequeDays ?? undefined,
        })
      ).data.cart,
  );
}

export function useRemoveCartLine() {
  return useCartMutation<number>(
    async (lineId) =>
      (await api.delete<{ cart: Cart }>(`/shop/cart/items/${lineId}`)).data.cart,
  );
}

export function useClearCart() {
  return useCartMutation<void>(
    async () => (await api.delete<{ cart: Cart }>("/shop/cart")).data.cart,
  );
}

export interface PlaceCheque {
  amount_rial: number;
  /** "YYYY-MM-DD" میلادی */
  due_date: string;
  sayad_id: string;
  bank: string;
  number?: string;
  image?: File | null;
}

export function usePlaceOrder() {
  const queryClient = useQueryClient();

  return useMutation<
    PlacedOrder,
    unknown,
    {
      addressId?: number | null;
      note?: string;
      customerName?: string;
      buyerIdType?: "national" | "economic";
      buyerId?: string;
      idempotencyKey?: string;
      /** نقدی یا چکی، سهم چک و رأس را سرور از ردیف‌های سبد درمی‌آورد. */
      cheques?: PlaceCheque[];
    }
  >({
    mutationFn: async ({
      addressId,
      note,
      customerName,
      buyerIdType,
      buyerId,
      idempotencyKey,
      cheques = [],
    }) => {
      const fields: Record<string, unknown> = {
        address_id: addressId ?? undefined,
        note: note === "" ? undefined : note,
        customer_name: customerName === "" ? undefined : customerName,
        buyer_id_type: buyerId === undefined || buyerId === "" ? undefined : buyerIdType,
        buyer_id: buyerId === "" ? undefined : buyerId,
      };

      // چک‌ها با عکس → multipart؛ بدون عکس همان JSON.
      const withImages = cheques.some((cheque) => cheque.image != null);
      let body: unknown;

      if (withImages) {
        const form = new FormData();
        for (const [key, value] of Object.entries(fields)) {
          if (value !== undefined && value !== null) form.append(key, String(value));
        }
        cheques.forEach((cheque, index) => {
          form.append(`cheques[${index}][amount_rial]`, String(cheque.amount_rial));
          form.append(`cheques[${index}][due_date]`, cheque.due_date);
          form.append(`cheques[${index}][sayad_id]`, cheque.sayad_id);
          form.append(`cheques[${index}][bank]`, cheque.bank);
          if (cheque.number) form.append(`cheques[${index}][number]`, cheque.number);
          if (cheque.image) form.append(`cheques[${index}][image]`, cheque.image);
        });
        body = form;
      } else {
        body = {
          ...fields,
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

      return (
        await api.post<{ order: PlacedOrder }>("/shop/checkout", body, { idempotencyKey })
      ).data.order;
    },
    onSuccess: () => {
      /*
       | ثبت سفارش سبد را خالی می‌کند، موجودی را رزرو می‌کند و یک سفارش
       | تازه می‌سازد. هر سه شاخه باطل می‌شوند، چون هر سه عوض شده‌اند.
       */
      void queryClient.invalidateQueries({ queryKey: cartKeys.cart });
      void queryClient.invalidateQueries({ queryKey: ["account"] });
      void queryClient.invalidateQueries({ queryKey: ["shop"] });
    },
  });
}
