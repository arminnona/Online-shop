"use client";

import { useEffect } from "react";

// شنوندهٔ `beforeinstallprompt` در همین ماژول ثبت می‌شود؛ باید زود بار شود.
import "@/lib/pwa";

/**
 * ثبت سرویس‌ورکر (`public/sw.js`)، فقط در ساخت نهایی.
 *
 * در حالت توسعه نه: فایل‌های `/_next/static` آنجا هش ثابت ندارند و کش «اول کش»
 * کد کهنه نشان می‌داد. سرویس‌ورکر فقط روی HTTPS (یا localhost) در دسترس است.
 */
export function SwRegister() {
  useEffect(() => {
    if (process.env.NODE_ENV !== "production" || !("serviceWorker" in navigator)) return;

    navigator.serviceWorker.register("/sw.js", { scope: "/" }).catch(() => {
      // بدون سرویس‌ورکر هم سایت کار می‌کند؛ فقط صفحهٔ آفلاین ندارد.
    });
  }, []);

  return null;
}
