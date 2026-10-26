import type { Metadata, Viewport } from "next";

import { serverGet } from "@/lib/api/server";
import { QueryProvider } from "@/lib/query-provider";
import { sahel } from "@/lib/fonts";
import { shade, shopColor } from "@/lib/shop-color";
import { NavTracker } from "@/components/nav-tracker";
import { SwRegister } from "@/components/pwa/sw-register";
import { ThemeApplier } from "@/components/theme-applier";
import { THEME_BOOT_SCRIPT } from "@/lib/theme";

import "./globals.css";

/**
 * نام و توضیح فروشگاه بعداً از جدول `settings` خوانده می‌شود. تا آن موقع
 * مقدار ثابت است.
 *
 * @see docs/DECISIONS.md تصمیم ۳۴
 */
const baseMetadata: Metadata = {
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost"),
  title: {
    default: "فروشگاه عمده تجهیزات پزشکی",
    template: "%s | فروشگاه عمده تجهیزات پزشکی",
  },
  description:
    "خرید عمده تجهیزات پزشکی با قیمت‌گذاری بر اساس گروه مشتری و پکیج‌های وابسته به موجودی.",
  // `robots` عمداً اینجا نیست: بی تگ، صفحه قابل ایندکس است. تگ صریح
  // «index, follow» کنار `noindex`ی می‌نشست که Next برای صفحهٔ ۴۰۴ِ
  // استریم‌شده (کالای ناموجود) اضافه می‌کند، و دو دستور متضاد می‌شد.
  icons: { apple: "/pwa/icon-180.png" },
  formatDetection: { telephone: false },
};

/**
 * آیفون مانیفست را برای نام و حالت تمام‌صفحه نمی‌خواند؛ این‌ها را با تگ‌های
 * `apple-mobile-web-app-*` می‌خواهد. نام زیر نماد همان نام کوتاه مانیفست است
 * (`manifest.ts`)، وگرنه عنوان بلند صفحه زیر نماد بریده می‌شد.
 */
export async function generateMetadata(): Promise<Metadata> {
  const brand = await serverGet<{ brand: { name: string | null } }>("/shop/brand");
  const name = brand?.data?.brand.name?.trim() || "فروشگاه";

  return {
    ...baseMetadata,
    appleWebApp: {
      capable: true,
      title: name.length > 14 ? name.slice(0, 14) : name,
      statusBarStyle: "default",
    },
  };
}

export async function generateViewport(): Promise<Viewport> {
  const color = await shopColor();

  return {
    width: "device-width",
    initialScale: 1,
    // تا `env(safe-area-inset-*)` در اپ نصب‌شدهٔ آیفون مقدار بگیرد و نوار پایین
    // روی خط «خانه» نیفتد.
    viewportFit: "cover",
    // رنگ نوار مرورگر و نوار وضعیت اپ نصب‌شده: همان رنگ تم فروشگاه.
    themeColor: [
      { media: "(prefers-color-scheme: light)", color },
      { media: "(prefers-color-scheme: dark)", color: shade(color, -0.35) },
    ],
  };
}

// نوع را صریح می‌نویسیم، نه LayoutProps تولیدشده: تا `tsc --noEmit` در CI
// بدون اجرای build هم کار کند.
export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html
      lang="fa"
      dir="rtl"
      className={`${sahel.variable} h-full antialiased`}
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
          <SwRegister />
          {children}
        </QueryProvider>
      </body>
    </html>
  );
}
