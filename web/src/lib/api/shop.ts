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
import type { ShopBanner } from "@/lib/api/banners";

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
  /** قیمت چکیِ یک‌ماهه (۳۰ روز یا سقف اگر کوتاه‌تر است)، برای کاشی‌ها؛ `unit_price_rial` قیمت سقف است. */
  one_month_rial?: number;
  one_month_days?: number | null;
  /** قیمت نقدِ پایهٔ قیمت چکی (بدون جشنواره)؛ فقط در صفحهٔ کالا */
  cash_unit_rial?: number | null;
  /** نقطه‌های طرح چک (روز ← درصد)؛ فقط در صفحهٔ کالا */
  points?: { day: number; percent: number }[];
  /** گام انتخاب مدت */
  step?: number;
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
  /** امکان خرید اعتباری (نشان «چک»)؛ برای همه، جدا از دیدن قیمت چکی. */
  cheque_available?: boolean;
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
  /** لوگوی سایت (همان لوگوی برچسب پست)؛ null یعنی حرف اول نام. */
  logo_url?: string | null;
  tagline: string | null;
  phone: string | null;
  /** آدرس سایت فروشنده (تنظیمات)؛ برای سرتیتر PDF. */
  website?: string | null;
  address: string | null;
  primary_color: string | null;
  /** رنگ تم فروشگاه؛ خالی یعنی پیش‌فرض. */
  shop_color: string | null;
  admin_color: string | null;
  /** صفحه‌های اطلاعاتیِ دارای متن (درباره ما، قوانین، …)، برای پابرگ. */
  pages?: ShopPageLink[];
}

export interface ShopPageLink {
  slug: string;
  title: string;
}

export interface ShopPage extends ShopPageLink {
  body: string;
  /** فقط «تماس با ما»: اطلاعات تماس فروشگاه. */
  contact: { phone: string; email: string; address: string } | null;
}

export interface ShopFilter {
  key: string;
  name: string;
  type: string;
  options: string[] | null;
  unit_label: string | null;
}

/** برند در فروشگاه: نام، نامک صفحه، کشور و لوگو. */
export interface ShopBrandInfo {
  name: string;
  name_en: string | null;
  slug: string;
  country: string | null;
  logo: { url: string; thumb_url: string } | null;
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
  /** slug خالی یعنی برند غیرفعال است و صفحه ندارد. */
  brand: (ShopBrandInfo & { slug: string | null }) | null;
  category: { name: string; slug: string } | null;
  unit_name: string | null;
  sales_units: SalesUnitOption[];
  unit_price_rial: number;
  compare_at_rial: number | null;
  price_source: string;
  cheque_price?: ChequePrice | null;
  /** امکان خرید اعتباری (نشان «چک»)؛ برای همه. */
  cheque_available?: boolean;
  /** خرید اعتباری برای این بیننده فعال است؟ (قیمت را ممکن است همه ببینند، خرید را نه) */
  cheque_can_buy?: boolean;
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
  /** امکان خرید اعتباری (نشان «چک»)؛ برای همه. */
  cheque_available?: boolean;
  /** خرید اعتباری برای این بیننده فعال است؟ */
  cheque_can_buy?: boolean;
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
    image?: ShopImage | null;
    /** امکان خرید اعتباری (نشان «چک»)؛ برای همه. */
    cheque_available?: boolean;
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
  /** فیلترهای مشترک فهرست‌ها (قیمت، برند، موجود، تخفیف، چک). */
  list?: ListFilters;
  page?: number;
  sort?: SortKey;
};

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const shopKeys = {
  brand: ["shop", "brand"] as const,
  home: ["shop", "home"] as const,
  categories: ["shop", "categories"] as const,
  brands: ["shop", "brands"] as const,
  brandPage: (slug: string, query: string) => ["shop", "brands", slug, query] as const,
  category: (slug: string, filters: CategoryFilters) =>
    ["shop", "category", slug, filters] as const,
  product: (slug: string) => ["shop", "product", slug] as const,
  package: (slug: string) => ["shop", "package", slug] as const,
  search: (term: string) => ["shop", "search", term] as const,
  suggest: (term: string) => ["shop", "suggest", term] as const,
  festival: ["shop", "festival"] as const,
  chequeTerms: ["shop", "cheque", "terms"] as const,
  cheque: (query: string) => ["shop", "cheque", query] as const,
  priceList: (params: Record<string, unknown>) => ["shop", "price-list", params] as const,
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
          banners: ShopBanner[];
          categories: ShopCategory[];
          newest: ShopCard[];
          packages: ShopCard[];
        }>("/shop/home")
      ).data,
  });
}

/** کارت تازهٔ چند کالا به همان ترتیب (`product:3`)؛ برای «بازدیدهای اخیر». */
export function useShopCards(keys: string[]) {
  const items = keys.join(",");

  return useQuery({
    queryKey: ["shop", "cards", items] as const,
    enabled: items !== "",
    placeholderData: keepPreviousData,
    queryFn: async () =>
      (await api.get<{ items: ShopCard[] }>("/shop/cards", { query: { items } })).data
        .items,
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
  /** فست‌های مشترک فهرست‌ها؛ برای دستهٔ خیلی بزرگ نمی‌آید. */
  facets?: ListFacets;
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
        ...(filters.list === undefined ? {} : listQuery({ ...filters.list, q: "" })),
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
        /** فست‌های مشترک؛ برای دستهٔ خیلی بزرگ نمی‌آید. */
        facets?: ListFacets;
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

/**
 * فست‌های یک فهرست: پخش قیمت، دسته‌ها، برندها، تعداد کلیدها و مدت‌های چک.
 *
 * هر بخش **بدون فیلتر خودش** شمرده شده (سرور، `CardFacets`)، پس با انتخاب یک
 * دسته، دسته‌های دیگر صفر نمی‌شوند و هیستوگرام روی کل پخش قیمت می‌ماند.
 */
export interface ListFacets {
  /** null یعنی قیمت در این فهرست فیلترشدنی نیست (لیست قیمت) یا کالایی نیست. */
  price: { min: number; max: number; buckets: number[] } | null;
  categories: { slug: string; name: string; count: number }[];
  brands: { name: string; count: number }[];
  counts: { in_stock: number; discounted: number; cheque: number };
  /** برای هر ماه، تعداد کالاهایی که دست‌کم آن مدت چک دارند. */
  days: { days: number; count: number }[];
}

/** فیلترهای مشترک جستجو، خرید اعتباری و لیست قیمت. قیمت‌ها به ریال. */
export interface ListFilters {
  q: string;
  category?: string;
  brands: string[];
  inStock: boolean;
  discounted: boolean;
  cheque: boolean;
  minRial?: number;
  maxRial?: number;
  minDays?: number;
  sort?: string;
  page: number;
}

/** فیلترها به پارامترهای API. */
export function listQuery(
  filters: ListFilters,
): Record<string, string | number | undefined> {
  return {
    q: filters.q.trim() || undefined,
    category: filters.category || undefined,
    brands: filters.brands.length > 0 ? filters.brands.join(",") : undefined,
    in_stock: filters.inStock ? 1 : undefined,
    discounted: filters.discounted ? 1 : undefined,
    cheque: filters.cheque ? 1 : undefined,
    min_price: filters.minRial,
    max_price: filters.maxRial,
    min_days: filters.minDays,
    sort: filters.sort,
    page: filters.page > 1 ? filters.page : undefined,
  };
}

export function useShopSearch(filters: ListFilters) {
  const query = listQuery(filters);

  return useQuery({
    queryKey: shopKeys.search(JSON.stringify(query)),
    enabled: filters.q.trim() !== "",
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<{
        term: string;
        items: ShopCard[];
        facets?: ListFacets;
      }>("/shop/search", { query });

      return { ...result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

/** برندهای فعالی که کالای قابل‌دیدن دارند. */
export function useShopBrands() {
  return useQuery({
    queryKey: shopKeys.brands,
    queryFn: async () =>
      (
        await api.get<{ brands: (ShopBrandInfo & { products_count: number })[] }>(
          "/shop/brands",
        )
      ).data.brands,
  });
}

/** صفحهٔ یک برند: کالاهایش با همان فیلترهای جستجو. */
export function useShopBrandPage(slug: string, filters: ListFilters) {
  const query = listQuery({ ...filters, q: "", brands: [] });

  return useQuery({
    queryKey: shopKeys.brandPage(slug, JSON.stringify(query)),
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<{
        brand: ShopBrandInfo & { description: string | null };
        items: ShopCard[];
        facets?: ListFacets;
      }>(`/shop/brands/${encodeURIComponent(slug)}`, { query });

      return { ...result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export type SearchSuggestion = {
  id: number;
  name: string;
  slug: string;
  thumb_url: string | null;
  /** امکان خرید اعتباری (نشان «چک»)؛ برای همه. */
  cheque?: boolean;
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
 * کالاهای قابل خرید اعتباری.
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
export function useChequeItems(page = 1, perPage = 12, filters?: ListFilters) {
  const query = {
    ...(filters === undefined ? {} : listQuery(filters)),
    page,
    per_page: perPage,
  };

  return useQuery({
    queryKey: shopKeys.cheque(JSON.stringify(query)),
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<{
        is_visible: boolean;
        can_see_prices: boolean;
        /** خرید اعتباری برای این بیننده فعال است؟ (دیدن قیمت جداست) */
        can_buy?: boolean;
        signed_in: boolean;
        items: ShopCard[];
        facets?: ListFacets;
      }>("/shop/cheque", { query });

      return { ...result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

/** یک برند در نوار بالای «لیست کالا». */
export interface PriceListBrand {
  name: string;
  slug: string | null;
  logo: { url: string; thumb_url: string } | null;
  count: number;
}

/** یک ردیف «لیست کالا». */
export interface PriceListRow {
  id: number;
  type: ItemType;
  name: string;
  slug: string;
  sku: string | null;
  /** بندانگشتی تصویر اصلی؛ null یعنی تصویری نیست. */
  image: string | null;
  /** برند ردیف (برای گروه‌بندی)؛ null برای کالای بی‌برند و پکیج. */
  brand: {
    name: string;
    /** null یعنی برند غیرفعال است و صفحه ندارد. */
    slug: string | null;
    logo: { url: string; thumb_url: string } | null;
    /** تعداد کالاهای این برند در کل فهرست فیلترشده */
    count: number;
  } | null;
  /** «توضیحات لیست» کالا (از فرم کالا)؛ null یعنی ندارد. */
  note: string | null;
  /** دستهٔ ردیف، برای عنوان سرِ هر دسته؛ null برای پکیج و کالای بی‌دسته. */
  category: { id: number; name: string } | null;
  unit_name: string | null;
  /** موجودی قابل فروش؛ ۰ یعنی ناموجود. */
  stock: number;
  cash_rial: number;
  compare_at_rial: number | null;
  cheque_available: boolean;
  /** قیمت چکی ماهانه؛ خالی اگر بیننده اجازهٔ دیدن ندارد یا کالا چکی نیست. */
  cheque: {
    max_days: number;
    months: { days: number; price_rial: number }[];
    max_price_rial: number;
  } | null;
  /** اجزای پکیج (نام و تعداد)؛ null برای کالای تکی. */
  contents: { name: string; qty: number }[] | null;
}

/**
 * «لیست کالا»: همهٔ کالاها با قیمت نقد و قیمت چکی در ماه‌های مختلف.
 * `max_months` تعداد ستون‌های ماه است؛ `can_view_cheque_prices` یعنی عددهای چکی
 * در پاسخ هست یا نه (تنظیم `cheque.price_visibility`).
 */
export function usePriceList(params: {
  q?: string;
  page?: number;
  perPage?: number;
  onlyCheque?: boolean;
  /** فیلترهای صفحهٔ لیست قیمت (دسته، برند، موجودی، چکی، مدت). */
  filters?: ListFilters;
}) {
  const query = {
    ...(params.filters === undefined ? {} : listQuery(params.filters)),
    q: params.q || params.filters?.q.trim() || undefined,
    page: params.page ?? params.filters?.page ?? 1,
    per_page: params.perPage ?? 50,
    only_cheque: params.onlyCheque ? 1 : undefined,
  };

  return useQuery({
    queryKey: shopKeys.priceList(query),
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const result = await api.get<{
        items: PriceListRow[];
        max_months: number;
        can_view_cheque_prices: boolean;
        can_buy_cheque: boolean;
        signed_in: boolean;
        facets?: ListFacets;
        /** نوار دایره‌ای برندها بالای جدول. */
        brands: PriceListBrand[];
      }>("/shop/price-list", { query });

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
 * شرایط خرید اعتباری.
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
