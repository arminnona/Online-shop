"use client";

import { useCallback, useRef, useState, type PointerEvent } from "react";

import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { BANNER_SIZES, bannerAspect, type BannerKind } from "@/lib/banner-size";
import { toPersianDigits } from "@/lib/format";
import { useFileUrl } from "@/lib/use-file-url";

/** بیشترین بزرگ‌نمایی، نسبت به حالتی که تصویر قاب را درست پر می‌کند. */
const MAX_ZOOM = 4;

/**
 * برش بنر به اندازهٔ ثابت.
 *
 * قاب نسبت بنر را دارد و تصویر زیرش جابه‌جا می‌شود (کشیدن با ماوس یا
 * انگشت) و بزرگ می‌شود (نوار زوم یا چرخ ماوس). تصویر هیچ‌وقت کوچک‌تر از
 * قاب نمی‌شود، پس بنر جای خالی ندارد.
 *
 * **حالت به صورت «نقطهٔ وسط قاب روی تصویر» نگه داشته می‌شود** (کسری از
 * ۰ تا ۱) و نه به پیکسل: اندازهٔ قاب با پنجره عوض می‌شود و برش باید
 * همان بماند.
 *
 * خروجی همان لحظه در مرورگر ساخته می‌شود (canvas)، با اندازهٔ دقیق
 * بنر، و همان فایلی است که آپلود می‌شود. JPEG است نه WebP: Safari 16
 * WebP را از canvas بیرون نمی‌دهد و بی‌صدا PNG سنگین می‌ساخت.
 */
export function ImageCropper({
  file,
  kind,
  onCancel,
  onDone,
}: {
  file: File;
  kind: BannerKind;
  onCancel: () => void;
  onDone: (cropped: File) => void;
}) {
  const aspect = bannerAspect(kind);
  const target = BANNER_SIZES[kind];

  const url = useFileUrl(file);

  const frame = useRef<HTMLDivElement>(null);
  const [frameWidth, setFrameWidth] = useState(0);
  const [natural, setNatural] = useState<{ w: number; h: number } | null>(null);
  const [zoom, setZoom] = useState(1);
  const [center, setCenter] = useState({ x: 0.5, y: 0.5 });
  const [busy, setBusy] = useState(false);
  const drag = useRef<{ x: number; y: number } | null>(null);

  /*
   | اندازهٔ قاب با «ref تابعی» خوانده می‌شود و نه در افکت: پنجرهٔ Radix
   | محتوایش را کمی بعد از mount می‌سازد و افکتِ یک‌باره، قاب را هنوز
   | نمی‌دید — اندازه صفر می‌ماند و تصویر هیچ‌وقت نمایش داده نمی‌شد.
   */
  const observer = useRef<ResizeObserver | null>(null);
  const frameRef = useCallback((element: HTMLDivElement | null) => {
    observer.current?.disconnect();
    frame.current = element;
    if (element === null) return;

    observer.current = new ResizeObserver(([entry]) => {
      if (entry !== undefined) setFrameWidth(entry.contentRect.width);
    });
    observer.current.observe(element);
  }, []);

  const frameHeight = frameWidth / aspect;

  // اندازهٔ نمایش تصویر: «پوشاندن» قاب، ضربدر زوم.
  const display =
    natural === null || frameWidth === 0
      ? null
      : (() => {
          const cover = Math.max(frameWidth / natural.w, frameHeight / natural.h);
          return { w: natural.w * cover * zoom, h: natural.h * cover * zoom };
        })();

  /** وسط قاب نباید آن‌قدر به لبه نزدیک شود که گوشهٔ خالی پیدا شود. */
  const clamp = (next: { x: number; y: number }, size = display) => {
    if (size === null) return next;
    const minX = frameWidth / 2 / size.w;
    const minY = frameHeight / 2 / size.h;
    return {
      x: Math.min(1 - minX, Math.max(minX, next.x)),
      y: Math.min(1 - minY, Math.max(minY, next.y)),
    };
  };

  const setZoomClamped = (next: number) => {
    const value = Math.min(MAX_ZOOM, Math.max(1, next));
    setZoom(value);

    if (natural !== null && frameWidth > 0) {
      const cover = Math.max(frameWidth / natural.w, frameHeight / natural.h);
      setCenter((old) =>
        clamp(old, { w: natural.w * cover * value, h: natural.h * cover * value }),
      );
    }
  };

  const onPointerDown = (event: PointerEvent<HTMLDivElement>) => {
    event.currentTarget.setPointerCapture(event.pointerId);
    drag.current = { x: event.clientX, y: event.clientY };
  };

  const onPointerMove = (event: PointerEvent<HTMLDivElement>) => {
    if (drag.current === null || display === null) return;
    const dx = event.clientX - drag.current.x;
    const dy = event.clientY - drag.current.y;
    drag.current = { x: event.clientX, y: event.clientY };
    // تصویر همراه انگشت می‌رود، پس نقطهٔ وسط قاب برعکس آن.
    setCenter((old) => clamp({ x: old.x - dx / display.w, y: old.y - dy / display.h }));
  };

  const finish = async () => {
    if (natural === null || display === null || url === null) return;
    setBusy(true);

    try {
      const image = new Image();
      image.src = url;
      await image.decode();

      // ناحیهٔ دیده‌شده در قاب، به پیکسل تصویر اصلی.
      const sw = natural.w * (frameWidth / display.w);
      const sh = natural.h * (frameHeight / display.h);
      const sx = center.x * natural.w - sw / 2;
      const sy = center.y * natural.h - sh / 2;

      const canvas = document.createElement("canvas");
      canvas.width = target.width;
      canvas.height = target.height;
      const context = canvas.getContext("2d");
      if (context === null) return;

      context.imageSmoothingQuality = "high";
      context.drawImage(image, sx, sy, sw, sh, 0, 0, target.width, target.height);

      const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, "image/jpeg", 0.9),
      );
      if (blob === null) return;

      const name = file.name.replace(/\.[^.]+$/, "") + `-${kind}.jpg`;
      onDone(new File([blob], name, { type: "image/jpeg" }));
    } finally {
      setBusy(false);
    }
  };

  const small =
    natural !== null &&
    natural.w * (frameWidth / (display?.w ?? frameWidth)) < target.width * 0.75;

  return (
    <Modal
      open
      size="xl"
      title={kind === "desktop" ? "برش تصویر دسکتاپ" : "برش تصویر گوشی"}
      description={`تصویر را بکشید تا جابه‌جا شود و با نوار زیر بزرگ‌نمایی کنید. خروجی دقیقاً ${toPersianDigits(target.width)} در ${toPersianDigits(target.height)} پیکسل است.`}
      onClose={onCancel}
      footer={
        <div className="flex w-full items-center gap-3">
          <span className="flex-1" />
          <Button variant="ghost" onClick={onCancel}>
            انصراف
          </Button>
          <Button
            loading={busy}
            disabled={natural === null}
            onClick={() => void finish()}
          >
            تأیید برش
          </Button>
        </div>
      }
    >
      <div className="space-y-4">
        <div
          ref={frameRef}
          dir="ltr"
          onPointerDown={onPointerDown}
          onPointerMove={onPointerMove}
          onPointerUp={() => (drag.current = null)}
          onPointerCancel={() => (drag.current = null)}
          onWheel={(event) => setZoomClamped(zoom - event.deltaY * 0.0015)}
          className="bg-page-tint relative w-full cursor-grab touch-none overflow-hidden rounded-2xl select-none active:cursor-grabbing"
          style={{ aspectRatio: String(aspect) }}
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={url ?? undefined}
            alt=""
            draggable={false}
            onLoad={(event) =>
              setNatural({
                w: event.currentTarget.naturalWidth,
                h: event.currentTarget.naturalHeight,
              })
            }
            className="pointer-events-none absolute max-w-none"
            style={
              display === null
                ? { opacity: 0 }
                : {
                    width: display.w,
                    height: display.h,
                    left: frameWidth / 2 - center.x * display.w,
                    top: frameHeight / 2 - center.y * display.h,
                  }
            }
          />

          {/* خطوط یک‌سوم، برای چیدن سوژه. */}
          <div aria-hidden className="pointer-events-none absolute inset-0">
            <div className="absolute inset-y-0 left-1/3 w-px bg-white/45" />
            <div className="absolute inset-y-0 left-2/3 w-px bg-white/45" />
            <div className="absolute inset-x-0 top-1/3 h-px bg-white/45" />
            <div className="absolute inset-x-0 top-2/3 h-px bg-white/45" />
            <div className="absolute inset-0 rounded-2xl ring-2 ring-white/80 ring-inset" />
          </div>
        </div>

        <div className="flex items-center gap-3">
          <span className="text-ink-muted text-xs">کوچک</span>
          <input
            type="range"
            min={1}
            max={MAX_ZOOM}
            step={0.01}
            value={zoom}
            aria-label="بزرگ‌نمایی"
            onChange={(event) => setZoomClamped(Number(event.target.value))}
            className="accent-brand flex-1"
          />
          <span className="text-ink-muted text-xs">بزرگ</span>
          <Button
            variant="secondary"
            size="sm"
            onClick={() => {
              setZoom(1);
              setCenter({ x: 0.5, y: 0.5 });
            }}
          >
            از نو
          </Button>
        </div>

        {small && (
          <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300">
            بخش انتخاب‌شده کوچک‌تر از اندازهٔ بنر است و کمی تار دیده می‌شود. اگر می‌شود،
            کمتر بزرگ‌نمایی کنید یا تصویر بزرگ‌تری بدهید.
          </p>
        )}
      </div>
    </Modal>
  );
}
