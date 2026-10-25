import type { ReactNode } from "react";

import { IntroVideo } from "@/components/shop/intro-video";
import { ShopShell } from "@/components/shop/shop-shell";
import { AuthProvider } from "@/lib/auth";

/**
 * چیدمان فروشگاه.
 *
 * `AuthProvider` اینجا هم لازم است، نه فقط در پنل: هدر باید بداند
 * مشتری وارد شده یا نه، و قیمت‌ها را سرور بر اساس همان نشست می‌دهد.
 * نبودن نشست خطا نیست — مهمان فروشگاه را می‌بیند و فقط برای پرداخت
 * وارد می‌شود (SPEC بخش ۱۳).
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function ShopLayout({ children }: { children: ReactNode }) {
  return (
    <AuthProvider>
      <IntroVideo />
      <ShopShell>{children}</ShopShell>
    </AuthProvider>
  );
}
