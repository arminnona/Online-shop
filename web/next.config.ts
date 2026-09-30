import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  reactCompiler: true,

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
