import type { MetadataRoute } from "next";

import { serverGet, siteUrl } from "@/lib/api/server";
import type { ShopBrand, ShopCard, ShopCategory } from "@/lib/api/shop";

export const revalidate = 3600;

/**
 * نقشه سایت از روی خود API ساخته می‌شود (دسته‌ها و کالاهای هر دسته). اگر API
 * در دسترس نباشد، فقط صفحه‌های ثابت برمی‌گردد.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = siteUrl();
  const entries: MetadataRoute.Sitemap = [
    { url: `${base}/`, changeFrequency: "daily", priority: 1 },
    { url: `${base}/categories`, changeFrequency: "weekly", priority: 0.6 },
  ];

  // صفحه‌های اطلاعاتیِ دارای متن (درباره ما، قوانین، …).
  const brand = await serverGet<{ brand: ShopBrand }>("/shop/brand");
  for (const page of brand?.data?.brand.pages ?? []) {
    entries.push({
      url: `${base}/${page.slug}`,
      changeFrequency: "monthly",
      priority: 0.3,
    });
  }

  const categories = await serverGet<{ categories: ShopCategory[] }>("/shop/categories");
  if (categories?.data == null) return entries;

  const seen = new Set<string>();

  for (const category of categories.data.categories) {
    entries.push({
      url: `${base}/categories/${encodeURIComponent(category.slug)}`,
      changeFrequency: "daily",
      priority: 0.7,
    });

    let lastPage = 1;

    for (let page = 1; page <= Math.min(lastPage, 20); page++) {
      const result = await serverGet<{ items: ShopCard[] }>(
        `/shop/categories/${encodeURIComponent(category.slug)}`,
        { page },
      );
      if (result?.data == null) break;

      lastPage = Number(result.meta?.last_page ?? 1);

      for (const item of result.data.items) {
        const path = `${item.type === "package" ? "packages" : "products"}/${encodeURIComponent(item.slug)}`;
        if (seen.has(path)) continue;
        seen.add(path);
        entries.push({
          url: `${base}/${path}`,
          changeFrequency: "weekly",
          priority: 0.8,
        });
      }
    }
  }

  return entries;
}
