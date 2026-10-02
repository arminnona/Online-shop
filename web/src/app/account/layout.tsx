"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

import { ShopShell } from "@/components/shop/shop-shell";
import { Alert } from "@/components/ui/alert";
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
 * نبودن نشست اینجا **خطا نیست، دعوت به ورود است.** صفحه‌ای که ۴۰۱
 * نشان بدهد، به مشتری نمی‌گوید چه کند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function AccountLayout({ children }: { children: ReactNode }) {
  return (
    <AuthProvider>
      <ShopShell>
        <Guard>{children}</Guard>
      </ShopShell>
    </AuthProvider>
  );
}

const TABS = [
  { href: "/account", label: "داشبورد" },
  { href: "/account/orders", label: "سفارش‌ها" },
  { href: "/account/credit", label: "کیف اعتبار" },
  { href: "/account/addresses", label: "آدرس‌ها" },
  { href: "/account/profile", label: "پروفایل" },
] as const;

function Guard({ children }: { children: ReactNode }) {
  const { user, isLoading } = useAuth();
  const logout = useLogout();
  const pathname = usePathname();

  if (isLoading) {
    return <LoadingBlock />;
  }

  if (user === null) {
    return (
      <div className="mx-auto max-w-md space-y-4 py-8 text-center">
        <Alert tone="info">برای دیدن پنل خود وارد شوید.</Alert>
        <Button asChild>
          <Link href={`/login?next=${encodeURIComponent(pathname)}`}>ورود</Link>
        </Button>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="truncate text-xl font-bold">{user.name}</h1>
          {user.customer != null && (
            <p className="text-ink-muted text-sm">گروه {user.customer.group_name}</p>
          )}
        </div>

        <Button
          variant="ghost"
          size="sm"
          loading={logout.isPending}
          onClick={() => logout.mutate()}
        >
          خروج
        </Button>
      </header>

      <nav className="-mx-4 overflow-x-auto px-4" aria-label="بخش‌های پنل">
        <ul className="bg-page-tint inline-flex gap-1 rounded-xl p-1">
          {TABS.map((tab) => {
            // «سفارش‌ها» باید در صفحه یک سفارش هم فعال بماند، ولی
            // «داشبورد» که ریشه است نباید همیشه فعال باشد.
            const on =
              tab.href === "/account"
                ? pathname === "/account"
                : pathname.startsWith(tab.href);

            return (
              <li key={tab.href}>
                <Link
                  href={tab.href}
                  className={cn(
                    "block rounded-lg px-3 py-2 text-sm whitespace-nowrap transition",
                    on ? "bg-surface font-medium shadow-sm" : "text-ink-muted",
                  )}
                >
                  {tab.label}
                </Link>
              </li>
            );
          })}
        </ul>
      </nav>

      {children}
    </div>
  );
}
