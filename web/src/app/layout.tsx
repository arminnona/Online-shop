import type { Metadata, Viewport } from "next";

import { QueryProvider } from "@/lib/query-provider";
import { vazirmatn } from "@/lib/fonts";
import { NavTracker } from "@/components/nav-tracker";
import { ThemeApplier } from "@/components/theme-applier";
import { THEME_BOOT_SCRIPT } from "@/lib/theme";

import "./globals.css";

/**
 * نام و توضیح فروشگاه بعداً از جدول `settings` خوانده می‌شود. تا آن موقع
 * مقدار ثابت است.
 *
 * @see docs/DECISIONS.md تصمیم ۳۴
 */
export const metadata: Metadata = {
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost"),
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
    <html
      lang="fa"
      dir="rtl"
      className={`${vazirmatn.variable} h-full antialiased`}
      suppressHydrationWarning
    >
      <head>
        {/*
          کلید روشن/تاریک برداشته شد (رنگ حالا از تنظیمات می‌آید). انتخابی که
          قبلاً در مرورگر ذخیره شده بود هم پاک می‌شود، وگرنه کسی که «تاریک»
          را زده بود بدون هیچ راهی برای برگشت در همان حالت می‌ماند.
        */}
        <script
          dangerouslySetInnerHTML={{
            __html: `try{localStorage.removeItem("shop.theme")}catch(e){}`,
          }}
        />
        {/* رنگ تم ذخیره‌شده پیش از اولین رنگ‌آمیزی؛ متن ثابت و بدون ورودی کاربر. */}
        <script dangerouslySetInnerHTML={{ __html: THEME_BOOT_SCRIPT }} />
      </head>

      <body className="flex min-h-full flex-col font-sans">
        <QueryProvider>
          <ThemeApplier />
          <NavTracker />
          {children}
        </QueryProvider>
      </body>
    </html>
  );
}
