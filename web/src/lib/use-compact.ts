import { useSyncExternalStore } from "react";

const NARROW = "(max-width: 639px)";

/**
 * عرض گوشی؟ برای چیزهایی که فقط با CSS قابل کوچک شدن نیستند، مثل ارتفاع
 * یک SVG که به‌صورت عدد داده می‌شود. روی سرور `false` است و بعد از
 * hydration مقدار واقعی می‌آید.
 */
export function useCompact(): boolean {
  return useSyncExternalStore(
    (notify) => {
      const query = window.matchMedia(NARROW);
      query.addEventListener("change", notify);
      return () => query.removeEventListener("change", notify);
    },
    () => window.matchMedia(NARROW).matches,
    () => false,
  );
}
