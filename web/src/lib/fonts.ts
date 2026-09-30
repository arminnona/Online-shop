import localFont from "next/font/local";

/**
 * فونت وزیرمتن از روی خود سرور بارگذاری می‌شود.
 *
 * هیچ منبع خارجی (فونت، CDN، آنالیتیکس) در زمان اجرا بارگذاری نمی‌شود،
 * پس `next/font/google` استفاده نمی‌کنیم. فایل وزن‌متغیر در مخزن است و
 * همه وزن‌های ۱۰۰ تا ۹۰۰ را پوشش می‌دهد.
 *
 * @see docs/SPEC.md بخش ۲۰ — docs/ARCHITECTURE.md بخش ۸
 */
export const vazirmatn = localFont({
  src: "../fonts/Vazirmatn-Variable.woff2",
  variable: "--font-vazirmatn",
  weight: "100 900",
  style: "normal",
  display: "swap",
  // تا وقتی فونت نرسیده، متن با فونت سیستم دیده شود، نه جای خالی
  fallback: ["system-ui", "Tahoma", "sans-serif"],
  preload: true,
});
