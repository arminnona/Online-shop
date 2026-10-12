"use client";

import { usePathname } from "next/navigation";
import { useEffect } from "react";

/**
 * شمارنده‌ی جابه‌جایی‌های داخل سایت، برای دکمه‌های «بازگشت».
 *
 * `history.length` به‌تنهایی کافی نیست: کسی که از گوگل آمده و مستقیم روی
 * صفحه‌ای فرود آمده هم تاریخچه دارد، و بازگشت او را از سایت بیرون می‌برد.
 * «بازگشت» وقتی معنا دارد که کاربر **همین‌جا** از صفحه‌ای به این صفحه آمده
 * باشد؛ وگرنه به صفحه جایگزین می‌رویم.
 *
 * شمارنده در حافظه می‌ماند و با بارگذاری دوباره صفر می‌شود (آن‌وقت جایگزین
 * استفاده می‌شود، که بی‌خطر است).
 */
let navigations = 0;
let returning = false;

/** از صفحه‌ای داخل همین سایت به این صفحه آمده‌ایم. */
export function hasInAppHistory(): boolean {
  return navigations > 0;
}

/**
 * یک گام برگشتیم؛ شمارنده کم می‌شود تا در اولین صفحه‌ی همین نشست، دکمه
 * بازگشت دوباره به جایگزین برود و کاربر را از سایت بیرون نبرد.
 */
export function noteBack(): void {
  navigations = Math.max(0, navigations - 1);
  // تغییر مسیرِ همین برگشت نباید دوباره به‌عنوان «رفتن به جلو» شمرده شود.
  returning = true;
}

export function NavTracker() {
  const pathname = usePathname();

  useEffect(() => {
    // اولین رندر ورود به سایت است، نه جابه‌جایی.
    if (seen !== null && seen !== pathname) {
      if (returning) {
        returning = false;
      } else {
        navigations += 1;
      }
    }

    seen = pathname;
  }, [pathname]);

  return null;
}

let seen: string | null = null;
