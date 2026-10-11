import { useEffect, useState } from "react";

/** مقدار را با تأخیر (پیش‌فرض ۳۰۰ میلی‌ثانیه) پس از آخرین تغییر برمی‌گرداند. */
export function useDebouncedValue<T>(value: T, delayMs = 300): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);

  return debounced;
}
