import type { Metadata, Viewport } from "next";

import { QueryProvider } from "@/lib/query-provider";
import { vazirmatn } from "@/lib/fonts";

import "./globals.css";

/**
 * نام و توضیح فروشگاه بعداً از جدول `settings` خوانده می‌شود. تا آن موقع
 * مقدار ثابت است.
 *
 * @see docs/DECISIONS.md تصمیم ۳۴
 */
export const metadata: Metadata = {
  title: {
    default: "فروشگاه عمده تجهیزات پزشکی",
    template: "%s | فروشگاه عمده تجهیزات پزشکی",
  },
  description:
    "خرید عمده تجهیزات پزشکی با قیمت‌گذاری بر اساس گروه مشتری و پکیج‌های وابسته به موجودی.",
  // سایت روی سرور ایران است و به منبع خارجی وصل نمی‌شود
  robots: { index: true, follow: true },
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  // سایت برای موبایل طراحی می‌شود و به‌صورت PWA قابل نصب است
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#0b1f3a" },
    { media: "(prefers-color-scheme: dark)", color: "#07142a" },
  ],
};

// نوع را صریح می‌نویسیم، نه LayoutProps تولیدشده: تا `tsc --noEmit` در CI
// بدون اجرای build هم کار کند.
export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="fa" dir="rtl" className={`${vazirmatn.variable} h-full antialiased`}>
      <body className="flex min-h-full flex-col font-sans">
        <QueryProvider>{children}</QueryProvider>
      </body>
    </html>
  );
}
