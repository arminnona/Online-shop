"use client";

import { useEffect, useRef, useState } from "react";

import {
  IconArrowLeft,
  IconArrowRight,
  IconBox,
  IconClose,
} from "@/components/shop/icons";
import type { ShopImage } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * گالری تصویر کالا.
 *
 * تصویر بزرگ **نسخه کامل** است و بندانگشتی‌ها نسخه ۴۰۰ پیکسلی: نوار
 * کناری ده تصویر دارد و فرستادن ده تصویر ۱۶۰۰ پیکسلی برای ده مربع
 * کوچک، همان اشتباهی است که فهرست فروشگاه هم نمی‌کند.
 *
 * دو امکان روی تصویر بزرگ:
 *
 * **بزرگ‌نمایی با نشانگر** — موقعیت نشانگر به `transform-origin` تبدیل
 * می‌شود و تصویر همان‌جا بزرگ می‌شود. برای تجهیزات پزشکی که جزئیات
 * نوشته روی بسته مهم است، کار واقعی می‌کند. روی لمسی خاموش است چون
 * آنجا نشانگری وجود ندارد.
 *
 * **نمای تمام‌صفحه با کلیک** — جایی که مشتری تصویر را در اندازه واقعی
 * می‌بیند و با پیکان بین تصویرها می‌رود.
 *
 * ترتیب از سرور می‌آید (تصویر اصلی اول)، پس اینجا مرتب‌سازی نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۴
 */
export function Gallery({ images, name }: { images: ShopImage[]; name: string }) {
  const [active, setActive] = useState(0);
  const [zoom, setZoom] = useState<{ x: number; y: number } | null>(null);
  const [full, setFull] = useState(false);

  if (images.length === 0) {
    return (
      <div className="glass-card text-ink-muted/60 grid aspect-square place-items-center gap-2 rounded-3xl">
        <div className="flex flex-col items-center gap-2">
          <IconBox className="size-10" />
          <span className="text-sm">بدون تصویر</span>
        </div>
      </div>
    );
  }

  const index = Math.min(active, images.length - 1);
  const shown = images[index];

  return (
    <div className="flex gap-3">
      {/* نوار بندانگشتی‌ها روی دسکتاپ **عمودی و کنار** تصویر است و نه
          زیر آن: تصویر مربعی بزرگ، زیرش جایی برای یک ردیف دیگر نمی‌گذارد
          و صفحه را بی‌دلیل بلند می‌کند. روی گوشی افقی می‌شود. */}
      {images.length > 1 && (
        <ul className="no-scrollbar hidden max-h-[32rem] shrink-0 flex-col gap-2 overflow-y-auto sm:flex">
          {images.map((image, position) => (
            <li key={image.url}>
              <Thumb
                image={image}
                position={position}
                active={position === index}
                onPick={() => setActive(position)}
              />
            </li>
          ))}
        </ul>
      )}

      <div className="min-w-0 flex-1 space-y-3">
        <button
          type="button"
          aria-label="دیدن تصویر در اندازه کامل"
          onClick={() => setFull(true)}
          onMouseMove={(event) => {
            const box = event.currentTarget.getBoundingClientRect();
            setZoom({
              x: ((event.clientX - box.left) / box.width) * 100,
              y: ((event.clientY - box.top) / box.height) * 100,
            });
          }}
          onMouseLeave={() => setZoom(null)}
          className="glass-card bg-page-tint block aspect-square w-full cursor-zoom-in overflow-hidden rounded-3xl"
        >
          {/* eslint-disable-next-line @next/next/no-img-element -- تصویرها با
              Caddy از دیسک API سرو می‌شوند، نه از پوشه public نکست. */}
          <img
            src={shown.url}
            alt={shown.alt ?? name}
            width={shown.width ?? undefined}
            height={shown.height ?? undefined}
            style={
              zoom === null
                ? undefined
                : { transformOrigin: `${zoom.x}% ${zoom.y}%`, transform: "scale(2)" }
            }
            className="size-full object-contain transition-transform duration-200"
          />
        </button>

        {/* روی گوشی بندانگشتی‌ها زیر تصویر و افقی می‌آیند. */}
        {images.length > 1 && (
          <ul className="no-scrollbar flex gap-2 overflow-x-auto sm:hidden">
            {images.map((image, position) => (
              <li key={image.url}>
                <Thumb
                  image={image}
                  position={position}
                  active={position === index}
                  onPick={() => setActive(position)}
                />
              </li>
            ))}
          </ul>
        )}
      </div>

      {full && (
        <Lightbox
          images={images}
          name={name}
          index={index}
          onMove={setActive}
          onClose={() => setFull(false)}
        />
      )}
    </div>
  );
}

function Thumb({
  image,
  position,
  active,
  onPick,
}: {
  image: ShopImage;
  position: number;
  active: boolean;
  onPick: () => void;
}) {
  return (
    <button
      type="button"
      aria-label={`تصویر ${position + 1}`}
      aria-current={active}
      onClick={onPick}
      className={cn(
        "bg-page-tint size-16 shrink-0 overflow-hidden rounded-2xl border-2 transition",
        active ? "border-brand" : "hover:border-line border-transparent",
      )}
    >
      {/* eslint-disable-next-line @next/next/no-img-element -- همان دلیل بالا. */}
      <img
        src={image.thumb_url}
        alt=""
        loading="lazy"
        className="size-full object-cover"
      />
    </button>
  );
}

/**
 * نمای تمام‌صفحه.
 *
 * با Escape بسته می‌شود و با پیکان‌های صفحه‌کلید بین تصویرها می‌رود —
 * در راست‌به‌چپ، پیکان **راست** تصویر قبلی است و پیکان چپ تصویر بعدی،
 * همان جهتی که چشم روی نوار بندانگشتی حرکت می‌کند.
 */
function Lightbox({
  images,
  name,
  index,
  onMove,
  onClose,
}: {
  images: ShopImage[];
  name: string;
  index: number;
  onMove: (next: number) => void;
  onClose: () => void;
}) {
  useEffect(() => {
    const previous = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
      if (event.key === "ArrowLeft") onMove((index + 1) % images.length);
      if (event.key === "ArrowRight") onMove((index - 1 + images.length) % images.length);
    };

    document.addEventListener("keydown", onKey);

    return () => {
      document.body.style.overflow = previous;
      document.removeEventListener("keydown", onKey);
    };
  }, [index, images.length, onMove, onClose]);

  const shown = images[index];
  const swipeFrom = useRef<number | null>(null);

  return (
    <div
      role="dialog"
      aria-modal
      aria-label={`تصویرهای ${name}`}
      className="fixed inset-0 z-50 flex flex-col bg-slate-950/90 backdrop-blur-sm"
    >
      <header className="flex items-center justify-between px-4 py-3 text-white">
        <span className="text-sm" data-numeric>
          {index + 1} از {images.length}
        </span>
        <button
          type="button"
          aria-label="بستن"
          onClick={onClose}
          className="rounded-xl p-2 hover:bg-white/10"
        >
          <IconClose />
        </button>
      </header>

      {/*
        تصویر **تمام‌عرض** است و پیکان‌ها روی آن می‌نشینند (نه دو طرفش):
        روی گوشی دو دکمهٔ کنار تصویر نزدیک یک‌سوم عرض را می‌خوردند. روی
        گوشی با کشیدن انگشت هم می‌شود بین تصویرها رفت.
      */}
      <div
        className="relative flex min-h-0 flex-1 items-center pb-6"
        onTouchStart={(event) => {
          swipeFrom.current = event.touches[0]?.clientX ?? null;
        }}
        onTouchEnd={(event) => {
          const from = swipeFrom.current;
          const to = event.changedTouches[0]?.clientX;
          swipeFrom.current = null;
          if (from === null || to === undefined || images.length < 2) return;
          // راست‌به‌چپ: کشیدن به چپ یعنی تصویر بعدی.
          if (from - to > 50) onMove((index + 1) % images.length);
          if (to - from > 50) onMove((index - 1 + images.length) % images.length);
        }}
      >
        {/* eslint-disable-next-line @next/next/no-img-element -- همان دلیل بالا. */}
        <img
          src={shown.url}
          alt={shown.alt ?? name}
          className="max-h-full min-h-0 w-full flex-1 object-contain"
        />

        {images.length > 1 && (
          <>
            <button
              type="button"
              aria-label="تصویر قبلی"
              onClick={() => onMove((index - 1 + images.length) % images.length)}
              className="absolute start-2 top-1/2 -translate-y-1/2 rounded-full bg-black/45 p-2.5 text-white hover:bg-black/65"
            >
              <IconArrowRight />
            </button>
            <button
              type="button"
              aria-label="تصویر بعدی"
              onClick={() => onMove((index + 1) % images.length)}
              className="absolute end-2 top-1/2 -translate-y-1/2 rounded-full bg-black/45 p-2.5 text-white hover:bg-black/65"
            >
              <IconArrowLeft />
            </button>
          </>
        )}
      </div>
    </div>
  );
}
