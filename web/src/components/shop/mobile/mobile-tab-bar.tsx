"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

import {
  IconBasket,
  IconCheque,
  IconHome,
  IconPriceList,
  IconUser,
} from "@/components/shop/icons";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * نوار زبانه‌های پایین صفحه روی گوشی — ساده و شناور.
 *
 * **پنج آیکون؛ فقط زبانهٔ فعال نام دارد.** آیکون فعال رنگ تم می‌گیرد و کمی بالا
 * می‌رود، و نام صفحه زیرش می‌نشیند. بقیه خاکستری‌اند و فقط آیکون دارند.
 *
 * ترتیب (راست‌به‌چپ): لیست قیمت، خرید اعتباری، **خانه (وسط)**، سبد، حساب.
 *
 * **خودِ نام می‌لغزد.** با عوض شدن صفحه، نام به زبانهٔ تازه می‌رود؛ منحنی
 * انیمیشن کمی «رد می‌شود و برمی‌گردد» (overshoot) تا زنده حس شود. رنگ آیکون
 * تازه با کمی تأخیر روشن می‌شود تا هم‌زمان با رسیدن نام باشد.
 *
 * **سبد غیرخالی** یک سایهٔ هم‌شکل آیکون دارد که بزرگ و محو می‌شود، به‌جای
 * برچسب عددی قرمز. تعداد برای صفحه‌خوان در متن مخفی می‌ماند.
 *
 * **روی صفحهٔ کالا و پرداخت نیست.** آنجا پایین صفحه مالِ دکمهٔ خرید است،
 * و دو نوار روی هم یعنی یک‌پنجمِ صفحه برای دکمه‌ها.
 */
export function MobileTabBar({
  cartCount,
  signedIn,
}: {
  cartCount: number;
  signedIn: boolean;
}) {
  const pathname = usePathname();

  const items = [
    {
      href: "/price-list",
      label: "لیست قیمت",
      icon: IconPriceList,
      match: ["/price-list"],
    },
    { href: "/cheque", label: "خرید اعتباری", icon: IconCheque, match: ["/cheque"] },
    { href: "/", label: "خانه", icon: IconHome, match: [] },
    {
      href: "/cart",
      label: "سبد خرید",
      icon: IconBasket,
      match: ["/cart"],
      badge: cartCount,
    },
    {
      href: signedIn ? "/account" : "/login",
      label: signedIn ? "حساب من" : "ورود",
      icon: IconUser,
      match: ["/account", "/login"],
    },
  ];

  const activeIndex = items.findIndex((item) =>
    item.href === "/"
      ? pathname === "/"
      : item.match.some((prefix) => pathname.startsWith(prefix)),
  );

  if (hidesTabBar(pathname)) return null;

  return (
    <nav
      aria-label="ناوبری اصلی"
      className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-40 lg:hidden"
    >
      <ul className="ring-brand/15 relative grid h-16 grid-cols-5 rounded-[1.75rem] bg-[color-mix(in_oklab,var(--brand)_7%,var(--surface))] shadow-[0_14px_34px_-14px_color-mix(in_oklab,var(--brand)_55%,transparent)] ring-1">
        {items.map((item, index) => {
          const on = index === activeIndex;
          const Icon = item.icon;
          const filled = item.badge !== undefined && item.badge > 0;

          return (
            <li key={item.href}>
              <Link
                href={item.href}
                aria-current={on ? "page" : undefined}
                aria-label={item.label}
                className="flex h-full items-center justify-center transition-transform active:scale-90"
              >
                <span
                  className={cn(
                    "relative grid place-items-center transition-[color,transform] duration-300",
                    on ? "text-brand delay-150" : "text-brand/45",
                    // جا برای نام صفحه زیر آیکون.
                    on && "-translate-y-1.5",
                  )}
                >
                  {filled && <Icon className="cart-echo absolute size-6" />}
                  <Icon className="relative size-6" />
                </span>

                {filled && (
                  <span className="sr-only">{toPersianDigits(item.badge ?? 0)} کالا</span>
                )}
              </Link>
            </li>
          );
        })}

        {/* نام زبانهٔ فعال که خودش می‌لغزد؛ در راست‌به‌چپ زبانهٔ اول سمت راست است، پس
            جابه‌جایی منفی می‌شود. */}
        <li
          aria-hidden
          className="pointer-events-none absolute start-0 bottom-1.5 flex h-4 w-1/5 items-center justify-center transition-[transform,opacity] duration-500"
          style={{
            transform: `translateX(${-Math.max(0, activeIndex) * 100}%)`,
            // رد شدنِ نرم و پرجان، مگر مقصد یکی از دو لبهٔ نوار باشد: آنجا
            // «رد شدن» یعنی بیرون زدن نام از نوار، پس بدون آن می‌نشیند.
            transitionTimingFunction:
              activeIndex === 0 || activeIndex === items.length - 1
                ? "cubic-bezier(0.22, 1, 0.36, 1)"
                : "cubic-bezier(0.34, 1.7, 0.5, 1)",
            opacity: activeIndex === -1 ? 0 : 1,
          }}
        >
          <span className="text-brand text-[10.5px] leading-none font-bold whitespace-nowrap">
            {items[Math.max(0, activeIndex)].label}
          </span>
        </li>
      </ul>
    </nav>
  );
}

/** صفحه‌هایی که پایینشان دکمهٔ خرید یا پرداخت خودشان را دارد. */
export function hidesTabBar(pathname: string): boolean {
  return (
    pathname.startsWith("/products/") ||
    pathname.startsWith("/packages/") ||
    pathname.startsWith("/checkout")
  );
}
