"use client";

import { useCallback, useSyncExternalStore } from "react";

/**
 * نوع پرداخت انتخاب‌شده در سبد (نقدی یا چکی).
 *
 * سبد و صفحه پرداخت باید یک انتخاب را ببینند، پس در sessionStorage
 * نگه داشته می‌شود. فقط یک ترجیح نمایشی است: سرور موقع ثبت سفارش همه چیز
 * (اهلیت، قیمت چکی، سقف) را دوباره می‌سنجد.
 */
export type PaymentMode = "cash" | "cheque";

const KEY = "shop:payment-mode";
const listeners = new Set<() => void>();

function read(): PaymentMode {
  try {
    return window.sessionStorage.getItem(KEY) === "cheque" ? "cheque" : "cash";
  } catch {
    return "cash";
  }
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  window.addEventListener("storage", listener);

  return () => {
    listeners.delete(listener);
    window.removeEventListener("storage", listener);
  };
}

export function usePaymentMode(): [PaymentMode, (mode: PaymentMode) => void] {
  const mode = useSyncExternalStore(subscribe, read, () => "cash" as PaymentMode);

  const set = useCallback((next: PaymentMode) => {
    try {
      window.sessionStorage.setItem(KEY, next);
    } catch {
      // حالت خصوصی یا مسدود: انتخاب فقط تا بستن همین صفحه نمی‌ماند.
    }
    listeners.forEach((listener) => listener());
  }, []);

  return [mode, set];
}
