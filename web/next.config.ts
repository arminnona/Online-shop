import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  reactCompiler: true,

  /*
   | تشخیص تغییر فایل با **نظرسنجی دوره‌ای**، نه رویداد سیستم فایل.
   |
   | کد از هاست داخل کانتینر mount می‌شود و روی ویندوز، رویداد inotify
   | از هاست به کانتینر نمی‌رسد. علامت این مشکل بدخیم است: فایل داخل
   | کانتینر عوض می‌شود، هیچ خطایی هم نیست، ولی سرور توسعه کامپایل
   | دوباره نمی‌کند و مرورگر ساعت‌ها نسخه قدیمی را نشان می‌دهد.
   |
   | این تنظیم با webpack کار می‌کند — که `npm run dev` با پرچم
   | `--webpack` اجرایش می‌کند. Turbopack آن را **نادیده می‌گیرد** و
   | روی همین mount اصلاً تغییری نمی‌بیند؛ آزمودیمش.
   |
   | فقط روی توسعه اثر دارد؛ `next build` همچنان Turbopack است و فایل
   | را یک بار می‌خواند.
   */
  watchOptions: {
    pollIntervalMs: 1000,
  },

  // برای ایمیج داکر: خروجی standalone فقط فایل‌های لازم را می‌برد.
  output: "standalone",

  // نسخه Next در هدر پاسخ فاش نشود.
  poweredByHeader: false,

  // فروشگاه عمومی است و سئو مهم است، پس آدرس‌ها باید یکتا باشند.
  trailingSlash: false,

  images: {
    // تصاویر از همین دامنه می‌آیند (Caddy روی /files سرو می‌کند).
    // هیچ منبع خارجی مجاز نیست.
    remotePatterns: [],
    formats: ["image/webp"],
  },
};

export default nextConfig;
