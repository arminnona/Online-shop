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

/*
 | تاریخ تسویه (رأس) که مشتری در سبد روی نمودار انتخاب کرده؛ صفحه پرداخت همان
 | را می‌خواند. خالی یعنی سقف سبد. سرور دوباره می‌سنجد.
 */
const TERM_KEY = "shop:cheque-term";

function readTerm(): string {
  try {
    return window.sessionStorage.getItem(TERM_KEY) ?? "";
  } catch {
    return "";
  }
}

export function useChequeTerm(): [number | null, (days: number | null) => void] {
  const raw = useSyncExternalStore(subscribe, readTerm, () => "");

  const set = useCallback((days: number | null) => {
    try {
      if (days === null) window.sessionStorage.removeItem(TERM_KEY);
      else window.sessionStorage.setItem(TERM_KEY, String(days));
    } catch {
      // ذخیره نشد؛ صفحه پرداخت سقف سبد را پیشنهاد می‌دهد.
    }
    listeners.forEach((listener) => listener());
  }, []);

  return [raw === "" || Number.isNaN(Number(raw)) ? null : Number(raw), set];
}
