"use client";

import { SiteMark } from "@/components/shop/site-mark";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";

import { IconArrowRight, IconPhone, IconSearch } from "@/components/shop/icons";
import { SearchSheet } from "@/components/shop/mobile/search-sheet";
import { cn } from "@/lib/cn";

/**
 * هدر فروشگاه روی گوشی و تبلت.
 *
 * **یک بلوک برندی، نه نوار سفیدِ کوچک‌شدهٔ دسکتاپ.** همان پوستهٔ
 * `brand-wash` که نوارهای «جدیدترین» و «خرید اعتباری» دارند، اینجا بالای
 * صفحه می‌نشیند و پایینش گرد است؛ صفحه از همان نگاه اول رنگ و هویت
 * فروشگاه را دارد و شبیه اپ است، نه سایتی که فشرده شده.
 *
 * **جستجو یک دکمه است و نه کادر.** تایپ در کادری که بالای صفحه چسبیده،
 * روی گوشی یعنی صفحه‌کلیدی که نیمی از پیشنهادها را می‌پوشاند. دکمه یک
 * صفحهٔ جستجوی کامل باز می‌کند که همهٔ جایش مال نتیجه‌هاست.
 *
 * با اسکرول، ردیف نام فروشگاه جمع می‌شود و فقط جستجو می‌ماند — همان
 * چیزی که وسط صفحه به کار می‌آید.
 */
export function MobileHeader({
  name,
  logoUrl,
  tagline,
  phone,
}: {
  name: string;
  logoUrl: string | null;
  tagline: string | null;
  phone: string | null;
}) {
  const [compact, setCompact] = useState(false);
  const [searching, setSearching] = useState(false);
  const router = useRouter();
  const pathname = usePathname();

  // صفحهٔ کالا و پکیج نوار زبانه ندارند؛ راه برگشت باید در هدر باشد.
  const showBack = pathname.startsWith("/products/") || pathname.startsWith("/packages/");

  const goBack = () => {
    // بدون تاریخچه (لینک مستقیم)، «بازگشت» به خانه می‌رود و نه جایی بیرون از سایت.
    if (window.history.length > 1) router.back();
    else router.push("/");
  };

  useEffect(() => {
    // با فاصلهٔ برگشتی (hysteresis): نزدیکِ مرز، هدر بین دو حالت نلرزد.
    const onScroll = () => {
      setCompact((was) => (was ? window.scrollY > 24 : window.scrollY > 72));
    };

    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();

    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  return (
    <>
      <header className="sticky top-0 z-40 lg:hidden">
        <div className="brand-wash rounded-b-[1.75rem] px-4 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3.5 [--wash-ring:64px]">
          <div
            className={cn(
              "grid transition-[grid-template-rows,opacity] duration-(--motion-hover) ease-(--ease-soft)",
              compact ? "grid-rows-[0fr] opacity-0" : "grid-rows-[1fr] opacity-100",
            )}
          >
            <div className="overflow-hidden">
              <div className="flex items-center gap-3 pb-3.5">
                <Link href="/" className="flex min-w-0 flex-1 items-center gap-2.5">
                  <SiteMark
                    name={name}
                    logoUrl={logoUrl}
                    boxClassName="grid size-10 shrink-0 place-items-center rounded-2xl bg-white/15 text-base font-bold ring-1 ring-white/20"
                  />
                  <span className="min-w-0">
                    <span className="block truncate text-base leading-6 font-bold">
                      {name}
                    </span>
                    {tagline !== null && tagline !== "" && (
                      <span className="block truncate text-[11px] leading-4 text-white/70">
                        {tagline}
                      </span>
                    )}
                  </span>
                </Link>

                {phone !== null && phone !== "" && (
                  <a
                    href={`tel:${phone}`}
                    aria-label="تماس با فروشگاه"
                    className="grid size-10 shrink-0 place-items-center rounded-2xl bg-white/12 ring-1 ring-white/15 transition active:scale-95"
                  >
                    <IconPhone className="size-5" />
                  </a>
                )}
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2">
            {showBack && (
              <button
                type="button"
                onClick={goBack}
                aria-label="بازگشت"
                className="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/15 ring-1 ring-white/20 transition active:scale-95"
              >
                <IconArrowRight className="size-5" />
              </button>
            )}

            <button
              type="button"
              onClick={() => setSearching(true)}
              className="bg-surface text-ink-muted flex h-12 min-w-0 flex-1 items-center gap-2.5 rounded-2xl px-4 text-start text-sm shadow-[0_10px_24px_-14px_rgb(0_0_0/0.6)] transition active:scale-[0.99]"
            >
              <IconSearch className="text-brand-fg size-5 shrink-0" />
              <span className="truncate">جستجو در {name}…</span>
            </button>
          </div>
        </div>
      </header>

      <SearchSheet open={searching} onClose={() => setSearching(false)} />
    </>
  );
}
