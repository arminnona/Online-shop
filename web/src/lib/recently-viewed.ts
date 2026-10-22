import { useSyncExternalStore } from "react";

import type { ItemType } from "@/lib/api/shop";

/**
 * «بازدیدهای اخیر» فقط در مرورگر همین بیننده: فهرستی از `type:id`، تازه‌ترین
 * اول. قیمت و موجودی را نگه نمی‌داریم؛ کارت‌ها هر بار از سرور تازه می‌آیند.
 */
const KEY = "shop.recently-viewed";
const MAX = 12;
const EVENT = "shop:recently-viewed";

export type RecentKey = `${ItemType}:${number}`;

function read(): string {
  try {
    return localStorage.getItem(KEY) ?? "";
  } catch {
    return "";
  }
}

function write(keys: RecentKey[]) {
  try {
    if (keys.length === 0) localStorage.removeItem(KEY);
    else localStorage.setItem(KEY, keys.join(","));
  } catch {
    // حالت خصوصی یا دادهٔ مسدود: تاریخچه فقط نمی‌ماند.
  }
  window.dispatchEvent(new Event(EVENT));
}

export function parseRecent(raw: string): RecentKey[] {
  return raw
    .split(",")
    .filter((one): one is RecentKey => /^(product|package):\d+$/.test(one));
}

export function rememberViewed(type: ItemType, id: number) {
  const key: RecentKey = `${type}:${id}`;
  const keys = parseRecent(read());
  if (keys[0] === key) return;
  write([key, ...keys.filter((one) => one !== key)].slice(0, MAX));
}

export function clearViewed() {
  write([]);
}

function subscribe(onChange: () => void) {
  // رویداد `storage` برای تب‌های دیگر؛ رویداد خودمان برای همین تب.
  window.addEventListener("storage", onChange);
  window.addEventListener(EVENT, onChange);
  return () => {
    window.removeEventListener("storage", onChange);
    window.removeEventListener(EVENT, onChange);
  };
}

/** رشتهٔ خام برمی‌گردد تا مرجعش بین رندرها پایدار بماند. */
export function useRecentlyViewedRaw(): string {
  return useSyncExternalStore(subscribe, read, () => "");
}
