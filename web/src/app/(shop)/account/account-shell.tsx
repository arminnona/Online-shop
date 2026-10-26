"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

import {
  IconArrowLeft,
  IconArrowRight,
  IconClock,
  IconHeadset,
  IconHeart,
  IconInstall,
  IconLogout,
  IconPin,
  IconPriceList,
  IconReceipt,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { IconGrid } from "@/components/shop/icons";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { useAuth, useLogout } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { startInstall, useInstall } from "@/lib/pwa";

/**
 * چیدمان پنل مشتری.
 *
 * **زیر همان چیدمان `(shop)` است** و پوسته (هدر، سبد، نوار پایین گوشی) را
 * از آن می‌گیرد، نه یک نسخهٔ جدا: مشتری بین «سفارش‌های من» و خرید بعدی
 * مدام جابجا می‌شود. اگر پنل پوسته خودش را می‌ساخت، رفتن از فروشگاه به حساب
 * نوار پایین را از نو می‌ساخت و لغزش نام زبانه نمی‌آمد. پنل ادمین پوسته
 * خودش را دارد چون کار دیگری است.
 *
 * **ناوبری روی دسکتاپ یک ستون کناری است و روی گوشی مثل اپ.** صفحهٔ
 * اصلی حساب منوی لیستی (`AccountMenu`) دارد؛ هر بخش
 * دیگر یک نوار بالای «بازگشت + عنوان» می‌گیرد. ریل افقی زبانه‌ها (کپی
 * دسکتاپ) کنار گذاشته شد: هشت زبانه‌اش نصفشان پشت لبه پنهان بود.
 *
 * نبودن نشست اینجا **خطا نیست، دعوت به ورود است.** صفحه‌ای که ۴۰۱
 * نشان بدهد، به مشتری نمی‌گوید چه کند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function AccountShell({ children }: { children: ReactNode }) {
  return <Guard>{children}</Guard>;
}

const TABS = [
  { href: "/account", label: "داشبورد", icon: IconGrid },
  { href: "/account/orders", label: "سفارش‌ها", icon: IconReceipt },
  { href: "/account/invoices", label: "فاکتورها", icon: IconPriceList },
  { href: "/account/credit", label: "اعتبار هدیه", icon: IconWallet },
  { href: "/account/cheques", label: "چک‌های من", icon: IconClock },
  { href: "/account/addresses", label: "آدرس‌ها", icon: IconPin },
  { href: "/account/wishlist", label: "علاقه‌مندی‌ها", icon: IconHeart },
  { href: "/account/tickets", label: "پشتیبانی", icon: IconHeadset },
  { href: "/account/profile", label: "پروفایل", icon: IconUser },
] as const;

function Guard({ children }: { children: ReactNode }) {
  const { user, isLoading } = useAuth();
  const logout = useLogout();
  const pathname = usePathname();

  if (isLoading) {
    return <LoadingBlock />;
  }

  // پنل مشتری برای حساب کارمند معنا ندارد (سفارش و اعتبار هدیه ندارد) و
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
              : "حساب شما حساب مشتری نیست و سفارش یا اعتبار هدیه ندارد. برای خرید با حساب مشتری وارد شوید."}
          </p>
        </div>

        <div className="flex flex-wrap justify-center gap-2">
          {isStaff && (
            <Button asChild className="h-11 rounded-2xl">
              <Link href="/admin">رفتن به پنل ادمین</Link>
            </Button>
          )}
          {user.type === "partner" && (
            <Button asChild className="h-11 rounded-2xl">
              <Link href="/partner">رفتن به پنل شریک</Link>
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
            سفارش‌ها، اعتبار هدیه و آدرس‌هایتان اینجاست.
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

  const title = TABS.find((tab) => isActive(tab.href))?.label ?? "پنل من";
  const displayName = user.name ?? user.mobile;

  return (
    <div className="lg:grid lg:grid-cols-[15rem_1fr] lg:items-start lg:gap-6">
      {/* ستون کناری فقط دسکتاپ: می‌چسبد تا در صفحهٔ بلند سفارش‌ها هم در
          دسترس بماند. */}
      <aside className="space-y-3 max-lg:hidden lg:sticky lg:top-40">
        <div className="glass-card flex items-center gap-3 rounded-3xl p-4">
          <span className="brand-wash grid size-11 shrink-0 place-items-center rounded-2xl text-base font-bold text-white">
            {displayName.slice(0, 1)}
          </span>

          <span className="min-w-0 flex-1">
            <span className="block truncate text-sm font-bold">{displayName}</span>
          </span>
        </div>

        <nav aria-label="بخش‌های پنل">
          <ul className="glass-card space-y-1 rounded-3xl p-2">
            {TABS.map((tab) => {
              const on = isActive(tab.href);

              return (
                <li key={tab.href}>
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

      <div className="min-w-0 space-y-5 lg:space-y-6">
        {/* گوشی: صفحهٔ اصلی منو دارد؛ بقیه یک نوار «بازگشت + عنوان». */}
        {pathname !== "/account" && (
          <div className="lg:hidden">
            <SubHeader title={title} back={backTarget(pathname)} />
          </div>
        )}

        <h1 className="text-2xl font-bold max-lg:hidden">{title}</h1>

        {children}
      </div>
    </div>
  );
}

/** والد یک صفحهٔ پنل: جزئیات سفارش به فهرست سفارش‌ها، بقیه به داشبورد. */
function backTarget(pathname: string): string {
  const parts = pathname.split("/").filter(Boolean);
  // /account/orders/12 ← /account/orders
  return parts.length > 2 ? `/${parts.slice(0, -1).join("/")}` : "/account";
}

/* ─── گوشی ────────────────────────────────────────────────────────── */

function SubHeader({ title, back }: { title: string; back: string }) {
  return (
    <div className="flex items-center gap-2">
      <Link
        href={back}
        aria-label="بازگشت"
        className="bg-surface ring-line/70 grid size-11 shrink-0 place-items-center rounded-2xl ring-1 transition active:scale-95"
      >
        <IconArrowRight className="size-5" />
      </Link>
      <h1 className="min-w-0 truncate text-lg font-bold">{title}</h1>
    </div>
  );
}

/**
 * منوی لیستیِ حساب برای گوشی: هر بخش یک ردیف ۵۶ پیکسلی با آیکون و فلش.
 * داشبورد (`/account`) خودش در فهرست نیست؛ منو روی همان صفحه است.
 */
export function AccountMenu() {
  const logout = useLogout();
  const install = useInstall();
  const items = TABS.filter((tab) => tab.href !== "/account");
  // راه دوم نصب، برای کسی که پیام پایین صفحه را بسته است.
  const installable =
    install !== null &&
    install.os !== "other" &&
    !install.standalone &&
    !install.installed;

  return (
    <nav aria-label="بخش‌های پنل" className="space-y-3 lg:hidden">
      <ul className="bg-surface ring-line/70 divide-line/60 divide-y overflow-hidden rounded-3xl ring-1">
        {items.map((tab) => (
          <li key={tab.href}>
            <Link
              href={tab.href}
              className="active:bg-page-tint flex min-h-14 items-center gap-3 px-4 py-2 transition"
            >
              <span className="bg-brand-tint text-brand-fg grid size-9 shrink-0 place-items-center rounded-xl">
                <tab.icon className="size-5" />
              </span>
              <span className="flex-1 text-sm font-medium">{tab.label}</span>
              <IconArrowLeft className="text-ink-muted size-4" />
            </Link>
          </li>
        ))}
      </ul>

      {installable && (
        <button
          type="button"
          onClick={() => void startInstall()}
          className="bg-brand-tint ring-brand/20 flex min-h-14 w-full items-center gap-3 rounded-3xl px-4 py-2 text-start ring-1 transition active:scale-[0.99]"
        >
          <span className="btn-brand grid size-9 shrink-0 place-items-center rounded-xl">
            <IconInstall className="size-5" />
          </span>
          <span className="min-w-0 flex-1">
            <span className="text-brand-fg block text-sm font-bold">نصب اپلیکیشن</span>
            <span className="text-ink-muted block text-[11px]">
              روی صفحهٔ اصلی گوشی، تمام‌صفحه و سریع
            </span>
          </span>
          <IconArrowLeft className="text-ink-muted size-4" />
        </button>
      )}

      <button
        type="button"
        onClick={() => logout.mutate()}
        disabled={logout.isPending}
        className="bg-surface ring-line/70 flex min-h-14 w-full items-center gap-3 rounded-3xl px-4 py-2 text-start text-rose-600 ring-1 transition active:scale-[0.99] disabled:opacity-60 dark:text-rose-400"
      >
        <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-rose-500/10">
          <IconLogout className="size-5" />
        </span>
        <span className="text-sm font-medium">خروج از حساب</span>
      </button>
    </nav>
  );
}
