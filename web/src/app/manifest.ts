import type { MetadataRoute } from "next";

import { serverGet } from "@/lib/api/server";
import { shopColor } from "@/lib/shop-color";

/**
 * مانیفست PWA: «افزودن به صفحهٔ اصلی» روی گوشی، با نام و رنگ فروشگاه از تنظیمات.
 *
 * اگر API در دسترس نباشد، نام پیش‌فرض می‌آید و مانیفست خراب نمی‌شود.
 * نمادها فایل ثابت‌اند در `public/pwa/` (لوگوی برنامه، با ۲۰٪ حاشیهٔ امن برای maskable).
 */
export default async function manifest(): Promise<MetadataRoute.Manifest> {
  const brand = await serverGet<{
    brand: { name: string | null; tagline: string | null };
  }>("/shop/brand");

  const color = await shopColor();
  const name = brand?.data?.brand.name?.trim() || "فروشگاه تجهیزات پزشکی";
  const tagline = brand?.data?.brand.tagline?.trim();

  return {
    name,
    short_name: name.length > 14 ? name.slice(0, 14) : name,
    description: tagline || "عرضهٔ عمدهٔ تجهیزات و ملزومات پزشکی",
    lang: "fa",
    dir: "rtl",
    id: "/",
    start_url: "/",
    scope: "/",
    display: "standalone",
    orientation: "portrait",
    background_color: "#ffffff",
    theme_color: color,
    categories: ["shopping", "medical", "business"],
    // نگه داشتن نماد اپ روی اندروید: میان‌بر مستقیم به این صفحه‌ها.
    shortcuts: [
      { name: "لیست قیمت", url: "/price-list" },
      { name: "خرید اعتباری", url: "/cheque" },
      { name: "سبد خرید", url: "/cart" },
    ],
    icons: [
      { src: "/pwa/icon-192.png", sizes: "192x192", type: "image/png", purpose: "any" },
      { src: "/pwa/icon-512.png", sizes: "512x512", type: "image/png", purpose: "any" },
      {
        src: "/pwa/icon-512.png",
        sizes: "512x512",
        type: "image/png",
        purpose: "maskable",
      },
    ],
  };
}
