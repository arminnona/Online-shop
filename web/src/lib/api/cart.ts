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
  /** قیمت چکی هر واحد انتخابی؛ فقط برای مشتری مجاز به خرید چکی. */
  cheque_price?: { unit_price_rial: number; max_cheque_days: number | null } | null;
}

export type ChequeReason = "group_not_allowed" | "bounced_unsettled" | "no_limit";

/** پیش‌فاکتور چکی سبد (`ChequeQuote` سرور) — فرانت چیزی حساب نمی‌کند. */
export interface ChequeQuote {
  cash_total_rial: number;
  /** null: دست‌کم یک ردیف قابل‌خرید قیمت چکی ندارد. */
  cheque_total_rial: number | null;
  eligible: boolean;
  reason: ChequeReason | null;
  reason_label: string | null;
  available_limit_rial: number;
  limit_rial: number;
  used_rial: number;
  max_cheque_days: number | null;
  /** min(جمع چکی، سقف باقی‌مانده)؛ ۰ اگر جمع چکی نیست. */
  max_portion_rial: number;
  /** سهمی که سیستم برای چک می‌گذارد: min(جمع چکی، سقف باقی‌مانده)؛ مشتری انتخاب نمی‌کند. */
  cheque_portion_rial: number;
  /** بقیه‌ی سفارش که نقدی است (۰ یعنی سفارش فقط‌چکی). */
  cash_portion_rial: number;
  cheque_only: boolean;
  lines: {
    id: number;
    name: string;
    cheque_available: boolean;
    max_cheque_days: number | null;
  }[];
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
  /** برای مهمان null است. */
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
  totals: CartTotals;
  cheque?: ChequeQuote | null;
  blocked_lines: { name: string; problem: string | null }[];
  addresses: CheckoutAddress[];
  group: {
    name: string;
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

export function useAddToCart() {
  return useCartMutation<{
    itemType: ItemType;
    itemId: number;
    qty: number;
    unitId?: number | null;
  }>(
    async ({ itemType, itemId, qty, unitId }) =>
      (
        await api.post<{ cart: Cart }>("/shop/cart/items", {
          item_type: itemType,
          item_id: itemId,
          qty,
          unit_id: unitId ?? undefined,
        })
      ).data.cart,
  );
}

export function useUpdateCartLine() {
  return useCartMutation<{ lineId: number; qty: number }>(
    async ({ lineId, qty }) =>
      (await api.put<{ cart: Cart }>(`/shop/cart/items/${lineId}`, { qty })).data.cart,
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

export function usePlaceOrder() {
  const queryClient = useQueryClient();

  return useMutation<
    PlacedOrder,
    unknown,
    {
      addressId?: number | null;
      note?: string;
      customerName?: string;
      idempotencyKey?: string;
      paymentMode?: "cash" | "cheque";
    }
  >({
    mutationFn: async ({ addressId, note, customerName, idempotencyKey, paymentMode }) =>
      (
        await api.post<{ order: PlacedOrder }>(
          "/shop/checkout",
          {
            address_id: addressId ?? undefined,
            note: note === "" ? undefined : note,
            customer_name: customerName === "" ? undefined : customerName,
            // سهم چکی را سرور حساب می‌کند.
            payment_mode: paymentMode,
          },
          { idempotencyKey },
        )
      ).data.order,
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
