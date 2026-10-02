"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState, type ReactNode } from "react";

import { AdminLogin } from "@/components/admin/admin-login";
import {
  IconBox,
  IconClose,
  IconGrid,
  IconList,
  IconMenu,
  IconReceipt,
  IconShield,
  IconSpark,
  IconTag,
  IconTruck,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { ThemeToggle } from "@/components/shop/theme-toggle";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useAuth, useLogout } from "@/lib/auth";
import { cn } from "@/lib/cn";

/**
 * چارچوب پنل ادمین: نگهبان ورود، منوی کنار و سرصفحه.
 *
 * منو بر اساس دسترسی‌های کاربر فیلتر می‌شود — ولی این فقط راحتی است.
 * اگر کسی آدرس را دستی بزند، خود API با ۴۰۳ جلویش را می‌گیرد.
 *
 * **ظاهر اینجا عمداً آرام‌تر از فروشگاه است.** شیشه روی پوسته (سرصفحه،
 * منو، کارت‌های خلاصه) می‌نشیند، ولی جدول‌ها و فرم‌های پرجزئیات
 * `plain-surface` می‌مانند: پس‌زمینه نیمه‌شفاف زیر یک جدول بیست‌ستونی
 * خواندن را سخت می‌کند، نه قشنگ (قاعده خوانایی SPEC بخش ۲۰).
 *
 * @see docs/SPEC.md بخش ۱۷ و ۱۸ و ۲۰
 */

type IconComponent = (props: { className?: string }) => ReactNode;

interface NavItem {
  href: string;
  label: string;
  icon: IconComponent;
  /** دسترسی لازم؛ نبودنش یعنی برای همه کارمندان. */
  permission?: string;
  /**
   * بخش‌هایی که هنوز ساخته نشده‌اند، غیرفعال نشان داده می‌شوند.
   *
   * **این پرچم دستی است و با ساخته شدن صفحه خودکار عوض نمی‌شود.** یک
   * بار همین باعث شد «قیمت‌ها» و «تنظیمات» که کامل ساخته شده بودند،
   * ماه‌ها «به‌زودی» بمانند و از دسترس بیرون. هر صفحه تازه در
   * `src/app/admin/` که اضافه می‌شود، همین‌جا هم باید `ready: true`
   * بگیرد.
   */
  ready?: boolean;
}

interface NavGroup {
  title: string;
  items: NavItem[];
}

const NAV: NavGroup[] = [
  {
    title: "کاتالوگ",
    items: [
      {
        href: "/admin/categories",
        label: "دسته‌ها و مشخصات",
        icon: IconGrid,
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/products",
        label: "محصول‌ها",
        icon: IconBox,
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/packages",
        label: "پکیج‌ها",
        icon: IconBox,
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/units",
        label: "واحدهای فروش",
        icon: IconList,
        permission: "catalog.view",
        ready: true,
      },
    ],
  },
  {
    title: "فروش",
    items: [
      {
        href: "/admin/orders",
        label: "سفارش‌ها",
        icon: IconReceipt,
        permission: "orders.view",
        ready: true,
      },
      {
        href: "/admin/payments",
        label: "پرداخت‌ها و چک‌ها",
        icon: IconWallet,
        permission: "payments.view",
        ready: true,
      },
      {
        href: "/admin/prices",
        label: "قیمت‌ها و سقف‌ها",
        icon: IconTag,
        permission: "prices.view",
        ready: true,
      },
      {
        href: "/admin/customers",
        label: "مشتری‌ها و گروه‌ها",
        icon: IconUser,
        permission: "customers.view",
      },
    ],
  },
  {
    title: "انبار و شرکا",
    items: [
      {
        href: "/admin/inventory",
        label: "موجودی و رسیدها",
        icon: IconTruck,
        permission: "inventory.view",
        ready: true,
      },
      {
        href: "/admin/ownership",
        label: "دفتر مالکیت",
        icon: IconList,
        permission: "ownership.view",
      },
      {
        href: "/admin/partners",
        label: "شرکا",
        icon: IconUser,
        permission: "partners.view",
        ready: true,
      },
      {
        href: "/admin/credit",
        label: "اعتبار",
        icon: IconWallet,
        permission: "credit.view",
        ready: true,
      },
    ],
  },
  {
    title: "سیستم",
    items: [
      {
        href: "/admin/reports",
        label: "گزارش‌ها",
        icon: IconSpark,
        permission: "reports.sales",
      },
      {
        href: "/admin/users",
        label: "کاربران و نقش‌ها",
        icon: IconUser,
        permission: "users.manage",
      },
      {
        href: "/admin/activity",
        label: "لاگ تغییرات",
        icon: IconList,
        permission: "activity_log.view",
      },
      {
        href: "/admin/settings",
        label: "تنظیمات",
        icon: IconShield,
        permission: "settings.manage",
        ready: true,
      },
    ],
  },
];

export function AdminShell({ children }: { children: ReactNode }) {
  const { user, isLoading, error, can } = useAuth();
  const [menuOpen, setMenuOpen] = useState(false);

  if (isLoading) {
    return <LoadingBlock label="در حال بررسی ورود…" />;
  }

  if (error !== null && error !== undefined) {
    return (
      <div className="mx-auto w-full max-w-lg p-6">
        <Alert tone="error" title="ارتباط با سرور برقرار نشد">
          {errorMessage(error)}
        </Alert>
      </div>
    );
  }

  if (user === null) {
    return <AdminLogin />;
  }

  // مشتری و شریک پنل ادمین ندارند. پیام روشن بهتر از یک صفحه خالی است.
  if (user.type !== "staff") {
    return (
      <div className="mx-auto w-full max-w-lg p-6">
        <Alert tone="warning" title="این بخش برای کارمندان است">
          حساب شما ({user.type_label}) به پنل ادمین دسترسی ندارد.
        </Alert>
      </div>
    );
  }

  const groups = NAV.map((group) => ({
    ...group,
    items: group.items.filter(
      (item) => item.permission === undefined || can(item.permission),
    ),
  })).filter((group) => group.items.length > 0);

  return (
    <div className="admin-navy-accent flex min-h-full flex-1 flex-col">
      <div className="admin-backdrop" aria-hidden />

      <AdminHeader onToggleMenu={() => setMenuOpen((open) => !open)} />

      <div className="mx-auto flex w-full max-w-[1600px] flex-1 gap-6 px-4 py-6 lg:pr-64">
        {/*
          منوی دسکتاپ: دیگر ستونی داخل ردیف نیست — ثابت به لبهٔ راست
          تصویر چسبیده (flush، بدون شعاع آن‌طرف، گویی از همان‌جا بیرون
          آمده)، ولی از بالا و پایین آزاد شناور است. فاصلهٔ خودِ محتوا
          از `lg:pr-64` بالا تامین می‌شود.
        */}
        <aside className="admin-navy enter-from-edge hidden lg:fixed lg:top-24 lg:right-0 lg:flex lg:max-h-[calc(100vh-7rem)] lg:w-56 lg:flex-col lg:rounded-l-3xl lg:rounded-r-none lg:border-e-0 lg:p-3">
          <div className="overflow-y-auto">
            <AdminNav groups={groups} onNavigate={() => setMenuOpen(false)} />
          </div>
        </aside>

        <main className="enter-fade min-w-0 flex-1">{children}</main>
      </div>

      {/* منوی موبایل: کشو، نه یک بلوک که محتوا را پایین می‌راند. */}
      {menuOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <button
            type="button"
            aria-label="بستن منو"
            onClick={() => setMenuOpen(false)}
            className="absolute inset-0 bg-slate-950/50 backdrop-blur-sm"
          />

          <aside className="admin-navy shadow-pop absolute inset-y-0 start-0 flex w-[min(18rem,85vw)] flex-col rounded-none">
            <header className="flex items-center gap-2 border-b border-current/10 px-4 py-3">
              <span className="flex-1 font-bold">پنل ادمین</span>
              <button
                type="button"
                aria-label="بستن"
                onClick={() => setMenuOpen(false)}
                className="hover:bg-page-tint rounded-xl p-2"
              >
                <IconClose />
              </button>
            </header>

            <div className="flex-1 overflow-y-auto p-3">
              <AdminNav groups={groups} onNavigate={() => setMenuOpen(false)} />
            </div>
          </aside>
        </div>
      )}
    </div>
  );
}

function AdminHeader({ onToggleMenu }: { onToggleMenu: () => void }) {
  const { user } = useAuth();
  const logout = useLogout();

  return (
    <header className="admin-navy enter-fade sticky top-0 z-30 rounded-none border-x-0 border-t-0">
      <div className="mx-auto flex w-full max-w-[1600px] items-center gap-3 px-4 py-3">
        <button
          type="button"
          className="hover:bg-page-tint rounded-xl p-2 lg:hidden"
          onClick={onToggleMenu}
          aria-label="نمایش منو"
        >
          <IconMenu />
        </button>

        <Link href="/admin" className="flex items-center gap-2.5">
          <span className="brand-wash grid size-9 shrink-0 place-items-center rounded-2xl text-white">
            <IconShield className="size-4.5" />
          </span>
          <span className="font-bold">پنل ادمین</span>
        </Link>

        <div className="flex-1" />

        {/* میان‌بر به خود فروشگاه: ادمینی که قیمتی را عوض کرده، معمولاً
            می‌خواهد ببیند مشتری چه می‌بیند. */}
        <Link
          href="/"
          target="_blank"
          rel="noreferrer"
          className="text-ink-muted hover:text-ink hidden text-xs sm:block"
        >
          دیدن فروشگاه ↗
        </Link>

        <ThemeToggle className="hidden sm:inline-flex" />

        <span className="border-line hidden items-center gap-2 rounded-2xl border px-3 py-1.5 text-sm sm:flex">
          <IconUser className="size-4" />
          <span className="max-w-32 truncate">{user?.name}</span>
        </span>

        <Button
          variant="secondary"
          size="sm"
          loading={logout.isPending}
          onClick={() => logout.mutate()}
        >
          خروج
        </Button>
      </div>
    </header>
  );
}

function AdminNav({
  groups,
  onNavigate,
}: {
  groups: NavGroup[];
  onNavigate: () => void;
}) {
  const pathname = usePathname();

  return (
    <nav className="space-y-5">
      {groups.map((group) => (
        <div key={group.title}>
          <p className="text-ink-muted px-3 pb-1.5 text-[11px] font-semibold tracking-wide">
            {group.title}
          </p>

          <ul className="space-y-0.5">
            {group.items.map((item) => {
              const active =
                pathname === item.href || pathname.startsWith(item.href + "/");

              if (item.ready !== true) {
                return (
                  <li key={item.href}>
                    <span
                      className="text-ink-muted/55 flex cursor-not-allowed items-center gap-2.5 rounded-xl px-3 py-2 text-sm"
                      title="این بخش در مرحله‌های بعدی ساخته می‌شود"
                    >
                      <item.icon className="size-4.5 shrink-0" />
                      <span className="flex-1">{item.label}</span>
                      <span className="text-[10px]">به‌زودی</span>
                    </span>
                  </li>
                );
              }

              return (
                <li key={item.href}>
                  <Link
                    href={item.href}
                    onClick={onNavigate}
                    aria-current={active ? "page" : undefined}
                    className={cn(
                      "group flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm transition-all duration-300",
                      active
                        ? "admin-navy-active text-white font-medium"
                        : "text-ink-muted hover:translate-x-1 hover:bg-white/10 hover:text-white",
                    )}
                  >
                    {/*
                      نشان صفحه فعال یک خط رنگی کنار است و نه پر کردن کل
                      دکمه با رنگ برند: در منویی با شانزده قلم، یک بلوک
                      سرمه‌ای توپر سنگینی می‌کند و چشم را از محتوای صفحه
                      می‌دزدد. روی زمینهٔ سرمه‌ای خودِ منو، نشان سفید
                      است نه رنگ برند — برند هم همین سرمه‌ای شده و روی
                      زمینهٔ سرمه‌ای دیده نمی‌شد.
                    */}
                    <span
                      aria-hidden
                      className={cn(
                        "h-5 w-0.5 rounded-full transition",
                        active ? "bg-white" : "bg-transparent",
                      )}
                    />
                    <item.icon
                      className={cn(
                        "size-4.5 shrink-0 transition-transform duration-300",
                        !active && "group-hover:scale-110",
                      )}
                    />
                    {item.label}
                  </Link>
                </li>
              );
            })}
          </ul>
        </div>
      ))}
    </nav>
  );
}
