"use client";

import { useSyncExternalStore } from "react";

const subscribe = () => () => {};

/**
 * آیا هیدریشن این درخت تمام شده است؟
 *
 * سرور همیشه `false` می‌بیند و مرورگر هنگام هیدریشن هم همان `false` را
 * (`getServerSnapshot`)؛ فقط بعد از آن `true` می‌شود. داده‌ای که React Query
 * پیش از هیدریشنِ یک بخش رسیده باشد (مثلاً اطلاعات فروشگاه که
 * `ThemeApplier` زودتر گرفته)، با این دروازه در رندر اول کنار گذاشته
 * می‌شود و HTML مرورگر با سرور یکی می‌ماند — وگرنه React خطای
 * «Hydration failed» می‌دهد و کل درخت را دوباره می‌سازد.
 */
export function useHydrated(): boolean {
  return useSyncExternalStore(
    subscribe,
    () => true,
    () => false,
  );
}
