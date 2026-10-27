"use client";

import { useEffect, useRef, useState, type ReactNode } from "react";
import {
  TransformComponent,
  TransformWrapper,
  type ReactZoomPanPinchRef,
} from "react-zoom-pan-pinch";

import { cn } from "@/lib/cn";

/** پهنای طبیعی جدول؛ روی گوشی تا عرض صفحه کوچک می‌شود. */
const NATURAL_WIDTH = 720;

/**
 * جدولِ «لیست کالا» روی گوشی: کل جدول با چیدمان دسکتاپ تا عرض صفحه کوچک
 * می‌شود (مثل یک برگه) و **فقط خودِ جدول** با دو انگشت یا دو ضربه زوم و جابجا
 * می‌شود؛ هدر و فیلترهای صفحه سر جایشان می‌مانند.
 *
 * تا زوم نشده، جابجا کردن خاموش است تا کشیدن انگشت روی جدول مثل همیشه
 * صفحه را اسکرول کند. اولین بار که جدول دیده می‌شود، یک ذره (۱۰٪) نرم زوم
 * می‌شود و برمی‌گردد و راهنمای «زوم کنید» یکی دو ثانیه رویش می‌ماند.
 */
export function ZoomTable({ children }: { children: ReactNode }) {
  const frame = useRef<HTMLDivElement>(null);
  const content = useRef<HTMLDivElement>(null);
  const zoom = useRef<ReactZoomPanPinchRef>(null);
  const played = useRef(false);

  const [width, setWidth] = useState(0);
  const [height, setHeight] = useState(0);
  const [zoomed, setZoomed] = useState(false);
  const [hint, setHint] = useState(false);

  // عرض قاب و ارتفاع طبیعی جدول؛ با عوض شدن صفحه یا فیلتر دوباره اندازه می‌گیرد.
  useEffect(() => {
    const observer = new ResizeObserver(() => {
      setWidth(frame.current?.clientWidth ?? 0);
      setHeight(content.current?.offsetHeight ?? 0);
    });
    if (frame.current !== null) observer.observe(frame.current);
    if (content.current !== null) observer.observe(content.current);
    return () => observer.disconnect();
  }, []);

  const fit = width > 0 ? Math.min(1, width / NATURAL_WIDTH) : 1;

  // جدول کوچک‌شده عوض شد (صفحه بعد، فیلتر): به حالت جاشده برگردد.
  useEffect(() => {
    // `onTransformed` خودش `zoomed` را برمی‌گرداند.
    zoom.current?.setTransform(0, 0, fit, 0);
  }, [fit, height]);

  /*
   | زوم صفحه وقتی انگشت‌ها روی جدول‌اند خاموش است، وگرنه مرورگر هم‌زمان کل صفحه
   | را هم بزرگ می‌کرد. `touch-action: pan-y` (روی قاب، پایین) به Chrome می‌گوید
   | این‌جا فقط اسکرول عمودی مال مرورگر است؛ Safari آیفون به آن بسنده نمی‌کند و
   | رویدادهای `gesture*` و حرکت دوانگشتی را هم باید خودمان جلویش را بگیریم.
   | بیرون از جدول، زوم صفحه مثل همیشه کار می‌کند.
   */
  useEffect(() => {
    const el = frame.current;
    if (el === null) return;

    const block = (event: Event) => event.preventDefault();
    const twoFingers = (event: TouchEvent) => {
      if (event.touches.length > 1) event.preventDefault();
    };

    el.addEventListener("gesturestart", block, { passive: false });
    el.addEventListener("gesturechange", block, { passive: false });
    el.addEventListener("touchmove", twoFingers, { passive: false });

    return () => {
      el.removeEventListener("gesturestart", block);
      el.removeEventListener("gesturechange", block);
      el.removeEventListener("touchmove", twoFingers);
    };
  }, []);

  // یک بار، وقتی جدول به چشم آمد: زوم نرم و برگشت، با راهنما.
  useEffect(() => {
    const el = frame.current;
    if (el === null || width === 0 || height === 0 || played.current) return;

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (!entry?.isIntersecting || played.current) return;
        played.current = true;
        observer.disconnect();

        setHint(true);
        const ref = zoom.current;
        // فقط یک ذره (۱۰٪)، از وسط؛ نشانه‌ای که «زوم می‌شود».
        ref?.setTransform(-width * 0.05, 0, fit * 1.1, 500, "easeOut");
        window.setTimeout(() => ref?.setTransform(0, 0, fit, 600, "easeOut"), 1000);
        window.setTimeout(() => setHint(false), 2200);
      },
      { threshold: 0.3 },
    );

    observer.observe(el);
    return () => observer.disconnect();
  }, [width, height, fit]);

  return (
    <div
      ref={frame}
      className="relative"
      // زوم‌نشده: اسکرول عمودی صفحه؛ زوم‌شده: همهٔ حرکت‌ها مال جدول.
      style={{ touchAction: zoomed ? "none" : "pan-y" }}
    >
      <TransformWrapper
        ref={zoom}
        initialScale={fit}
        minScale={fit}
        maxScale={fit * 4}
        limitToBounds
        centerZoomedOut={false}
        wheel={{ disabled: true }}
        panning={{ disabled: !zoomed, velocityDisabled: true }}
        doubleClick={{ mode: zoomed ? "reset" : "zoomIn", step: 1.2 }}
        onTransformed={(_, state) => setZoomed(state.scale > fit + 0.01)}
      >
        <TransformComponent
          // قاب چپ‌به‌راست تا مبدأ جابجایی گوشهٔ بالا-چپ بماند؛ خود جدول راست‌به‌چپ.
          wrapperStyle={{
            width: "100%",
            height: height * fit || undefined,
            direction: "ltr",
          }}
          contentStyle={{ width: NATURAL_WIDTH }}
        >
          <div ref={content} dir="rtl" style={{ width: NATURAL_WIDTH }}>
            {children}
          </div>
        </TransformComponent>
      </TransformWrapper>

      {/* راهنمای زوم، یکی دو ثانیه بعد از ورود. */}
      <div
        aria-hidden
        className={cn(
          "pointer-events-none absolute inset-0 flex items-start justify-center pt-16 transition-opacity duration-500",
          hint ? "opacity-100" : "opacity-0",
        )}
      >
        <span className="bg-ink/85 text-page inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold shadow-lg backdrop-blur">
          <PinchIcon />
          برای دیدن جزئیات، با دو انگشت زوم کنید
        </span>
      </div>

      {zoomed && (
        <button
          type="button"
          onClick={() => zoom.current?.setTransform(0, 0, fit, 300, "easeOut")}
          className="bg-brand absolute end-2 top-2 rounded-full px-3 py-1.5 text-xs font-bold text-white shadow-md"
        >
          اندازهٔ کامل
        </button>
      )}
    </div>
  );
}

function PinchIcon() {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      className="size-4"
      aria-hidden
    >
      <path d="M4 4l5 5M4 4v4M4 4h4M20 20l-5-5M20 20v-4M20 20h-4" />
    </svg>
  );
}
