"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

import {
  IconArrowLeft,
  IconHeart,
  IconPin,
  IconReceipt,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { IconGrid } from "@/components/shop/icons";
import { ShopShell } from "@/components/shop/shop-shell";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { AuthProvider, useAuth, useLogout } from "@/lib/auth";
import { cn } from "@/lib/cn";

/**
 * چیدمان پنل مشتری.
 *
 * **داخل پوسته فروشگاه** می‌نشیند و نه در یک پوسته جدا: مشتری بین
 * «سفارش‌های من» و خرید بعدی مدام جابجا می‌شود، و هدر و سبد باید سر
 * جایشان بمانند. پنل ادمین پوسته خودش را دارد چون کار دیگری است.
 *
 * **ناوبری روی دسکتاپ یک ستون کناری است و روی گوشی یک ریل افقی.** پنج
 * بخش در یک ردیف قرص‌مانند، روی گوشی سرریز می‌کرد و روی دسکتاپ نصف عرض
 * صفحه را خالی می‌گذاشت.
 *
 * نبودن نشست اینجا **خطا نیست، دعوت به ورود است.** صفحه‌ای که ۴۰۱
 * نشان بدهد، به مشتری نمی‌گوید چه کند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function AccountShell({ children }: { children: ReactNode }) {
  return (
    <AuthProvider>
      <ShopShell>
        <Guard>{children}</Guard>
      </ShopShell>
    </AuthProvider>
  );
}

const TABS = [
  { href: "/account", label: "داشبورد", icon: IconGrid },
  { href: "/account/orders", label: "سفارش‌ها", icon: IconReceipt },
  { href: "/account/credit", label: "کیف اعتبار", icon: IconWallet },
  { href: "/account/addresses", label: "آدرس‌ها", icon: IconPin },
  { href: "/account/wishlist", label: "علاقه‌مندی‌ها", icon: IconHeart },
  { href: "/account/profile", label: "پروفایل", icon: IconUser },
] as const;

function Guard({ children }: { children: ReactNode }) {
  const { user, isLoading } = useAuth();
  const logout = useLogout();
  const pathname = usePathname();

  if (isLoading) {
    return <LoadingBlock />;
  }

  // پنل مشتری برای حساب کارمند معنا ندارد (سفارش و کیف اعتبار ندارد) و
  // درخواست‌هایش خطا می‌دهد؛ به‌جایش پیام روشن و راه رفتن به پنل ادمین.
  if (user !== null && user.type !== "customer") {
    const isStaff = user.type === "staff";

    return (
      <div className="glass-card mx-auto max-w-md space-y-4 rounded-4xl px-6 py-12 text-center">
        <span className="bg-brand-tint text-brand mx-auto grid size-16 place-items-center rounded-full">
          <IconUser className="size-7" />
        </span>

        <div className="space-y-1">
          <h1 className="text-lg font-bold">این پنل مخصوص مشتری‌هاست</h1>
          <p className="text-ink-muted text-sm">
            {isStaff
              ? "شما با حساب کارمند وارد شده‌اید. برای کار با فروشگاه از پنل ادمین استفاده کنید."
              : "حساب شما حساب مشتری نیست و سفارش یا کیف اعتبار ندارد. برای خرید با حساب مشتری وارد شوید."}
          </p>
        </div>

        <div className="flex flex-wrap justify-center gap-2">
          {isStaff && (
            <Button asChild className="h-11 rounded-2xl">
              <Link href="/admin">رفتن به پنل ادمین</Link>
            </Button>
          )}
          <Button
            variant="secondary"
            className="h-11 rounded-2xl"
            loading={logout.isPending}
            onClick={() => logout.mutate()}
          >
            خروج از حساب
          </Button>
        </div>
      </div>
    );
  }

  if (user === null) {
    return (
      <div className="glass-card mx-auto max-w-md space-y-4 rounded-4xl px-6 py-12 text-center">
        <span className="bg-brand-tint text-brand mx-auto grid size-16 place-items-center rounded-full">
          <IconUser className="size-7" />
        </span>

        <div className="space-y-1">
          <h1 className="text-lg font-bold">برای دیدن پنل خود وارد شوید</h1>
          <p className="text-ink-muted text-sm">
            سفارش‌ها، کیف اعتبار و آدرس‌هایتان اینجاست.
          </p>
        </div>

        <Button asChild className="h-11 rounded-2xl">
          <Link href={`/login?next=${encodeURIComponent(pathname)}`}>
            ورود
            <IconArrowLeft className="size-4" />
          </Link>
        </Button>
      </div>
    );
  }

  const isActive = (href: string) =>
    href === "/account" ? pathname === "/account" : pathname.startsWith(href);

  return (
    <div className="grid gap-6 lg:grid-cols-[15rem_1fr] lg:items-start">
      {/* ستون کناری: روی دسکتاپ می‌چسبد تا در صفحه بلند سفارش‌ها هم در
          دسترس بماند. */}
      <aside className="space-y-3 lg:sticky lg:top-40">
        <div className="glass-card flex items-center gap-3 rounded-3xl p-4">
          <span className="brand-wash grid size-11 shrink-0 place-items-center rounded-2xl text-base font-bold text-white">
            {(user.name ?? user.mobile).slice(0, 1)}
          </span>

          <span className="min-w-0 flex-1">
            <span className="block truncate text-sm font-bold">{user.name ?? user.mobile}</span>
            {user.customer != null && (
              <span className="text-ink-muted block truncate text-xs">
                گروه {user.customer.group_name}
              </span>
            )}
          </span>
        </div>

        <nav aria-label="بخش‌های پنل">
          {/* روی گوشی ریل افقی، روی دسکتاپ ستون. */}
          <ul className="rail glass-card -mx-4 rounded-none px-4 py-2 lg:mx-0 lg:block lg:space-y-1 lg:rounded-3xl lg:p-2">
            {TABS.map((tab) => {
              const on = isActive(tab.href);

              return (
                <li key={tab.href} className="lg:w-full">
                  <Link
                    href={tab.href}
                    aria-current={on ? "page" : undefined}
                    className={cn(
                      "flex items-center gap-2.5 rounded-2xl px-3 py-2.5 text-sm whitespace-nowrap transition",
                      on
                        ? "bg-brand-tint text-brand font-medium"
                        : "text-ink-muted hover:bg-page-tint hover:text-ink",
                    )}
                  >
                    <tab.icon className="size-4.5 shrink-0" />
                    {tab.label}
                  </Link>
                </li>
              );
            })}
          </ul>
        </nav>

        <Button
          variant="ghost"
          size="sm"
          className="w-full"
          loading={logout.isPending}
          onClick={() => logout.mutate()}
        >
          خروج از حساب
        </Button>
      </aside>

      <div className="min-w-0 space-y-6">
        <h1 className="text-xl font-bold sm:text-2xl">
          {TABS.find((tab) => isActive(tab.href))?.label ?? "پنل من"}
        </h1>

        {children}
      </div>
    </div>
  );
}
