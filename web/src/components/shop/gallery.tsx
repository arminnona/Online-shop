"use client";

import { useState } from "react";

import type { ShopImage } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * گالری تصویر کالا.
 *
 * تصویر بزرگ **نسخه کامل** است و بندانگشتی‌ها نسخه ۴۰۰ پیکسلی: نوار
 * پایین ده تصویر دارد و فرستادن ده تصویر ۱۶۰۰ پیکسلی برای ده مربع
 * کوچک، همان اشتباهی است که فهرست فروشگاه هم نمی‌کند.
 *
 * ترتیب از سرور می‌آید (تصویر اصلی اول)، پس اینجا مرتب‌سازی نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۴
 */
export function Gallery({ images, name }: { images: ShopImage[]; name: string }) {
  const [active, setActive] = useState(0);

  if (images.length === 0) {
    return (
      <div className="glass-card text-ink-muted grid aspect-square place-items-center rounded-2xl text-sm">
        بدون تصویر
      </div>
    );
  }

  const shown = images[Math.min(active, images.length - 1)];

  return (
    <div className="space-y-3">
      <div className="glass-card bg-page-tint aspect-square overflow-hidden rounded-2xl">
        {/* eslint-disable-next-line @next/next/no-img-element -- تصویرها با
            Caddy از دیسک API سرو می‌شوند، نه از پوشه public نکست. */}
        <img
          src={shown.url}
          alt={shown.alt ?? name}
          width={shown.width ?? undefined}
          height={shown.height ?? undefined}
          className="size-full object-contain"
        />
      </div>

      {images.length > 1 && (
        <ul className="flex gap-2 overflow-x-auto pb-1">
          {images.map((image, index) => (
            <li key={image.url}>
              <button
                type="button"
                aria-label={`تصویر ${index + 1}`}
                aria-current={index === active}
                onClick={() => setActive(index)}
                className={cn(
                  "bg-page-tint size-16 shrink-0 overflow-hidden rounded-xl border-2 transition",
                  index === active ? "border-brand" : "border-transparent",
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
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
