import type { Metadata } from "next";
import { Suspense } from "react";

import { AuthProvider } from "@/lib/auth";

import { PrintPriceList } from "./print-price-list";

export const metadata: Metadata = {
  title: "لیست کالا (چاپ)",
  robots: { index: false, follow: false },
};

/**
 * نسخهٔ چاپی «لیست کالا»: سرتیتر فروشگاه و **همان جدول صفحه** (`PriceTable`)،
 * بی‌هدر و پابرگ سایت. Chromium سرور از همین صفحه PDF می‌گیرد
 * (`(shop)/price-list/pdf/route.ts`)، پس PDF دقیقاً همان چیزی است که در سایت
 * دیده می‌شود. با کوکی خودِ مشتری باز می‌شود، پس قیمت گروه خودش را دارد.
 */
export default function Page() {
  return (
    <AuthProvider>
      {/* زمینهٔ گرادیانی سایت در چاپ نیاید؛ برگه سفید است. */}
      <style>
        {"html,body{background:#fff !important;background-image:none !important}"}
      </style>
      <Suspense>
        <PrintPriceList />
      </Suspense>
    </AuthProvider>
  );
}
