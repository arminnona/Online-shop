"use client";

import { useLayoutEffect, useRef, type CSSProperties, type ReactNode } from "react";

import { cn } from "@/lib/cn";

/**
 * بخشی که با رسیدنِ اسکرول به آن، نرم ظاهر می‌شود.
 *
 * **فقط چیزی پنهان می‌شود که هنگام باز شدن صفحه پایین‌تر از دید است.**
 * چیزی که از همان اول دیده می‌شود دست نمی‌خورد؛ وگرنه صفحه یک لحظه
 * کامل نشان داده می‌شد، بعد خالی، بعد دوباره پر — همان چشمکی که
 * انیمیشن‌های ورودی را بدنام کرده. و چون حالت پنهان را خودِ همین
 * اسکریپت می‌گذارد، اگر اسکریپت نرسد هیچ‌چیز پنهان نمی‌ماند.
 *
 * حالت روی خودِ عنصر نوشته می‌شود (`data-reveal`) و نه در state: ظاهر
 * شدن یک بار اتفاق می‌افتد و رندر دوبارهٔ React برایش لازم نیست.
 *
 * با `prefers-reduced-motion` اصلاً کاری نمی‌کند.
 */
export function Reveal({
  children,
  className,
  delay = 0,
}: {
  children: ReactNode;
  className?: string;
  /** میلی‌ثانیه؛ برای پشت‌سرهم آمدنِ اعضای یک ردیف. */
  delay?: number;
}) {
  const ref = useRef<HTMLDivElement>(null);

  // `useLayoutEffect` و نه `useEffect`: حالت پنهان باید پیش از اولین
  // رنگ‌آمیزیِ مرورگر گذاشته شود، وگرنه عنصر یک فریم دیده و بعد پنهان
  // می‌شد.
  useLayoutEffect(() => {
    const element = ref.current;

    if (element === null) return;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    if (element.getBoundingClientRect().top < window.innerHeight) return;

    element.dataset.reveal = "hidden";

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry?.isIntersecting !== true) return;

        element.dataset.reveal = "shown";
        observer.disconnect();
      },
      // وقتی شروع شود که عنصر حدود یک‌پنجمِ ارتفاعِ صفحه بالاتر از لبهٔ
      // پایین آمده باشد. با فاصلهٔ کمتر، حرکت پیش از رسیدنِ چشم تمام
      // می‌شد و کاربر فقط نتیجه را می‌دید.
      { rootMargin: "0px 0px -22% 0px" },
    );

    observer.observe(element);

    return () => observer.disconnect();
  }, []);

  return (
    <div
      ref={ref}
      className={cn("reveal", className)}
      style={
        delay > 0 ? ({ "--reveal-delay": `${delay}ms` } as CSSProperties) : undefined
      }
    >
      {children}
    </div>
  );
}
