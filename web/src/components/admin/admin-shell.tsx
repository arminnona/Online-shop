"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState, type ReactNode } from "react";

import { AdminLogin } from "@/components/admin/admin-login";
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
 * @see docs/SPEC.md بخش ۱۷ و ۱۸
 */

interface NavItem {
  href: string;
  label: string;
  /** دسترسی لازم؛ نبودنش یعنی برای همه کارمندان. */
  permission?: string;
  /** بخش‌هایی که هنوز ساخته نشده‌اند، غیرفعال نشان داده می‌شوند. */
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
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/products",
        label: "محصول‌ها",
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/packages",
        label: "پکیج‌ها",
        permission: "catalog.view",
        ready: true,
      },
      {
        href: "/admin/units",
        label: "واحدهای فروش",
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
        permission: "orders.view",
        ready: true,
      },
      {
        href: "/admin/payments",
        label: "پرداخت‌ها و چک‌ها",
        permission: "payments.view",
        ready: true,
      },
      { href: "/admin/prices", label: "قیمت‌ها و سقف‌ها", permission: "prices.view" },
      {
        href: "/admin/customers",
        label: "مشتری‌ها و گروه‌ها",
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
        permission: "inventory.view",
        ready: true,
      },
      { href: "/admin/ownership", label: "دفتر مالکیت", permission: "ownership.view" },
      {
        href: "/admin/partners",
        label: "شرکا",
        permission: "partners.view",
        ready: true,
      },
      { href: "/admin/credit", label: "اعتبار", permission: "credit.view" },
    ],
  },
  {
    title: "سیستم",
    items: [
      { href: "/admin/reports", label: "گزارش‌ها", permission: "reports.sales" },
      { href: "/admin/users", label: "کاربران و نقش‌ها", permission: "users.manage" },
      { href: "/admin/activity", label: "لاگ تغییرات", permission: "activity_log.view" },
      { href: "/admin/settings", label: "تنظیمات", permission: "settings.manage" },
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
    <div className="flex min-h-full flex-1 flex-col">
      <AdminHeader onToggleMenu={() => setMenuOpen((open) => !open)} />

      <div className="mx-auto flex w-full max-w-[1600px] flex-1 gap-6 px-4 py-6">
        <AdminSidebar
          groups={groups}
          open={menuOpen}
          onNavigate={() => setMenuOpen(false)}
        />

        <main className="min-w-0 flex-1">{children}</main>
      </div>
    </div>
  );
}

function AdminHeader({ onToggleMenu }: { onToggleMenu: () => void }) {
  const { user } = useAuth();
  const logout = useLogout();

  return (
    <header className="glass sticky top-0 z-20 border-b">
      <div className="mx-auto flex w-full max-w-[1600px] items-center gap-3 px-4 py-3">
        <Button
          variant="ghost"
          size="sm"
          className="lg:hidden"
          onClick={onToggleMenu}
          aria-label="نمایش منو"
        >
          منو
        </Button>

        <Link href="/admin" className="text-brand font-bold">
          پنل ادمین
        </Link>

        <div className="flex-1" />

        <span className="text-ink-muted hidden text-sm sm:inline">{user?.name}</span>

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

function AdminSidebar({
  groups,
  open,
  onNavigate,
}: {
  groups: NavGroup[];
  open: boolean;
  onNavigate: () => void;
}) {
  const pathname = usePathname();

  return (
    <nav
      className={cn(
        "w-60 shrink-0 space-y-6",
        // در موبایل منو با دکمه سرصفحه باز می‌شود.
        open ? "block" : "hidden lg:block",
      )}
    >
      {groups.map((group) => (
        <div key={group.title}>
          <p className="text-ink-muted px-3 pb-2 text-xs font-semibold tracking-wide">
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
                      className="text-ink-muted/60 flex cursor-not-allowed items-center justify-between rounded-xl px-3 py-2 text-sm"
                      title="این بخش در مرحله‌های بعدی ساخته می‌شود"
                    >
                      {item.label}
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
                      "block rounded-xl px-3 py-2 text-sm transition",
                      active ? "bg-brand text-white" : "hover:bg-page-tint",
                    )}
                  >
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
