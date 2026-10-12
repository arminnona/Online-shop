"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState, type ReactNode } from "react";

import { AdminLogin } from "@/components/admin/admin-login";
import {
  IconArrowRight,
  IconBox,
  IconChevronDown,
  IconClose,
  IconGrid,
  IconHeadset,
  IconHome,
  IconList,
  IconLogout,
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
 * چارچوب پنل ادمین: نگهبان ورود، ریل منو و بوم محتوا.
 *
 * منو بر اساس دسترسی‌های کاربر فیلتر می‌شود — ولی این فقط راحتی است.
 * اگر کسی آدرس را دستی بزند، خود API با ۴۰۳ جلویش را می‌گیرد.
 *
 * **چیدمان: ریل تیره در راست، بوم سفید در چپ.** کل صفحه رنگ پوسته
 * است و محتوا روی یک بوم سفیدِ شناور با شعاع بزرگ می‌نشیند. ناوبری
 * (منو، برگشت، کاربر) در لایهٔ تیره می‌ماند و بوم فقط مال محتواست؛
 * همین مرز باعث می‌شود جدول‌های بیست‌ستونی زمینهٔ تخت و خوانا داشته
 * باشند (قاعده خوانایی SPEC بخش ۲۰).
 *
 * @see docs/SPEC.md بخش ۱۷ و ۱۸ و ۲۰
 */

type IconComponent = (props: { className?: string }) => ReactNode;

interface NavItem {
  href: string;
  label: string;
  icon: IconComponent;
  /** دسترسی لازم؛ نبودنش یعنی برای همه کارمندان. */
  /** یک دسترسی یا چند دسترسی که داشتن هر کدام کافی است. */
  permission?: string | string[];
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
        ready: true,
      },
      {
        href: "/admin/loyalty",
        label: "سطح‌های مشتری",
        icon: IconSpark,
        permission: "loyalty.view",
        ready: true,
      },
      {
        href: "/admin/reviews",
        label: "نظرات",
        icon: IconSpark,
        permission: "reviews.moderate",
        ready: true,
      },
      {
        href: "/admin/tickets",
        label: "پشتیبانی (تیکت)",
        icon: IconHeadset,
        permission: "tickets.view",
        ready: true,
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
        ready: true,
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
        permission: ["reports.sales", "reports.finance"],
        ready: true,
      },
      {
        href: "/admin/users",
        label: "کاربران و نقش‌ها",
        icon: IconUser,
        permission: "users.manage",
        ready: true,
      },
      {
        href: "/admin/activity",
        label: "لاگ تغییرات",
        icon: IconList,
        permission: "activity_log.view",
        ready: true,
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
  const logout = useLogout();
  const drawerRef = useRef<HTMLElement>(null);

  // کشوی موبایل مثل یک پنجره گفتگو رفتار می‌کند: Escape می‌بندد، فوکوس
  // موقع باز شدن می‌رود داخلش و موقع بسته شدن به جای قبلی برمی‌گردد.
  useEffect(() => {
    if (!menuOpen) return;

    const previous = document.activeElement as HTMLElement | null;
    drawerRef.current?.querySelector<HTMLElement>("button, a")?.focus();

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setMenuOpen(false);
    };
    document.addEventListener("keydown", onKey);

    return () => {
      document.removeEventListener("keydown", onKey);
      previous?.focus();
    };
  }, [menuOpen]);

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

        {/* بدون این دکمه، کسی که با حساب اشتباه وارد شده راهی برای عوض کردنش نداشت. */}
        <div className="mt-4 flex flex-wrap gap-2">
          <Button asChild variant="secondary">
            <Link href="/">رفتن به فروشگاه</Link>
          </Button>
          <Button
            variant="secondary"
            loading={logout.isPending}
            onClick={() => logout.mutate()}
          >
            خروج از حساب
          </Button>
        </div>
      </div>
    );
  }

  const groups = NAV.map((group) => ({
    ...group,
    items: group.items.filter(
      (item) =>
        item.permission === undefined ||
        (Array.isArray(item.permission)
          ? item.permission.some((one) => can(one))
          : can(item.permission)),
    ),
  })).filter((group) => group.items.length > 0);

  return (
    <div className="admin-root flex min-h-screen w-full p-3 lg:p-5">
      {/*
        ریل منو: ستون تیره در **راست**.

        در راست‌به‌چپ، اولین آیتم فلکس سمت راست می‌نشیند — پس ریل در
        ترتیب DOM اول می‌آید و هیچ `order`ی لازم نیست. اگر روزی جهت
        صفحه عوض شد، همین ترتیب خودش ریل را می‌برد چپ.
      */}
      <aside className="hidden w-60 shrink-0 flex-col px-4 lg:flex">
        <AdminBrand />

        <div className="thin-scroll min-h-0 flex-1 overflow-y-auto pt-6 pb-4">
          <AdminNav groups={groups} onNavigate={() => setMenuOpen(false)} />
        </div>

        <AdminUserCard />
      </aside>

      {/* بوم سفید: محتوا. */}
      <div className="flex min-w-0 flex-1 flex-col">
        <AdminTopBar onToggleMenu={() => setMenuOpen((open) => !open)} />

        <main className="admin-canvas enter-fade min-h-0 flex-1 overflow-x-hidden p-4 sm:p-6 lg:p-8">
          {children}
        </main>
      </div>

      {/* موبایل: همان ریل، کشویی از راست — همان سمتی که دکمه‌اش آنجاست. */}
      {menuOpen && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <button
            type="button"
            aria-label="بستن منو"
            onClick={() => setMenuOpen(false)}
            className="absolute inset-0 bg-slate-950/60 backdrop-blur-sm"
          />

          <aside
            ref={drawerRef}
            role="dialog"
            aria-modal="true"
            aria-label="منوی پنل"
            className="admin-root absolute inset-y-0 start-0 flex w-[min(17rem,85vw)] flex-col px-4 py-4 shadow-2xl"
            style={{ background: "var(--admin-rail)" }}
          >
            <div className="flex items-center gap-2">
              <AdminBrand compact />
              <div className="flex-1" />
              <button
                type="button"
                aria-label="بستن"
                onClick={() => setMenuOpen(false)}
                className="rounded-xl p-2 text-white/80 hover:bg-white/10"
              >
                <IconClose />
              </button>
            </div>

            <div className="thin-scroll min-h-0 flex-1 overflow-y-auto pt-5">
              <AdminNav groups={groups} onNavigate={() => setMenuOpen(false)} />
            </div>

            <AdminUserCard />
          </aside>
        </div>
      )}
    </div>
  );
}

/** نشان پنل، بالای ریل. */
function AdminBrand({ compact = false }: { compact?: boolean }) {
  return (
    <Link
      href="/admin"
      className={cn(
        "flex items-center gap-2.5 text-white",
        compact ? "py-1" : "justify-center pt-3 lg:flex-col lg:gap-2",
      )}
    >
      <span className="grid size-10 place-items-center rounded-2xl bg-white/15 text-white">
        <IconShield className="size-5" />
      </span>
      <span className="text-[15px] font-bold tracking-tight">پنل ادمین</span>
    </Link>
  );
}

/**
 * کارت کاربر، پایین ریل.
 *
 * خروج اینجاست و نه در نوار بالا: نوار بالا جای **ناوبری** است، و
 * دکمه‌ای که کل جلسه را می‌بندد نباید کنار لینک‌های صفحه بنشیند.
 */
function AdminUserCard() {
  const { user } = useAuth();
  const logout = useLogout();

  return (
    <div className="mt-auto mb-1 flex items-center gap-2.5 rounded-3xl bg-white/10 p-2.5">
      <span className="grid size-9 shrink-0 place-items-center rounded-2xl bg-white/20 text-white">
        <IconUser className="size-4.5" />
      </span>

      <span className="min-w-0 flex-1">
        <span className="block truncate text-[13px] font-medium text-white">
          {user?.name ?? user?.mobile}
        </span>
        <span className="block truncate text-[11px] text-white/55">
          {user?.type_label}
        </span>
      </span>

      <button
        type="button"
        onClick={() => logout.mutate()}
        disabled={logout.isPending}
        title="خروج از حساب"
        aria-label="خروج از حساب"
        className="rounded-xl p-2 text-white/60 transition hover:bg-white/10 hover:text-white disabled:opacity-50"
      >
        <IconLogout className="size-4.5" />
      </button>
    </div>
  );
}

/**
 * نوار بالای بوم.
 *
 * روی رنگ تیره می‌نشیند و نه روی بوم سفید — همان کاری که مرجع می‌کند:
 * ناوبری در لایهٔ پوسته می‌ماند و بوم فقط مال محتوای صفحه است.
 */
function AdminTopBar({ onToggleMenu }: { onToggleMenu: () => void }) {
  const pathname = usePathname();
  const atRoot = pathname === "/admin";

  return (
    <header className="flex items-center gap-3 px-1 pb-4 lg:px-5">
      <button
        type="button"
        className="rounded-2xl p-2 text-white/80 hover:bg-white/10 lg:hidden"
        onClick={onToggleMenu}
        aria-label="نمایش منو"
        aria-haspopup="dialog"
      >
        <IconMenu />
      </button>

      {/* برگشت فقط وقتی معنا دارد که جایی برای برگشتن باشد. */}
      {!atRoot && (
        <Link
          href="/admin"
          className="flex items-center gap-2 text-sm text-white/75 transition hover:text-white"
        >
          <span className="grid size-8 place-items-center rounded-full border border-white/25">
            <IconArrowRight className="size-4" />
          </span>
          <span className="hidden sm:inline">داشبورد</span>
        </Link>
      )}

      <div className="flex-1" />

      <Link
        href="/"
        target="_blank"
        rel="noreferrer"
        className="hidden text-xs text-white/60 transition hover:text-white sm:block"
      >
        دیدن فروشگاه ↗
      </Link>

      <ThemeToggle className="text-white/80" />
    </header>
  );
}

/**
 * منوی ریل — آکاردئونی.
 *
 * **چرا آکاردئون و نه فهرست باز:** شانزده قلم در چهار گروه، ریل را از
 * صفحه بلندتر می‌کرد و اسکرول داخل منو می‌انداخت. در حالت جمع، چهار
 * سرگروه و یک «داشبورد» کل ارتفاع را می‌گیرند.
 *
 * **کدام گروه باز است** از سه منبع می‌آید، به همین ترتیب اولویت:
 * گروهی که ماوس رویش است، گروهی که کاربر کلیک کرده و پین شده، و در
 * نبود هر دو **گروه صفحهٔ باز**. یعنی ادمین هر بار که وارد صفحه‌ای
 * می‌شود، منو همان‌جایی باز است که خودش ایستاده.
 *
 * **داشبورد بیرون گروه‌هاست.** عضو هیچ دسته‌ای نیست و جایش بالای همه
 * است؛ چپاندنش در «سیستم» فقط برای اینکه جایی داشته باشد، پیدا کردنش
 * را سخت می‌کرد.
 *
 * باز و بسته شدن با `grid-template-rows` بین `0fr` و `1fr` انیمیت
 * می‌شود و نه با `height`: ارتفاع واقعی محتوا از قبل معلوم نیست و
 * `max-height` حدسی یعنی یا پرش در پایان یا انیمیشنی که برای گروه
 * کوچک کند به نظر می‌رسد.
 */
/** چند میلی‌ثانیه بعد از رفتن ماوس، گروه باز می‌ماند. */
const HOVER_CLOSE_DELAY = 1500;

/**
 * مدت باز و بسته شدن آکاردئون؛ عمداً کند و نرم.
 *
 * روی **هر دو** جهت می‌نشیند: گروهی که ماوس از آن رفته با همین آهنگ
 * جمع می‌شود و هم‌زمان گروه صفحهٔ فعال با همین آهنگ برمی‌گردد. چون هر
 * دو یک کلاس و یک منحنی دارند، جابجایی یک حرکت پیوسته دیده می‌شود و
 * نه یک بسته‌شدن و یک باز‌شدنِ جدا.
 */
const ACCORDION_MS = "duration-[900ms]";

function AdminNav({
  groups,
  onNavigate,
}: {
  groups: NavGroup[];
  onNavigate: () => void;
}) {
  const pathname = usePathname();

  const activeGroup =
    groups.find((group) =>
      group.items.some(
        (item) => pathname === item.href || pathname.startsWith(item.href + "/"),
      ),
    )?.title ?? null;

  const [pinned, setPinned] = useState<string | null>(null);
  const [hovered, setHovered] = useState<string | null>(null);

  const openTitle = hovered ?? pinned ?? activeGroup;

  /*
   | رفتن ماوس، گروه را **فوری نمی‌بندد**.
   |
   | فاصلهٔ سرتیتر تا قلم‌هایش کم است و ماوس موقع رفتن به سمت یک قلم،
   | لحظه‌ای از لبهٔ گروه بیرون می‌زند؛ بسته شدن فوری یعنی منو درست زیر
   | دست کاربر جمع می‌شود. مهلت که بگذارد، گروه باز می‌ماند مگر اینکه
   | ماوس برود روی گروه دیگری — آن وقت `onMouseEnter` خودش شمارنده را
   | لغو می‌کند و جابجایی بین دو گروه بدون تأخیر است.
   */
  const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const cancelClose = () => {
    if (closeTimer.current !== null) {
      clearTimeout(closeTimer.current);
      closeTimer.current = null;
    }
  };

  const openGroup = (title: string) => {
    cancelClose();
    setHovered(title);
  };

  const scheduleClose = (title: string) => {
    cancelClose();

    closeTimer.current = setTimeout(() => {
      setHovered((current) => (current === title ? null : current));
    }, HOVER_CLOSE_DELAY);
  };

  // شمارندهٔ معلق نباید بعد از رفتن کامپوننت شلیک کند.
  useEffect(() => cancelClose, []);

  return (
    <nav className="space-y-1">
      {/* داشبورد: بیرون از گروه‌ها، چون عضو هیچ‌کدام نیست. */}
      <NavLink
        href="/admin"
        label="داشبورد"
        icon={IconHome}
        active={pathname === "/admin"}
        onNavigate={onNavigate}
      />

      {groups.map((group) => {
        const open = openTitle === group.title;

        return (
          <div
            key={group.title}
            onMouseEnter={() => openGroup(group.title)}
            onMouseLeave={() => scheduleClose(group.title)}
            /*
              فوکوس صفحه‌کلید هم باز می‌کند. بدون این، کاربری که با Tab
              می‌آید روی قلمی می‌ایستد که در گروه بستهٔ `overflow-hidden`
              است — یعنی فوکوسی که دیده نمی‌شود.
            */
            onFocus={() => openGroup(group.title)}
            /*
              بستن فقط وقتی فوکوس واقعاً **از گروه بیرون** رفته باشد.
              `onBlur` بین قلم‌های داخل همان گروه هم شلیک می‌شود و بدون
              این بررسی، منو با هر Tab یک بار بسته و باز می‌شد.
            */
            onBlur={(event) => {
              if (event.currentTarget.contains(event.relatedTarget)) return;

              scheduleClose(group.title);
            }}
          >
            <button
              type="button"
              onClick={() => {
                cancelClose();
                setPinned((current) => (current === group.title ? null : group.title));
              }}
              aria-expanded={open}
              data-active={group.title === activeGroup && !open ? "true" : undefined}
              className="nav-glass flex w-full items-center gap-2 rounded-2xl px-3 py-2 text-sm font-semibold tracking-[0.04em] text-white/60"
            >
              <span className="flex-1 text-start">{group.title}</span>

              <IconChevronDown
                className={cn(
                  "size-3.5 transition-transform ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none",
                  ACCORDION_MS,
                  open && "rotate-180",
                )}
              />
            </button>

            <div
              className={cn(
                "grid transition-[grid-template-rows,opacity] ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none",
                ACCORDION_MS,
                open ? "grid-rows-[1fr] opacity-100" : "grid-rows-[0fr] opacity-0",
              )}
            >
              <ul className="space-y-0.5 overflow-hidden pb-1">
                {group.items.map((item) => {
                  const active =
                    pathname === item.href || pathname.startsWith(item.href + "/");

                  if (item.ready !== true) {
                    return (
                      <li key={item.href}>
                        <span
                          className="flex cursor-not-allowed items-center gap-2.5 rounded-2xl px-3 py-2 text-sm text-white/25"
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
                      <NavLink
                        href={item.href}
                        label={item.label}
                        icon={item.icon}
                        active={active}
                        onNavigate={onNavigate}
                      />
                    </li>
                  );
                })}
              </ul>
            </div>
          </div>
        );
      })}
    </nav>
  );
}

/**
 * یک قلم منو.
 *
 * صفحهٔ فعال یک قرص شیشه‌ای است (استایل `nav-glass` در globals.css): پس‌زمینهٔ
 * سفید کم‌رنگ، بلور، نوار گرادیانی در لبهٔ شروع و آیکون در کپسول رنگی.
 */
function NavLink({
  href,
  label,
  icon: Icon,
  active,
  onNavigate,
}: {
  href: string;
  label: string;
  icon: IconComponent;
  active: boolean;
  onNavigate: () => void;
}) {
  return (
    <Link
      href={href}
      onClick={onNavigate}
      aria-current={active ? "page" : undefined}
      className="nav-glass flex items-center gap-2.5 rounded-2xl px-2.5 py-1.5 text-sm text-white/75"
    >
      <span className="nav-icon">
        <Icon className="size-4.5 shrink-0" />
      </span>
      {label}
    </Link>
  );
}
