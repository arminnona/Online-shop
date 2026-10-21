"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState, type ReactNode } from "react";

import { IconArrowLeft, IconArrowRight } from "@/components/shop/icons";
import type { ShopBanner } from "@/lib/api/banners";
import { bannerAspect } from "@/lib/banner-size";
import { cn } from "@/lib/cn";

/** هر اسلاید چند میلی‌ثانیه می‌ماند. */
const INTERVAL_MS = 5500;

/**
 * اسلایدر بنرهای صفحهٔ اصلی.
 *
 * **اسکرولِ واقعی با `scroll-snap`، نه جابه‌جایی با transform.** کشیدن
 * با انگشت، اینرسی و قفل شدن روی هر اسلاید را خودِ مرورگر می‌دهد و
 * درست‌تر از هر کتابخانه‌ای؛ جاوااسکریپت فقط چرخش خودکار و نقطه‌ها را
 * دارد.
 *
 * چرخش خودکار وقتی **نمی‌چرخد** که: ماوس روی بنر است یا فوکوس داخلش،
 * تب پنهان است، کاربر «کاهش حرکت» را خواسته، یا فقط یک بنر هست. بنری
 * که زیر دست کاربر عوض شود، کلیکش را به اسلاید دیگری می‌برد.
 *
 * ارتفاع از **اندازهٔ ثابت بنر** می‌آید (`banner-size.ts`) و نه از
 * تصویر؛ بنرهایی با نسبت متفاوت نباید صفحه را با هر اسلاید بالا و
 * پایین ببرند.
 */
export function BannerCarousel({
  banners,
  variant,
  className,
  fallback,
}: {
  banners: ShopBanner[];
  variant: "desktop" | "mobile";
  className?: string;
  /** وقتی هیچ بنری تعریف نشده. */
  fallback: ReactNode;
}) {
  const track = useRef<HTMLDivElement>(null);
  const [active, setActive] = useState(0);
  const [paused, setPaused] = useState(false);

  const count = banners.length;

  const goTo = useCallback((index: number) => {
    const element = track.current;
    const slide = element?.children[index] as HTMLElement | undefined;

    if (element === null || slide === undefined) return;

    // `offsetLeft` در RTL منفی است و `scrollLeft` هم؛ هر دو از یک مبدأند.
    element.scrollTo({ left: slide.offsetLeft, behavior: "smooth" });
  }, []);

  // اسلاید فعال از روی اسکرول خوانده می‌شود، پس کشیدن با انگشت هم نقطه‌ها
  // را درست نگه می‌دارد.
  useEffect(() => {
    const element = track.current;

    if (element === null) return;

    const onScroll = () => {
      const width = element.clientWidth;
      if (width === 0) return;
      setActive(Math.round(Math.abs(element.scrollLeft) / width));
    };

    element.addEventListener("scroll", onScroll, { passive: true });

    return () => element.removeEventListener("scroll", onScroll);
  }, []);

  useEffect(() => {
    if (count < 2 || paused) return;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

    const timer = window.setInterval(() => {
      if (document.hidden) return;
      goTo((active + 1) % count);
    }, INTERVAL_MS);

    return () => window.clearInterval(timer);
  }, [active, count, paused, goTo]);

  if (count === 0) return <>{fallback}</>;

  // قاب نسبت ثابت بنر را دارد (همان که ابزار برش می‌سازد)؛ تصویری با نسبت
  // دیگر در آن `cover` می‌شود و اسلایدها هم‌قد می‌مانند.
  const ratio = bannerAspect(variant);

  return (
    <section
      aria-roledescription="carousel"
      aria-label="بنرهای فروشگاه"
      className={cn("group/banner relative overflow-hidden", className)}
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <div
        ref={track}
        className="no-scrollbar relative flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain"
        style={{ aspectRatio: String(ratio) }}
      >
        {banners.map((banner, index) => (
          <Slide
            key={banner.id}
            banner={banner}
            variant={variant}
            index={index}
            count={count}
          />
        ))}
      </div>

      {count > 1 && (
        <>
          <div className="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
            {banners.map((banner, index) => (
              <button
                key={banner.id}
                type="button"
                aria-label={`بنر ${index + 1}`}
                aria-current={index === active}
                onClick={() => goTo(index)}
                className={cn(
                  "h-1.5 rounded-full bg-white shadow-[0_1px_4px_rgb(0_0_0/0.35)] transition-all duration-(--motion-hover)",
                  index === active
                    ? "w-6 opacity-100"
                    : "w-1.5 opacity-60 hover:opacity-90",
                )}
              />
            ))}
          </div>

          {variant === "desktop" && (
            <>
              <ArrowButton
                side="start"
                label="بنر قبلی"
                onClick={() => goTo((active - 1 + count) % count)}
              />
              <ArrowButton
                side="end"
                label="بنر بعدی"
                onClick={() => goTo((active + 1) % count)}
              />
            </>
          )}
        </>
      )}
    </section>
  );
}

function Slide({
  banner,
  variant,
  index,
  count,
}: {
  banner: ShopBanner;
  variant: "desktop" | "mobile";
  index: number;
  count: number;
}) {
  const image = variant === "mobile" ? (banner.mobile ?? banner.desktop) : banner.desktop;
  const alt = banner.title ?? "بنر فروشگاه";

  const picture = (
    // تصویرها با Caddy از دیسک API سرو می‌شوند.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={image.url}
      alt={alt}
      width={image.width}
      height={image.height}
      // اولین بنر بالای صفحه است و باید زود برسد؛ بقیه بعداً.
      loading={index === 0 ? "eager" : "lazy"}
      fetchPriority={index === 0 ? "high" : "auto"}
      className="size-full object-cover"
      draggable={false}
    />
  );

  const className = "block size-full shrink-0 snap-start snap-always";
  const label = `${index + 1} از ${count}`;

  if (banner.link === null || banner.link === "") {
    return (
      <div
        role="group"
        aria-roledescription="slide"
        aria-label={label}
        className={className}
      >
        {picture}
      </div>
    );
  }

  // لینک داخلی با Link (بی‌بارگذاری دوباره)، نشانی بیرونی در تب تازه.
  return banner.link.startsWith("/") ? (
    <Link href={banner.link} aria-label={`${alt} (${label})`} className={className}>
      {picture}
    </Link>
  ) : (
    <a
      href={banner.link}
      target="_blank"
      rel="noopener noreferrer"
      aria-label={`${alt} (${label})`}
      className={className}
    >
      {picture}
    </a>
  );
}

function ArrowButton({
  side,
  label,
  onClick,
}: {
  side: "start" | "end";
  label: string;
  onClick: () => void;
}) {
  // در RTL «قبلی» سمت راست است و فلشش به راست اشاره می‌کند.
  const Icon = side === "start" ? IconArrowRight : IconArrowLeft;

  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className={cn(
        "text-ink absolute top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/85 opacity-0 shadow-lg backdrop-blur transition duration-(--motion-hover) group-hover/banner:opacity-100 hover:bg-white focus-visible:opacity-100",
        side === "start" ? "start-4" : "end-4",
      )}
    >
      <Icon className="size-5" />
    </button>
  );
}
