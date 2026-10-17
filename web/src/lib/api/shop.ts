/**
 * نوع‌ها و hookهای کاتالوگ عمومی فروشگاه.
 *
 * مبالغ همه ریال و عدد صحیح‌اند؛ تبدیل به تومان فقط در لحظه نمایش.
 *
 * هیچ قیمتی اینجا حساب نمی‌شود. قیمت گروه مشتری و پله و جشنواره همه
 * سمت سرور حل شده‌اند و فرانت فقط `unit_price_rial` و
 * `compare_at_rial` را نشان می‌دهد — دو جا حساب کردن یعنی روزی دو عدد
 * مختلف.
 *
 * @see api/app/Http/Controllers/Api/V1/Shop/CatalogController.php
 * @see docs/SPEC.md بخش ۱۸
 */

import { keepPreviousData, useQuery } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export type ItemType = "product" | "package";

export interface ShopImage {
  url: string;
  thumb_url: string;
  alt: string | null;
  width?: number | null;
  height?: number | null;
  is_primary?: boolean;
}

/**
 * قیمت چکی؛ فقط برای مشتری وارد‌شده‌ی گروهِ مجاز و بدون چک برگشتیِ
 * تسویه‌نشده می‌آید (برای مهمان و بقیه null یا غایب است).
 * قیمت به ازای **واحد پایه** است.
 */
export interface ChequePrice {
  unit_price_rial: number;
  /** حداکثر مدت چک به روز. */
  max_cheque_days: number | null;
  price_source: string;
}

/** کارت کالا — همان چیزی که هر فهرست فروشگاه نشان می‌دهد. */
export interface ShopCard {
  id: number;
  type: ItemType;
  name: string;
  slug: string;
  unit_price_rial: number;
  /** قیمت خط‌خورده، یا null اگر چیزی برای خط زدن نیست. */
  compare_at_rial: number | null;
  price_source: string;
  cheque_price?: ChequePrice | null;
  is_available: boolean;
  image: ShopImage | null;
  unit_name: string | null;
  /** محتویات پکیج؛ برای کالای تکی null. */
  contents?: { name: string; qty: number }[] | null;
}

export interface ShopCategory {
  id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  description: string | null;
  image: ShopImage | null;
}

export interface ShopBrand {
  name: string;
  tagline: string | null;
  phone: string | null;
  address: string | null;
  primary_color: string | null;
  /** رنگ تم فروشگاه؛ خالی یعنی پیش‌فرض. */
  shop_color: string | null;
  admin_color: string | null;
}

export interface ShopFilter {
  key: string;
  name: string;
  type: string;
  options: string[] | null;
  unit_label: string | null;
}

export interface SalesUnitOption {
  unit_id: number | null;
  name: string | null;
  factor: number;
}

export interface ShopProduct {
  id: number;
  type: "product";
  name: string;
  slug: string;
  description: string | null;
  brand: string | null;
  category: { name: string; slug: string } | null;
  unit_name: string | null;
  sales_units: SalesUnitOption[];
  unit_price_rial: number;
  compare_at_rial: number | null;
  price_source: string;
  cheque_price?: ChequePrice | null;
  is_tax_exempt: boolean;
  is_available: boolean;
  /** عدد دقیق فقط در صفحه محصول می‌آید. */
  available_qty: number;
  credit_per_unit_rial: number | null;
  limits: { remaining_this_month: number | null };
  gallery: ShopImage[];
  attributes: { rows?: { name: string; value: unknown; unit_label: string | null }[] };
  notes: { title: string; body: string }[];
  festival_ends_at: string | null;
  rating: { average: number; count: number };
  is_wishlisted: boolean;
  /** اگر سرور پله‌های قیمت را بفرستد، جعبه خرید جمع را با آن‌ها حساب می‌کند. */
  price_tiers?: { min_qty: number; unit_price_rial: number }[];
}

export interface ShopPackage {
  id: number;
  type: "package";
  name: string;
  slug: string;
  description: string | null;
  unit_price_rial: number;
  compare_at_rial: number | null;
  price_source: string;
  cheque_price?: ChequePrice | null;
  is_available: boolean;
  available_qty: number;
  credit_per_unit_rial: number | null;
  limits: { remaining_this_month: number | null };
  gallery: ShopImage[];
  items: {
    product_name: string;
    product_slug: string;
    unit_name: string | null;
    qty: number;
    catalog_price_rial: number;
    price_in_package_rial: number | null;
  }[];
  notes: { title: string; body: string }[];
  festival_ends_at: string | null;
  rating: { average: number; count: number };
}

export interface FestivalSection {
  is_visible: boolean;
  items: {
    id: number;
    type: ItemType;
    name: string;
    slug: string;
    unit_price_rial: number;
    compare_at_rial: number | null;
    discount_rial: number;
    ends_at: string | null;
  }[];
  ends_at: string | null;
}

/**
 * مرتب‌سازی فهرست.
 *
 * `price_asc` و `price_desc` **همیشه در دسترس نیستند**: قیمت ستون
 * دیتابیس نیست و سرور برای مرتب کردن باید کل مجموعه فیلترشده را
 * قیمت‌گذاری کند. برای دسته‌ای بزرگ‌تر از سقف، سرور این دو را از فهرست
 * `sorts` بیرون می‌گذارد و فرانت هم نشانشان نمی‌دهد.
 */
export type SortKey = "newest" | "name" | "price_asc" | "price_desc";

export const SORT_LABELS: Record<SortKey, string> = {
  newest: "تازه‌ترین",
  name: "بر اساس نام",
  price_asc: "ارزان‌ترین",
  price_desc: "گران‌ترین",
};

export type CategoryFilters = {
  /** `attr[voltage]=۲۲۰` — فقط مشخصه‌های «قابل فیلتر» اعمال می‌شوند. */
  attr?: Record<string, string>;
  page?: number;
  sort?: SortKey;
};

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const shopKeys = {
  brand: ["shop", "brand"] as const,
  home: ["shop", "home"] as const,
  categories: ["shop", "categories"] as const,
  category: (slug: string, filters: CategoryFilters) =>
    ["shop", "category", slug, filters] as const,
  product: (slug: string) => ["shop", "product", slug] as const,
  package: (slug: string) => ["shop", "package", slug] as const,
  search: (term: string) => ["shop", "search", term] as const,
  suggest: (term: string) => ["shop", "suggest", term] as const,
  festival: ["shop", "festival"] as const,
  chequeTerms: ["shop", "cheque", "terms"] as const,
  cheque: (page: number, perPage: number) => ["shop", "cheque", page, perPage] as const,
};

/* ─── خواندن ─────────────────────────────────────────────────────────── */

export function useBrand() {
  return useQuery({
    queryKey: shopKeys.brand,
    // نام و رنگ فروشگاه هر روز عوض نمی‌شوند؛ هدر در همه صفحه‌ها همین را
    // می‌خواهد و نباید در هر جابجایی دوباره گرفته شود.
    staleTime: 10 * 60_000,
    queryFn: async () => (await api.get<{ brand: ShopBrand }>("/shop/brand")).data.brand,
  });
}

export function useHome() {
  return useQuery({
    queryKey: shopKeys.home,
    queryFn: async () =>
      (
        await api.get<{
          categories: ShopCategory[];
          newest: ShopCard[];
          packages: ShopCard[];
        }>("/shop/home")
      ).data,
  });
}

export function useShopCategories() {
  return useQuery({
    queryKey: shopKeys.categories,
    staleTime: 5 * 60_000,
    queryFn: async () =>
      (await api.get<{ categories: ShopCategory[] }>("/shop/categories")).data.categories,
  });
}

export type CategoryPageData = {
  category: ShopCategory;
  filters: ShopFilter[];
  items: ShopCard[];
  sorts: SortKey[];
  sort: SortKey;
  meta: ApiMeta;
};

export function useCategoryPage(
  slug: string,
  filters: CategoryFilters,
  initialData?: CategoryPageData,
) {
  return useQuery({
    queryKey: shopKeys.category(slug, filters),
    placeholderData: keepPreviousData,
    initialData,
    initialDataUpdatedAt: initialData === undefined ? undefined : 0,
    queryFn: async () => {
      // `attr` یک شیء است و کلاینت فقط مقدار ساده می‌گیرد، پس به
      // `attr[key]=value` باز می‌شود.
      const query: Record<string, string | number | undefined> = {
        page: filters.page,
        sort: filters.sort,
      };

      for (const [key, value] of Object.entries(filters.attr ?? {})) {
        if (value !== "") query[`attr[${key}]`] = value;
      }

      const result = await api.get<{
        category: ShopCategory;
        filters: ShopFilter[];
        items: ShopCard[];
        sorts: SortKey[];
        sort: SortKey;
      }>(`/shop/categories/${encodeURIComponent(slug)}`, { query });

      return { ...result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useShopProduct(slug: string, initialData?: ShopProduct) {
  return useQuery({
    queryKey: shopKeys.product(slug),
    initialData,
    // داده سرور برای مهمان گرفته شده؛ همان لحظه دوباره با نشست کاربر گرفته شود.
    initialDataUpdatedAt: initialData === undefined ? undefined : 0,
    queryFn: async () =>
      (
        await api.get<{ product: ShopProduct }>(
          `/shop/products/${encodeURIComponent(slug)}`,
        )
      ).data.product,
  });
}

export function useShopPackage(slug: string, initialData?: ShopPackage) {
  return useQuery({
    queryKey: shopKeys.package(slug),
    initialData,
    initialDataUpdatedAt: initialData === undefined ? undefined : 0,
    queryFn: async () =>
      (
        await api.get<{ package: ShopPackage }>(
          `/shop/packages/${encodeURIComponent(slug)}`,
        )
      ).data.package,
  });
}

export function useShopSearch(term: string) {
  return useQuery({
    queryKey: shopKeys.search(term),
    enabled: term.trim() !== "",
    queryFn: async () =>
      (
        await api.get<{ term: string; items: ShopCard[] }>("/shop/search", {
          query: { q: term },
        })
      ).data,
  });
}

export type SearchSuggestion = {
  id: number;
  name: string;
  slug: string;
  thumb_url: string | null;
};

/**
 * پیشنهاد محصول هنگام تایپ. فقط پنج کالای سبک؛ بدون قیمت.
 *
 * عبارت باید از بیرون **با تأخیر** (debounce) بیاید تا به ازای هر حرف
 * درخواستی نرود، و زیر دو حرف اصلاً درخواستی نیست.
 */
export function useSearchSuggest(term: string) {
  const clean = term.trim();

  return useQuery({
    queryKey: shopKeys.suggest(clean),
    enabled: clean.length >= 2,
    staleTime: 60_000,
    queryFn: async ({ signal }) =>
      (
        await api.get<{ products: SearchSuggestion[] }>("/shop/search/suggest", {
          query: { q: clean },
          signal,
        })
      ).data.products,
  });
}

export function useFestival() {
  return useQuery({
    queryKey: shopKeys.festival,
    queryFn: async () => (await api.get<FestivalSection>("/shop/festival")).data,
  });
}

/**
 * کالاهای قابل خرید چکی.
 *
 * **فهرست را همه می‌گیرند؛ قیمت را نه.** `can_see_prices` می‌گوید
 * عددهای چکی در پاسخ هست یا نه، و `signed_in` سه حالت را از هم جدا
 * می‌کند: مهمان باید وارد شود، واردشدهٔ بدون اجازه باید شرایط را
 * بخواند، و واردشدهٔ مجاز قیمت می‌بیند. کار بعدیِ کاربر در هر سه فرق
 * دارد، پس یک پرچم برای هر سه کافی نبود.
 *
 * `is_visible` فقط یعنی اصلاً کالای چکی‌ای وجود دارد.
 *
 * همین یک هوک هم نوار صفحه اصلی را می‌دهد و هم صفحه فهرست کامل؛ فرقشان
 * `perPage` است.
 */
export function useChequeItems(page = 1, perPage = 12) {
  return useQuery({
    queryKey: shopKeys.cheque(page, perPage),
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<{
        is_visible: boolean;
        can_see_prices: boolean;
        signed_in: boolean;
        items: ShopCard[];
      }>("/shop/cheque", { query: { page, per_page: perPage } });

      return { ...result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

/** یک پلهٔ وفاداری، همان‌طور که صفحهٔ شرایط چک می‌خواهدش. */
export interface ChequeLevel {
  id: number;
  name: string;
  min_points: number;
  cheque_limit_rial: number;
  /** کمترین خریدی که به این پله می‌رساند؛ null یعنی امتیازدهی خاموش است. */
  purchase_rial: number | null;
}

export interface ChequeTerms {
  points_per_million_rial: number;
  levels: ChequeLevel[];
  me: {
    points: number;
    level: { name: string; min_points: number };
    next_level: {
      name: string;
      min_points: number;
      cheque_limit_rial: number;
      points_to_go: number;
      purchase_to_go_rial: number | null;
    } | null;
    cheque_limit_rial: number;
    cheque_used_rial: number;
    cheque_available_rial: number;
    eligible: boolean;
    reason: string | null;
    reason_label: string | null;
    group_allows_cheque: boolean;
    has_override: boolean;
  } | null;
}

/**
 * شرایط خرید چکی.
 *
 * برای مهمان هم جواب می‌دهد (با `me: null`)، چون صفحهٔ شرایط دقیقاً
 * همان جایی است که مهمان باید بفهمد ثبت‌نام به چه دردش می‌خورد.
 */
export function useChequeTerms() {
  return useQuery({
    queryKey: shopKeys.chequeTerms,
    staleTime: 60_000,
    queryFn: async () => (await api.get<ChequeTerms>("/shop/cheque/terms")).data,
  });
}

/** آدرس صفحه یک کالا؛ محصول و پکیج مسیر جدا دارند. */
export function itemHref(item: { type: ItemType; slug: string }): string {
  const base = item.type === "package" ? "/packages" : "/products";

  return `${base}/${encodeURIComponent(item.slug)}`;
}
