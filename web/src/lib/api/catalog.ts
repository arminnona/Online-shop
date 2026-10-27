/**
 * نوع‌ها و hookهای کاتالوگ.
 *
 * نوع‌ها با resourceهای بک‌اند یکی هستند. مبالغ همه ریال و عدد صحیح‌اند؛
 * تبدیل به تومان فقط در لحظه نمایش.
 *
 * @see api/app/Http/Resources — docs/ARCHITECTURE.md بخش ۵
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";
import type { MediaItem } from "@/lib/api/media";

/* ─── نوع‌ها ─────────────────────────────────────────────────────────── */

export type ItemStatus = "draft" | "active" | "hidden" | "archived";
export type OutOfStockBehavior = "hide" | "show_label";
export type AttributeTypeName = "text" | "number" | "select" | "multiselect" | "boolean";

export interface Category {
  id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  description: string | null;
  sort: number;
  is_active: boolean;
  products_count?: number;
  media?: MediaItem[];
  /** فهرست‌ها فقط همین را می‌گیرند، نه گالری کامل. */
  primary_image?: MediaItem | null;
}

export interface AttributeDefinition {
  id: number;
  category_id: number;
  name: string;
  key: string;
  type: AttributeTypeName;
  type_label: string;
  options: string[] | null;
  unit_label: string | null;
  is_required: boolean;
  is_filterable: boolean;
  sort: number;
  is_inherited: boolean | null;
}

export interface Unit {
  id: number;
  name: string;
  symbol: string | null;
  sort: number;
}

export interface SalesUnit {
  unit_id: number;
  unit_name: string | null;
  factor: number;
}

/** یک یادداشت آزاد کالا: عنوانی که ادمین خودش می‌نویسد و توضیحش. */
export interface ItemNote {
  title: string;
  body: string;
}

export interface Product {
  id: number;
  sku: string;
  name: string;
  slug: string;
  description: string | null;
  /** یک خط زیر نام کالا در «لیست کالا». */
  price_list_note: string | null;
  category_id: number | null;
  category_name?: string;
  status: ItemStatus;
  status_label: string;
  out_of_stock_behavior: OutOfStockBehavior;
  is_tax_exempt: boolean;
  unit_id: number | null;
  unit_name?: string;
  base_price_rial: number;
  /** قیمت پایه چکی و مدتش؛ هر دو خالی یعنی قیمت چکی ندارد. */
  base_cheque_price_rial: number | null;
  base_cheque_max_days: number | null;
  /** طرح چک: خاموش، پیش‌فرض تنظیمات یا دستی */
  cheque_mode?: "off" | "default" | "manual";
  cheque_points?: { day: number; percent: number }[];
  /** گام انتخاب مدت؛ null یعنی گام تنظیمات */
  cheque_step?: number | null;
  credit_cap_per_unit_rial: number | null;
  allocation_strategy: string;
  reserved_for_packages: number;
  low_stock_threshold: number;
  attributes: Record<string, unknown>;
  notes: ItemNote[];
  irc_code: string | null;
  brand_id: number | null;
  brand?: { id: number; name: string } | null;
  origin_country: string | null;
  visible_group_ids?: number[];
  sales_units?: SalesUnit[];
  media?: MediaItem[];
  /** فهرست‌ها فقط همین را می‌گیرند، نه گالری کامل. */
  primary_image?: MediaItem | null;
}

/** برند در پنل ادمین (کنار دسته‌ها و مشخصات). */
export interface Brand {
  id: number;
  name: string;
  name_en: string | null;
  slug: string;
  country: string | null;
  description: string | null;
  is_active: boolean;
  sort: number;
  products_count: number;
  logo: { url: string; thumb_url: string } | null;
}

export interface PackageItem {
  product_id: number;
  product_name: string | null;
  product_sku: string | null;
  base_price_rial: number | null;
  is_tax_exempt: boolean | null;
  qty: number;
  manual_share_bp: number | null;
}

export interface Package {
  id: number;
  sku: string;
  name: string;
  slug: string;
  description: string | null;
  status: ItemStatus;
  status_label: string;
  out_of_stock_behavior: OutOfStockBehavior;
  base_price_rial: number;
  base_cheque_price_rial: number | null;
  base_cheque_max_days: number | null;
  cheque_mode?: "off" | "default" | "manual";
  cheque_points?: { day: number; percent: number }[];
  cheque_step?: number | null;
  credit_cap_per_unit_rial: number | null;
  share_mode: "auto" | "manual";
  share_mode_label: string;
  notes: ItemNote[];
  items?: PackageItem[];
  visible_group_ids?: number[];
  media?: MediaItem[];
  /** فهرست‌ها فقط همین را می‌گیرند، نه گالری کامل. */
  primary_image?: MediaItem | null;
  /** ظرفیت ستون دیتابیس نیست؛ سرور هر بار حسابش می‌کند. */
  capacity?: number;
}

export interface SharePreviewRow {
  product_id: number;
  gross_rial: number;
  net_rial: number;
  vat_rial: number;
  is_tax_exempt: boolean;
}

export interface LabelledValue {
  value: string;
  label: string;
}

/* ─── کلیدهای کش ─────────────────────────────────────────────────────── */

export const catalogKeys = {
  categories: ["catalog", "categories"] as const,
  brands: ["catalog", "brands"] as const,
  category: (id: number) => ["catalog", "categories", id] as const,
  attributes: (categoryId: number) =>
    ["catalog", "categories", categoryId, "attributes"] as const,
  attributeTypes: ["catalog", "attribute-types"] as const,
  units: ["catalog", "units"] as const,
  products: (filters: ProductFilters) => ["catalog", "products", filters] as const,
  product: (id: number) => ["catalog", "products", id] as const,
  productFormOptions: (categoryId?: number) =>
    ["catalog", "products", "form-options", categoryId ?? null] as const,
  packages: (filters: PackageFilters) => ["catalog", "packages", filters] as const,
  package: (id: number) => ["catalog", "packages", id] as const,
  packageFormOptions: ["catalog", "packages", "form-options"] as const,
};

/* ─── دسته‌ها ────────────────────────────────────────────────────────── */

export function useCategories() {
  return useQuery({
    queryKey: catalogKeys.categories,
    queryFn: async () => (await api.get<Category[]>("/admin/categories")).data,
  });
}

export function useCategoryAttributes(categoryId: number | null) {
  return useQuery({
    queryKey: catalogKeys.attributes(categoryId ?? 0),
    enabled: categoryId !== null,
    queryFn: async () =>
      (
        await api.get<{
          own: AttributeDefinition[];
          inherited: AttributeDefinition[];
          effective: AttributeDefinition[];
        }>(`/admin/categories/${categoryId}/attributes`)
      ).data,
  });
}

export function useAttributeTypes() {
  return useQuery({
    queryKey: catalogKeys.attributeTypes,
    // فهرست ثابتی است و در طول نشست عوض نمی‌شود.
    staleTime: Infinity,
    queryFn: async () =>
      (
        await api.get<
          { value: AttributeTypeName; label: string; needs_options: boolean }[]
        >("/admin/attribute-types")
      ).data,
  });
}

/* ─── محصول ──────────────────────────────────────────────────────────── */

/** فیلترهای فهرست محصول. با نوع `query` کلاینت سازگار است. */
export type ProductFilters = {
  q?: string;
  category_id?: number;
  status?: ItemStatus;
  page?: number;
};

export function useProducts(filters: ProductFilters) {
  return useQuery({
    queryKey: catalogKeys.products(filters),
    queryFn: async () => {
      const result = await api.get<Product[]>("/admin/products", {
        query: { ...filters },
      });
      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useProduct(id: number | null) {
  return useQuery({
    queryKey: catalogKeys.product(id ?? 0),
    enabled: id !== null,
    queryFn: async () =>
      (
        await api.get<{
          product: Product;
          attribute_definitions: AttributeDefinition[];
        }>(`/admin/products/${id}`)
      ).data,
  });
}

export function useProductFormOptions(categoryId?: number) {
  return useQuery({
    queryKey: catalogKeys.productFormOptions(categoryId),
    queryFn: async () =>
      (
        await api.get<{
          statuses: LabelledValue[];
          out_of_stock_behaviors: LabelledValue[];
          allocation_strategies: LabelledValue[];
          attribute_definitions: AttributeDefinition[];
          customer_groups: { id: number; name: string }[];
        }>("/admin/products/form-options", {
          query: categoryId === undefined ? undefined : { category_id: categoryId },
        })
      ).data,
  });
}

export function useUnits() {
  return useQuery({
    queryKey: catalogKeys.units,
    queryFn: async () => (await api.get<Unit[]>("/admin/units")).data,
  });
}

/* ─── پکیج ───────────────────────────────────────────────────────────── */

/** فیلترهای فهرست پکیج. */
export type PackageFilters = {
  q?: string;
  status?: ItemStatus;
  page?: number;
};

export function usePackages(filters: PackageFilters) {
  return useQuery({
    queryKey: catalogKeys.packages(filters),
    queryFn: async () => {
      const result = await api.get<Package[]>("/admin/packages", {
        query: { ...filters },
      });
      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function usePackage(id: number | null) {
  return useQuery({
    queryKey: catalogKeys.package(id ?? 0),
    enabled: id !== null,
    queryFn: async () =>
      (
        await api.get<{
          package: Package;
          capacity: number;
          share_preview: SharePreviewRow[];
        }>(`/admin/packages/${id}`)
      ).data,
  });
}

export function usePackageFormOptions() {
  return useQuery({
    queryKey: catalogKeys.packageFormOptions,
    staleTime: Infinity,
    queryFn: async () =>
      (
        await api.get<{
          statuses: LabelledValue[];
          share_modes: LabelledValue[];
          customer_groups: { id: number; name: string }[];
        }>("/admin/packages/form-options")
      ).data,
  });
}

/* ─── نوشتن ──────────────────────────────────────────────────────────── */

/**
 * mutation که بعد از موفقیت، شاخه‌ای از کش را باطل می‌کند.
 *
 * بدون این، فهرست بعد از ذخیره همان داده قبلی را نشان می‌داد و کاربر
 * فکر می‌کرد تغییرش ثبت نشده است.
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

export type CategoryInput = {
  name: string;
  parent_id: number | null;
  slug?: string;
  description?: string | null;
  sort?: number;
  is_active?: boolean;
};

export function useSaveCategory(id: number | null) {
  return useInvalidatingMutation<CategoryInput, { category: Category }>(
    async (input) => {
      const result =
        id === null
          ? await api.post<{ category: Category }>("/admin/categories", input)
          : await api.put<{ category: Category }>(`/admin/categories/${id}`, input);

      return result.data;
    },
    [catalogKeys.categories],
  );
}

export function useDeleteCategory() {
  return useInvalidatingMutation<number, void>(
    async (id) => {
      await api.delete(`/admin/categories/${id}`);
    },
    [catalogKeys.categories],
  );
}

/* ─── برندها ─────────────────────────────────────────────────────────── */

export function useBrands() {
  return useQuery({
    queryKey: catalogKeys.brands,
    queryFn: async () =>
      (await api.get<{ brands: Brand[] }>("/admin/brands")).data.brands,
  });
}

export type BrandInput = {
  name: string;
  name_en?: string | null;
  slug?: string;
  country?: string | null;
  description?: string | null;
  sort?: number;
  is_active?: boolean;
};

export function useSaveBrand(id: number | null) {
  return useInvalidatingMutation<BrandInput, { brand: Brand }>(
    async (input) => {
      const result =
        id === null
          ? await api.post<{ brand: Brand }>("/admin/brands", input)
          : await api.put<{ brand: Brand }>(`/admin/brands/${id}`, input);

      return result.data;
    },
    [catalogKeys.brands],
  );
}

export function useDeleteBrand() {
  return useInvalidatingMutation<number, void>(
    async (id) => {
      await api.delete(`/admin/brands/${id}`);
    },
    [catalogKeys.brands, ["catalog", "products"]],
  );
}

export function useReorderCategories() {
  return useInvalidatingMutation<{ id: number; sort: number }[], void>(
    async (items) => {
      await api.post("/admin/categories/reorder", { items });
    },
    [catalogKeys.categories],
  );
}

export type AttributeInput = {
  name: string;
  key?: string;
  type: AttributeTypeName;
  options?: string[] | null;
  unit_label?: string | null;
  is_required?: boolean;
  is_filterable?: boolean;
  sort?: number;
};

export function useSaveAttribute(categoryId: number, attributeId: number | null) {
  return useInvalidatingMutation<AttributeInput, { attribute: AttributeDefinition }>(
    async (input) => {
      const path =
        attributeId === null
          ? `/admin/categories/${categoryId}/attributes`
          : `/admin/categories/${categoryId}/attributes/${attributeId}`;

      const result =
        attributeId === null
          ? await api.post<{ attribute: AttributeDefinition }>(path, input)
          : await api.put<{ attribute: AttributeDefinition }>(path, input);

      return result.data;
    },
    [catalogKeys.attributes(categoryId)],
  );
}

export function useDeleteAttribute(categoryId: number) {
  return useInvalidatingMutation<number, void>(
    async (attributeId) => {
      await api.delete(`/admin/categories/${categoryId}/attributes/${attributeId}`);
    },
    [catalogKeys.attributes(categoryId)],
  );
}

export type ProductInput = Record<string, unknown>;

export function useSaveProduct(id: number | null) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: ProductInput) => {
      const result =
        id === null
          ? await api.post<{ product: Product }>("/admin/products", input)
          : await api.put<{ product: Product }>(`/admin/products/${id}`, input);

      return result.data;
    },
    onSuccess: (data) => {
      void queryClient.invalidateQueries({ queryKey: ["catalog", "products"] });
      queryClient.setQueryData(catalogKeys.product(data.product.id), (old: unknown) =>
        old === undefined ? old : { ...(old as object), product: data.product },
      );
    },
  });
}

/** ستون‌هایی که ویرایش گروهی عوض می‌کند؛ هر کلید نبودنش یعنی «دست نزن». */
export interface BulkChanges {
  status?: ItemStatus;
  category_id?: number | null;
  is_tax_exempt?: boolean;
  out_of_stock_behavior?: OutOfStockBehavior;
  low_stock_threshold?: number;
  allocation_strategy?: string;
  visible_group_ids?: number[];
}

export interface BulkResult {
  changed: number[];
  /** محصولی که تغییر ناقصش می‌کرد: رد شد و دلیلش اینجاست. */
  skipped: { id: number; name: string; reason: string }[];
}

/**
 * ویرایش گروهی.
 *
 * پاسخ هم تغییریافته‌ها را می‌دهد و هم رد‌شده‌ها را با دلیل، چون
 * «انتشار گروهی» می‌تواند به پیش‌نویس ناقص بخورد و نیمه‌اعمال نمی‌شود.
 */
export function useBulkEditProducts() {
  const queryClient = useQueryClient();

  return useMutation<BulkResult, unknown, { ids: number[]; changes: BulkChanges }>({
    mutationFn: async ({ ids, changes }) =>
      (await api.post<BulkResult>("/admin/products/bulk", { ids, changes })).data,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["catalog"] });
    },
  });
}

/**
 * تغییر وضعیت یک محصول، بدون باز کردن فرم.
 *
 * فیلد «وضعیت» از فرم برداشته شد (فرم فقط «پیش‌نویس» یا «انتشار» دارد)،
 * پس فهرست باید راه تغییرش را داشته باشد. فقط همین یک فیلد فرستاده
 * می‌شود و بقیه ستون‌ها دست‌نخورده می‌مانند.
 */
export function useChangeProductStatus() {
  return useInvalidatingMutation<
    { id: number; status: ItemStatus },
    { product: Product }
  >(
    async ({ id, status }) =>
      (await api.put<{ product: Product }>(`/admin/products/${id}`, { status })).data,
    [["catalog", "products"]],
  );
}

export function useArchiveProduct() {
  return useInvalidatingMutation<number, { product: Product }>(
    async (id) => (await api.delete<{ product: Product }>(`/admin/products/${id}`)).data,
    [["catalog", "products"]],
  );
}

export type PackageInput = Record<string, unknown>;

export function useSavePackage(id: number | null) {
  return useInvalidatingMutation<PackageInput, { package: Package; capacity: number }>(
    async (input) => {
      const result =
        id === null
          ? await api.post<{ package: Package; capacity: number }>(
              "/admin/packages",
              input,
            )
          : await api.put<{ package: Package; capacity: number }>(
              `/admin/packages/${id}`,
              input,
            );

      return result.data;
    },
    [["catalog", "packages"]],
  );
}

export function useArchivePackage() {
  return useInvalidatingMutation<number, { package: Package }>(
    async (id) => (await api.delete<{ package: Package }>(`/admin/packages/${id}`)).data,
    [["catalog", "packages"]],
  );
}

export type UnitInput = { name: string; symbol?: string | null; sort?: number };

export function useSaveUnit(id: number | null) {
  return useInvalidatingMutation<UnitInput, { unit: Unit }>(
    async (input) => {
      const result =
        id === null
          ? await api.post<{ unit: Unit }>("/admin/units", input)
          : await api.put<{ unit: Unit }>(`/admin/units/${id}`, input);

      return result.data;
    },
    [catalogKeys.units],
  );
}

export function useDeleteUnit() {
  return useInvalidatingMutation<number, void>(
    async (id) => {
      await api.delete(`/admin/units/${id}`);
    },
    [catalogKeys.units],
  );
}
