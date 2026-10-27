/**
 * نوع‌ها و hookهای قیمت، جشنواره و سقف خرید.
 *
 * مبالغ همه ریال و عدد صحیح‌اند؛ تبدیل به تومان فقط در لحظه نمایش
 * (`MoneyInput` و `formatToman`).
 *
 * @see api/app/Http/Resources/PricingResource.php — docs/SPEC.md بخش ۶ و ۷ و ۸
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";
import type { ItemStatus } from "@/lib/api/catalog";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

/** نوع کالا در مسیر API. قیمت پکیج مستقل از اجزای آن است. */
export type PriceableType = "products" | "packages";

/** منبع قیمت نهایی — همان enum بک‌اند. */
export type PriceSource = "base" | "group_tier" | "default_tier" | "festival";

export type DiscountType = "percent" | "fixed";

export interface PriceTier {
  min_qty: number;
  price_rial: number;
}

/** پله چکی: همان پله نقدی به‌اضافه حداکثر مدت چک. */
export interface ChequeTier extends PriceTier {
  max_cheque_days: number;
}

export interface PurchaseLimit {
  min_qty: number | null;
  max_per_order: number | null;
  max_per_month: number | null;
  step: number | null;
}

export interface PricePreview {
  qty: number;
  unit_price_rial: number;
  compare_at_rial: number | null;
  source: PriceSource;
  source_label: string;
}

/** قیمت چکی محاسبه‌شده؛ فیلدها null است اگر قیمت چکی در دسترس نباشد. */
export interface ChequePricePreview {
  qty: number;
  unit_price_rial: number | null;
  max_cheque_days: number | null;
  source: PriceSource | null;
  source_label: string | null;
}

export interface GroupPricing {
  group_id: number;
  group_name: string;
  is_default: boolean;
  rows: PriceTier[];
  cheque_rows: ChequeTier[];
  limit: PurchaseLimit | null;
  preview: PricePreview[];
  cheque_preview: ChequePricePreview[];
}

export interface Festival {
  discount_type: DiscountType;
  percent_bp: number | null;
  amount_rial: number | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;

  /** «فعال است» و «در جریان است» دو چیزند: جشنواره فردا فعال است ولی در جریان نیست. */
  is_running: boolean;
  price_rial: number;
}

export interface PriceChange {
  id: number;
  group_id: number | null;
  /** `cash` یا `cheque`؛ سرور فیلد را همیشه می‌فرستد. */
  payment_type?: "cash" | "cheque";
  min_qty: number | null;
  old_price_rial: number | null;
  new_price_rial: number | null;
  user_name: string | null;
  created_at: string;
}

export interface PricingDocument {
  id: number;
  type: "product" | "package";
  name: string;
  sku: string;
  base_price_rial: number;

  /** قیمت پایه چکی و مدتش؛ هر دو خالی یعنی قیمت چکی ندارد. */
  base_cheque_price_rial: number | null;
  base_cheque_max_days: number | null;

  /** خالی یعنی این کالا اعتبار نمی‌دهد؛ یک عدد مشترک برای همه گروه‌هاست. */
  credit_cap_per_unit_rial: number | null;

  /** پکیج معافیت ندارد: مالیاتش از هر جزء جدا حساب می‌شود. */
  is_tax_exempt: boolean | null;

  groups: GroupPricing[];
  festival: Festival | null;
  history: PriceChange[];
}

export interface PricingRow {
  id: number;
  type: "product" | "package";
  name: string;
  sku: string;
  status: ItemStatus;
  base_price_rial: number;
  credit_cap_per_unit_rial: number | null;
  public_price_rial: number;
  compare_at_rial: number | null;
  price_source: PriceSource;
  tier_count: number;
  limit_count: number;
  has_festival: boolean;
}

export type PricingFilters = {
  type?: PriceableType;
  search?: string;
  page?: number;
};

/* ─── ورودی ذخیره ────────────────────────────────────────────────────── */

export type PricingInput = {
  base_price_rial: number;
  base_cheque_price_rial: number | null;
  base_cheque_max_days: number | null;
  credit_cap_per_unit_rial: number | null;
  groups: { group_id: number; rows: PriceTier[]; cheque_rows: ChequeTier[] }[];
  festival: FestivalInput | null;
  limits: ({ group_id: number } & PurchaseLimit)[];
};

export type FestivalInput = {
  discount_type: DiscountType;
  percent_bp: number | null;
  amount_rial: number | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
};

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const pricingKeys = {
  all: ["pricing"] as const,
  list: (filters: PricingFilters) => ["pricing", "list", filters] as const,
  item: (type: PriceableType, id: number) => ["pricing", type, id] as const,
  settings: ["pricing", "settings"] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function usePricingList(filters: PricingFilters) {
  return useQuery({
    queryKey: pricingKeys.list(filters),
    queryFn: async () => {
      const result = await api.get<PricingRow[]>("/admin/pricing", {
        query: { ...filters },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function usePricing(type: PriceableType, id: number | null) {
  return useQuery({
    queryKey: pricingKeys.item(type, id ?? 0),
    enabled: id !== null,
    queryFn: async () =>
      (await api.get<PricingDocument>(`/admin/pricing/${type}/${id}`)).data,
  });
}

export function useShopSettings() {
  return useQuery({
    queryKey: pricingKeys.settings,
    queryFn: async () =>
      (await api.get<{ settings: Record<string, unknown> }>("/admin/settings")).data
        .settings,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/**
 * mutation که بعد از موفقیت شاخه‌ای از کش را باطل می‌کند.
 *
 * بدون آن، فهرست قیمت‌ها بعد از ذخیره عدد قبلی را نشان می‌داد.
 */
function useInvalidatingMutation<TInput, TOutput>(
  mutationFn: (input: TInput) => Promise<TOutput>,
  invalidate: readonly (readonly unknown[])[],
) {
  const queryClient = useQueryClient();

  return useMutation<TOutput, unknown, TInput>({
    mutationFn,
    onSuccess: () => {
      for (const key of invalidate) {
        void queryClient.invalidateQueries({ queryKey: key });
      }
    },
  });
}

export function useSavePricing(type: PriceableType, id: number) {
  return useInvalidatingMutation<PricingInput, PricingDocument>(
    async (input) =>
      (await api.put<PricingDocument>(`/admin/pricing/${type}/${id}`, input)).data,
    // کل شاخه قیمت باطل می‌شود: ذخیره یک کالا، قیمت عمومی فهرست را هم
    // عوض می‌کند.
    [pricingKeys.all],
  );
}

export function useSaveShopSettings() {
  return useInvalidatingMutation<
    Record<string, unknown>,
    { settings: Record<string, unknown> }
  >(
    async (settings) =>
      (
        await api.put<{ settings: Record<string, unknown> }>("/admin/settings", {
          settings,
        })
      ).data,
    [pricingKeys.settings, ["shop", "payment-info"], ["shop", "brand"]],
  );
}

/** آپلود و حذف لوگوی برچسب پست؛ جدا از ذخیرهٔ عادی تنظیم‌ها. */
export function useUploadPostLogo() {
  return useInvalidatingMutation<File, { settings: Record<string, unknown> }>(
    async (file) => {
      const form = new FormData();
      form.append("file", file);

      return (
        await api.post<{ settings: Record<string, unknown> }>(
          "/admin/settings/post-logo",
          form,
        )
      ).data;
    },
    [pricingKeys.settings],
  );
}

/** آپلود و حذف مهر فروشنده روی فاکتور؛ مثل لوگوی پست جدا از ذخیرهٔ عادی تنظیم‌ها. */
export function useUploadInvoiceStamp() {
  return useInvalidatingMutation<File, { settings: Record<string, unknown> }>(
    async (file) => {
      const form = new FormData();
      form.append("file", file);

      return (
        await api.post<{ settings: Record<string, unknown> }>(
          "/admin/settings/invoice-stamp",
          form,
        )
      ).data;
    },
    [pricingKeys.settings],
  );
}

export function useDeleteInvoiceStamp() {
  return useInvalidatingMutation<void, { settings: Record<string, unknown> }>(
    async () =>
      (
        await api.delete<{ settings: Record<string, unknown> }>(
          "/admin/settings/invoice-stamp",
        )
      ).data,
    [pricingKeys.settings],
  );
}

export function useDeletePostLogo() {
  return useInvalidatingMutation<void, { settings: Record<string, unknown> }>(
    async () =>
      (
        await api.delete<{ settings: Record<string, unknown> }>(
          "/admin/settings/post-logo",
        )
      ).data,
    [pricingKeys.settings],
  );
}

/** عکس برای متن صفحه‌های اطلاعاتی؛ فقط مسیر برمی‌گردد و پنل آن را در متن می‌گذارد. */
export function useUploadPageImage() {
  return useMutation<{ path: string }, unknown, File>({
    mutationFn: async (file) => {
      const form = new FormData();
      form.append("file", file);

      return (await api.post<{ path: string }>("/admin/settings/page-image", form)).data;
    },
  });
}
