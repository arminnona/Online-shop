import localFont from "next/font/local";

/**
 * فونت صحرا (Sahel) از روی خود سرور بارگذاری می‌شود.
 *
 * هیچ منبع خارجی (فونت، CDN، آنالیتیکس) در زمان اجرا بارگذاری نمی‌شود،
 * پس `next/font/google` استفاده نمی‌کنیم. صحرا فایل وزن‌متغیر کامل
 * (با حروف لاتین) ندارد؛ پنج وزن ثابتش در مخزن است و مرورگر برای وزن‌های
 * میانی (۵۰۰ و ۸۰۰) نزدیک‌ترین را برمی‌دارد.
 *
 * مجوز: SIL OFL (`src/fonts/Sahel-OFL.txt`).
 *
 * @see docs/SPEC.md بخش ۲۰ — docs/ARCHITECTURE.md بخش ۸
 */
export const sahel = localFont({
  src: [
    { path: "../fonts/Sahel-Light.woff2", weight: "300", style: "normal" },
    { path: "../fonts/Sahel-Regular.woff2", weight: "400", style: "normal" },
    { path: "../fonts/Sahel-SemiBold.woff2", weight: "600", style: "normal" },
    { path: "../fonts/Sahel-Bold.woff2", weight: "700", style: "normal" },
    { path: "../fonts/Sahel-Black.woff2", weight: "900", style: "normal" },
  ],
  variable: "--font-sahel",
  display: "swap",
  // تا وقتی فونت نرسیده، متن با فونت سیستم دیده شود، نه جای خالی
  fallback: ["system-ui", "Tahoma", "sans-serif"],
  preload: true,
});
