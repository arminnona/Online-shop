"use client";

import { useEffect, useRef, useState } from "react";

/**
 * راهنمای «این جدول به چپ می‌رود» روی گوشی.
 *
 * کمی بعد از رسیدن ردیف‌ها، جدول نرم کمی به چپ می‌لغزد و برمی‌گردد. فقط اگر
 * واقعاً ستونی بیرون از دید باشد و مشتری خودش هنوز دست نزده باشد. با
 * `oncePerSession` در هر نشست مرورگر فقط یک بار، که در جاهای فرعی آزاردهنده
 * نشود.
 *
 * راست‌به‌چپ: `scrollLeft` از ۰ شروع می‌شود و به سمت چپ منفی می‌شود.
 *
 * `scrolled` یعنی مشتری خودش جدول را جابه‌جا کرده (راهنمای ثابت دیگر لازم نیست).
 */
export function useScrollHint(
  ready: boolean,
  {
    oncePerSession = true,
    delay = 2500,
  }: { oncePerSession?: boolean; delay?: number } = {},
) {
  const ref = useRef<HTMLDivElement>(null);
  const touchedRef = useRef(false);
  const [atEnd, setAtEnd] = useState(false);
  const [hasMore, setHasMore] = useState(false);
  const [scrolled, setScrolled] = useState(false);

  const measure = () => {
    const el = ref.current;
    if (el === null) return;
    const hidden = el.scrollWidth - el.clientWidth;
    setHasMore(hidden > 24);
    setAtEnd(hidden - Math.abs(el.scrollLeft) < 4);
  };

  useEffect(() => {
    if (!ready) return;
    const el = ref.current;
    if (el === null) return;

    const KEY = "shop.price-list.hinted";
    let frame = 0;
    const observer = new ResizeObserver(() => measure());
    observer.observe(el);

    const timer = window.setTimeout(() => {
      measure();
      const hidden = el.scrollWidth - el.clientWidth;
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      let seen = false;
      if (oncePerSession) {
        try {
          seen = sessionStorage.getItem(KEY) === "1";
          sessionStorage.setItem(KEY, "1");
        } catch {
          // بدون حافظهٔ نشست، راهنما هر بار می‌آید؛ ایرادی نیست.
        }
      }
      if (hidden < 24 || seen || reduce || touchedRef.current || el.scrollLeft !== 0)
        return;

      const distance = Math.min(96, hidden);
      const duration = 1600;
      const start = performance.now();
      const step = (now: number) => {
        if (touchedRef.current) return;
        const t = Math.min(1, (now - start) / duration);
        // رفت و برگشت روی یک نیم‌موج سینوسی، با شروع و پایان آرام.
        el.scrollLeft =
          -distance * Math.sin(Math.PI * (0.5 - 0.5 * Math.cos(Math.PI * t)));
        if (t < 1) frame = requestAnimationFrame(step);
      };
      frame = requestAnimationFrame(step);
    }, delay);

    return () => {
      window.clearTimeout(timer);
      cancelAnimationFrame(frame);
      observer.disconnect();
    };
  }, [ready, oncePerSession, delay]);

  return {
    ref,
    atEnd,
    hasMore,
    scrolled,
    onScroll: () => {
      measure();
      if (touchedRef.current) setScrolled(true);
    },
    touched: () => {
      touchedRef.current = true;
    },
  };
}
