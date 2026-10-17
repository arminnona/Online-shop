"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";

import {
  IconArrowLeft,
  IconArrowUp,
  IconBasket,
  IconChevronDown,
  IconClose,
  IconGrid,
  IconHeadset,
  IconHome,
  IconLogout,
  IconMenu,
  IconPhone,
  IconPin,
  IconReceipt,
  IconShield,
  IconTruck,
  IconUser,
} from "@/components/shop/icons";
import { SearchBox } from "@/components/shop/search-box";
import { useCart, type CartLine } from "@/lib/api/cart";
import { useBrand, useShopCategories, type ShopCategory } from "@/lib/api/shop";
import { useAuth, useLogout, type AuthUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";
import { todayJalali } from "@/lib/jalali";

import { Money } from "@/components/ui/money";
/**
 * پوسته فروشگاه: نوار اعلان، هدر، منوی دسته‌ها، پابرگ و ناوبری پایین.
 *
 * **هدر چسبان و شیشه‌ای.** شیشه فقط وقتی معنا دارد که چیزی زیرش رد شود،
 * پس هدر می‌چسبد و محتوا از زیرش می‌گذرد (SPEC بخش ۲۰).
 *
 * **رنگ برند از تنظیمات.** ادمین که رنگ را عوض کند، `--brand` روی
 * `<html>` بازنویسی می‌شود و بقیه رنگ‌ها با `color-mix` از همان مشتق
 * می‌شوند — جای دومی برای رنگ ساخته نمی‌شود.
 *
 * **سه ناوبری متفاوت برای سه اندازه، نه یکی برای همه:**
 * روی دسکتاپ نوار دسته‌ها با منوی بازشو (زیردسته‌ها در یک نگاه)، روی
 * تبلت و گوشی یک کشوی کناری، و روی گوشی یک نوار پایین صفحه برای چهار
 * کار پرتکرار. یک منوی واحد یا روی گوشی سرریز می‌کرد یا روی دسکتاپ یک
 * کلیک اضافه می‌گرفت.
 *
 * @see docs/SPEC.md بخش ۱۸ و ۲۰
 */
export function ShopShell({ children }: { children: ReactNode }) {
  const brand = useBrand();
  const categories = useShopCategories();
  const cart = useCart();
  const { user } = useAuth();

  const [drawerOpen, setDrawerOpen] = useState(false);

  const name = brand.data?.name ?? "فروشگاه";
  const lines = cart.data?.lines ?? [];
  const cartTotal = cart.data?.totals.total_rial ?? 0;

  return (
    <div className="shop-root shop-bg flex min-h-full flex-col">
      <AnnouncementBar phone={brand.data?.phone ?? null} />

      <header className="glass-bar sticky top-0 z-40">
        <div aria-hidden className="brand-line-bar" />
        <div className="shop-wrap flex items-center gap-3 py-3">
          <button
            type="button"
            className="hover:bg-page-tint rounded-xl p-2 lg:hidden"
            aria-label="منو"
            aria-expanded={drawerOpen}
            onClick={() => setDrawerOpen(true)}
          >
            <IconMenu />
          </button>

          <Link href="/" className="flex min-w-0 items-center gap-2.5">
            <span className="brand-wash shadow-soft grid size-10 shrink-0 place-items-center rounded-2xl text-base font-bold text-white">
              {name.slice(0, 1)}
            </span>
            <span className="hidden min-w-0 sm:block">
              <span className="block truncate leading-5 font-bold">{name}</span>
              {brand.data?.tagline !== null && brand.data?.tagline !== undefined && (
                <span className="text-ink-muted block truncate text-[11px] leading-4">
                  {brand.data.tagline}
                </span>
              )}
            </span>
          </Link>

          <SearchBox className="mx-2 hidden flex-1 lg:block" />

          <div className="ms-auto flex items-center gap-1.5">
            <AccountButton user={user} />
            <CartButton lines={lines} totalRial={cartTotal} />
          </div>
        </div>

        {/* جستجو روی گوشی و تبلت زیر هدر می‌آید؛ در یک ردیف جا نمی‌شود. */}
        <div className="px-4 pb-3 lg:hidden">
          <SearchBox />
        </div>

        <MegaMenu categories={categories.data ?? []} />
      </header>

      <main className="content-wrap flex-1 pt-6 pb-24 lg:pb-10">{children}</main>

      <ShopFooter
        name={name}
        phone={brand.data?.phone ?? null}
        address={brand.data?.address ?? null}
        categories={categories.data ?? []}
      />

      <Drawer
        open={drawerOpen}
        onClose={() => setDrawerOpen(false)}
        name={name}
        categories={categories.data ?? []}
      />

      <BottomNav cartCount={lines.length} signedIn={user !== null} />
      <BackToTop />
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   نوار اعلان
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نوار باریک بالای هدر.
 *
 * شماره تماس از تنظیمات واقعی می‌آید. سه قول کنارش (ارسال، اصالت،
 * پشتیبانی) **فعلاً متن ثابت‌اند**: جایشان در تنظیمات هنوز ساخته نشده و
 * تا آن موقع متن عمومی و بی‌عدد نوشته شده — نه «ارسال رایگان بالای
 * فلان مبلغ» که قولی است که سیستم هنوز نمی‌تواند نگه دارد.
 */
function AnnouncementBar({ phone }: { phone: string | null }) {
  return (
    <div className="bg-brand text-white/90">
      <div className="shop-wrap flex items-center gap-4 py-1.5 text-[11px]">
        <ul className="no-scrollbar flex flex-1 items-center gap-4 overflow-x-auto">
          <li className="flex shrink-0 items-center gap-1.5">
            <IconTruck className="size-3.5" />
            ارسال به سراسر کشور
          </li>
          <li className="hidden shrink-0 items-center gap-1.5 sm:flex">
            <IconShield className="size-3.5" />
            اصالت کالا
          </li>
          <li className="hidden shrink-0 sm:flex">
            <Link
              href="/account/tickets"
              className="flex items-center gap-1.5 hover:text-white"
            >
              <IconHeadset className="size-3.5" />
              پشتیبانی تخصصی
            </Link>
          </li>
        </ul>

        {phone !== null && phone !== "" && (
          <a
            href={`tel:${phone}`}
            className="flex shrink-0 items-center gap-1.5 hover:text-white"
            dir="ltr"
            data-numeric
          >
            <IconPhone className="size-3.5" />
            {toPersianDigits(phone)}
          </a>
        )}
      </div>
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   دکمه‌های هدر
   ══════════════════════════════════════════════════════════════════════ */

/**
 * پنل کوچکی که با نشانگر زیر یک دکمهٔ هدر باز می‌شود.
 *
 * **فقط روی دسکتاپ.** روی لمسی `hover` وجود ندارد و باز شدن با ضربه،
 * بین کاربر و مقصدِ خودِ دکمه می‌ایستاد؛ آنجا همان لینک کارش را می‌کند.
 *
 * **فاصلهٔ بین دکمه و پنل داخل خودِ ظرف است** (`pt-2`) و نه حاشیهٔ
 * بیرونی: چند پیکسل فضای خالیِ بیرون از ظرف یعنی نشانگر در راه رسیدن
 * به پنل از هر دو بیرون بزند و پنل زیر دست کاربر بسته شود.
 *
 * با فوکوس صفحه‌کلید هم باز می‌شود، وگرنه محتوایش فقط با ماوس در
 * دسترس بود.
 */
function HeaderPopover({
  label,
  trigger,
  children,
}: {
  label: string;
  trigger: ReactNode;
  children: ReactNode;
}) {
  const [open, setOpen] = useState(false);

  return (
    <div
      className="relative"
      onMouseEnter={() => setOpen(true)}
      onMouseLeave={() => setOpen(false)}
      onFocusCapture={() => setOpen(true)}
      onBlurCapture={() => setOpen(false)}
    >
      {trigger}

      {open && (
        <div className="absolute end-0 top-full z-50 hidden pt-2 lg:block">
          <div
            role="dialog"
            aria-label={label}
            className="drop-in bar-solid border-line shadow-pop w-80 rounded-3xl border p-4"
          >
            {children}
          </div>
        </div>
      )}
    </div>
  );
}

/**
 * سبد خرید.
 *
 * **مبلغ کنار تعداد نوشته می‌شود** (روی دسکتاپ). در خرید عمده، «۳ قلم»
 * چیزی نمی‌گوید؛ عددی که مشتری در ذهن دارد مبلغ است و دیدنش نباید یک
 * کلیک لازم داشته باشد.
 *
 * با نشانگر، خودِ سبد هم باز می‌شود: «چه چیزی در سبدم هست» پرسشی است
 * که مشتری وسط خرید چند بار از خودش می‌پرسد و تا امروز هر بار یک رفت و
 * برگشت به صفحهٔ سبد لازم داشت.
 */
function CartButton({ lines, totalRial }: { lines: CartLine[]; totalRial: number }) {
  const lineCount = lines.length;

  return (
    <HeaderPopover
      label="سبد خرید"
      trigger={
        <Link
          href="/cart"
          aria-label={`سبد خرید، ${lineCount} قلم`}
          className={cn(
            "border-line hover:bg-brand-tint flex items-center gap-2 rounded-2xl border px-2.5 py-2 transition",
            lineCount > 0 && "border-brand/40 bg-brand-tint",
          )}
        >
          <span className="relative">
            <IconBasket />
            {lineCount > 0 && (
              <span className="bg-brand absolute -end-1.5 -top-1.5 grid size-4.5 place-items-center rounded-full text-[10px] font-bold text-white">
                {toPersianDigits(lineCount)}
              </span>
            )}
          </span>

          {lineCount > 0 && (
            <span className="hidden text-xs font-medium lg:block" data-numeric>
              {formatToman(totalRial, { withUnit: false })}
            </span>
          )}
        </Link>
      }
    >
      <MiniCart lines={lines} totalRial={totalRial} />
    </HeaderPopover>
  );
}

/**
 * محتوای سبد در پنل هدر.
 *
 * **سه ردیف اول و نه همه.** این پنل یک یادآوری است و نه صفحهٔ سبد؛
 * فهرستی که داخلش اسکرول شود، هم کار صفحهٔ سبد را بد انجام می‌دهد و هم
 * زیر نشانگر می‌لغزد.
 *
 * تعداد و واحد کنار نام می‌آید چون در خرید عمده «۳ کارتن» و «۳ عدد» دو
 * چیز کاملاً متفاوت‌اند.
 */
function MiniCart({ lines, totalRial }: { lines: CartLine[]; totalRial: number }) {
  if (lines.length === 0) {
    return (
      <div className="flex flex-col items-center gap-3 py-4 text-center">
        <span className="bg-page-tint text-ink-muted/60 grid size-12 place-items-center rounded-full">
          <IconBasket className="size-5" />
        </span>
        <p className="text-ink-muted text-sm">سبد خرید شما خالی است.</p>
        <Link
          href="/categories"
          className="bg-brand inline-flex items-center gap-2 rounded-2xl px-4 py-2 text-xs font-bold text-white transition hover:gap-3"
        >
          شروع خرید
          <IconArrowLeft className="size-3.5" />
        </Link>
      </div>
    );
  }

  const shown = lines.slice(0, 3);
  const rest = lines.length - shown.length;

  return (
    <div className="space-y-3">
      <ul className="space-y-2.5">
        {shown.map((line) => (
          <li key={line.id} className="flex items-start gap-2 text-sm">
            <span className="min-w-0 flex-1">
              <span className="block truncate font-medium">{line.name}</span>
              <span className="text-ink-muted text-xs" data-numeric>
                {toPersianDigits(line.qty)} {line.unit_name ?? "عدد"}
              </span>
            </span>

            <span className="shrink-0 text-xs font-bold" data-numeric>
              {formatToman(line.net_rial, { withUnit: false })}
            </span>
          </li>
        ))}
      </ul>

      {rest > 0 && (
        <p className="text-ink-muted text-xs">و {toPersianDigits(rest)} قلم دیگر</p>
      )}

      <div className="border-line flex items-baseline justify-between border-t pt-3 text-sm">
        <span className="text-ink-muted">جمع</span>
        <span className="font-bold" data-numeric>
          <Money rial={totalRial} />
        </span>
      </div>

      <div className="grid grid-cols-2 gap-2">
        <Link
          href="/cart"
          className="border-line hover:bg-page-tint rounded-2xl border px-3 py-2 text-center text-xs font-bold transition"
        >
          دیدن سبد
        </Link>
        <Link
          href="/checkout"
          className="bg-brand rounded-2xl px-3 py-2 text-center text-xs font-bold text-white transition hover:opacity-90"
        >
          ادامه خرید
        </Link>
      </div>
    </div>
  );
}

/**
 * حساب کاربری.
 *
 * مهمان دکمهٔ سادهٔ «ورود» می‌گیرد و پنلی ندارد: چیزی برای نشان دادن
 * نیست و یک پنل خالی زیر دست کاربر فقط مزاحم است.
 */
function AccountButton({ user }: { user: AuthUser | null }) {
  if (user === null) {
    return (
      <Link
        href="/login"
        className="border-line hover:bg-brand-tint hover:border-brand-line flex items-center gap-2 rounded-2xl border px-3 py-2 text-sm transition"
      >
        <IconUser className="size-4.5" />
        <span className="hidden sm:block">ورود</span>
      </Link>
    );
  }

  const userName = user.name ?? user.mobile;

  return (
    <HeaderPopover
      label="حساب کاربری"
      trigger={
        <Link
          href="/account"
          className="border-line hover:bg-brand-tint hover:border-brand-line flex max-w-40 items-center gap-2 rounded-2xl border px-3 py-2 text-sm transition"
        >
          <IconUser className="size-4.5 shrink-0" />
          <span className="hidden truncate sm:block">{userName}</span>
        </Link>
      }
    >
      <AccountPanel user={user} userName={userName} />
    </HeaderPopover>
  );
}

/**
 * خلاصهٔ حساب در پنل هدر.
 *
 * **خروج اینجا دکمه است و نه یک لینک در فهرست.** کاری است که اگر
 * اشتباهی زده شود، کاربر را از وسط خرید بیرون می‌اندازد؛ پس از
 * میان‌برهای ناوبری جدا و پایین‌تر می‌نشیند.
 */
function AccountPanel({ user, userName }: { user: AuthUser; userName: string }) {
  const logout = useLogout();

  const links = [
    { href: "/account", label: "داشبورد" },
    { href: "/account/orders", label: "سفارش‌ها" },
    { href: "/account/cheques", label: "چک‌های من" },
    { href: "/account/credit", label: "کیف اعتبار" },
  ];

  return (
    <div className="space-y-3">
      <div className="flex items-center gap-3">
        <span className="bg-brand-tint text-brand-fg grid size-10 shrink-0 place-items-center rounded-2xl">
          <IconUser className="size-5" />
        </span>

        <span className="min-w-0">
          <span className="block truncate text-sm font-bold">{userName}</span>
          <span className="text-ink-muted block text-xs" dir="ltr" data-numeric>
            {toPersianDigits(user.mobile)}
          </span>
        </span>

        <span className="pill bg-page-tint text-ink-muted ms-auto shrink-0 text-[10px]">
          {user.type_label}
        </span>
      </div>

      <ul className="border-line grid grid-cols-2 gap-1.5 border-t pt-3">
        {links.map((link) => (
          <li key={link.href}>
            <Link
              href={link.href}
              className="hover:bg-page-tint block rounded-xl px-3 py-2 text-xs font-medium transition"
            >
              {link.label}
            </Link>
          </li>
        ))}
      </ul>

      <button
        type="button"
        onClick={() => logout.mutate()}
        disabled={logout.isPending}
        className="border-line flex w-full items-center justify-center gap-2 rounded-2xl border px-3 py-2 text-xs font-bold text-rose-600 transition hover:border-rose-300 hover:bg-rose-500/8 disabled:opacity-60 dark:text-rose-400"
      >
        <IconLogout className="size-4" />
        {logout.isPending ? "در حال خروج…" : "خروج از حساب"}
      </button>
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   منوی دسته‌ها (دسکتاپ)
   ══════════════════════════════════════════════════════════════════════ */

/**
 * منوی دسته‌ها.
 *
 * **در نوار فقط یک در هست و نه فهرست دسته‌ها.** تعداد دسته‌ها با هر
 * فروشگاهی فرق می‌کند و از پنل ادمین زیاد می‌شود؛ نواری که آن‌ها را
 * بچیند، با دهمین دسته از عرض صفحه بیرون می‌زند. پس کل درخت پشت یک
 * گزینه است و نوار هرچقدر دسته اضافه شود، ثابت می‌ماند.
 *
 * پنل **دوستونی** است: ریشه‌ها در ستون راست و زیرمجموعه‌های همانی که
 * نشانگر رویش است، در بخش چپ. اینطور دیدن کل درخت یک حرکت موشواره
 * است، نه باز و بسته کردن پیاپی چند منو.
 *
 * **به هدر چسبیده است و فاصله ندارد.** یک پیکسل فاصله یعنی نشانگر در
 * راه رسیدن به پنل از هر دو بیرون می‌زند و منو زیر دست کاربر بسته
 * می‌شود.
 *
 * زمینه‌اش **توپر** است و نه شیشه‌ای: زیرش بنر و تصویر کالاست و زمینهٔ
 * نیمه‌شفاف، فهرست را روی آن ناخوانا می‌کرد. رنگش همان رنگِ هدر است تا
 * پنل، ادامهٔ همان سطح به نظر برسد.
 *
 * **با اسکرول جمع می‌شود.** نوار دسته‌ها فقط بالای صفحه به درد می‌خورد؛
 * پایین‌تر، یک ردیف از ارتفاع محدودِ صفحه را می‌خورد بی‌آنکه کسی نگاهش
 * کند. پس با پایین رفتن زیر هدر جمع می‌شود و با برگشتن به بالا باز
 * می‌آید. آستانهٔ رفت و برگشت عمداً یکی نیست: با یک عدد، اسکرولِ لرزان
 * روی همان نقطه نوار را به پِلک‌زدن می‌انداخت.
 */
function MegaMenu({ categories }: { categories: ShopCategory[] }) {
  const [open, setOpen] = useState(false);
  const [activeId, setActiveId] = useState<number | null>(null);
  const [compact, setCompact] = useState(false);

  const roots = categories.filter((one) => one.parent_id === null);
  const childrenOf = (id: number) => categories.filter((one) => one.parent_id === id);

  useEffect(() => {
    if (!open) return;

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };

    document.addEventListener("keydown", onKey);
    return () => document.removeEventListener("keydown", onKey);
  }, [open]);

  useEffect(() => {
    const onScroll = () => {
      // دو آستانه و نه یکی: نوار پس از جمع شدن تا برگشتن نزدیک بالای
      // صفحه باز نمی‌شود، پس روی مرز نمی‌لرزد.
      setCompact((old) => (old ? window.scrollY > 60 : window.scrollY > 140));
      setOpen(false);
    };

    // مرورگر پس از رفرش، اسکرول را برمی‌گرداند؛ یک بار بعد از رنگ‌آمیزی
    // خوانده می‌شود تا نوار در جای درست شروع کند.
    const frame = requestAnimationFrame(onScroll);
    window.addEventListener("scroll", onScroll, { passive: true });

    return () => {
      cancelAnimationFrame(frame);
      window.removeEventListener("scroll", onScroll);
    };
  }, []);

  if (roots.length === 0) {
    return null;
  }

  // تا پیش از اولین حرکت نشانگر، ستون چپ خالی نمی‌ماند.
  const active = roots.find((one) => one.id === activeId) ?? roots[0];
  const children = childrenOf(active.id);

  const show = () => {
    setOpen(true);
    setActiveId((old) => old ?? roots[0].id);
  };

  return (
    <div className="hidden lg:block" onMouseLeave={() => setOpen(false)}>
      {/*
        جمع شدن با ردیفِ گریدی و نه با `height`: ارتفاع واقعی نوار از
        محتوایش می‌آید و `1fr → 0fr` همان را انیمیت می‌کند، بی‌آنکه عددی
        دستی اینجا نوشته شود که با عوض شدن اندازهٔ فونت غلط از آب دربیاید.
      */}
      <div
        className={cn(
          "grid transition-[grid-template-rows] motion-reduce:transition-none",
          compact ? "grid-rows-[0fr]" : "grid-rows-[1fr]",
        )}
      >
        <nav className="overflow-hidden" aria-label="دسته‌ها">
          {/* خط جداکننده داخل ناحیهٔ بریده‌شده است تا هنگام جمع شدن با
              نوار برود؛ روی خودِ `nav` می‌ماند و یک خط معلق جا می‌گذاشت. */}
          <div className="border-line/60 border-t">
            <ul className="shop-wrap flex items-center gap-1">
              <li>
                <Link
                  href="/categories"
                  onMouseEnter={show}
                  onFocus={show}
                  aria-expanded={open}
                  className={cn(
                    "flex items-center gap-1.5 rounded-xl px-3 py-2.5 text-sm font-medium whitespace-nowrap transition",
                    open
                      ? "bg-brand-tint text-brand-fg"
                      : "hover:bg-brand-tint hover:text-brand-fg",
                  )}
                >
                  <IconGrid className="size-4" />
                  همه دسته‌ها
                  <IconChevronDown
                    className={cn("size-3.5 transition", open && "rotate-180")}
                  />
                </Link>
              </li>
            </ul>
          </div>
        </nav>
      </div>

      {open && !compact && (
        <div className="drop-in bar-solid border-line shadow-pop absolute inset-x-0 top-full z-40 mx-4 overflow-hidden rounded-b-3xl border border-t-0 sm:mx-6 lg:mx-8">
          <div className="mx-auto flex max-h-[32rem] w-full max-w-(--shop-max)">
            <ul className="border-line w-60 shrink-0 overflow-y-auto border-e py-2">
              {roots.map((root) => (
                <li key={root.id}>
                  <Link
                    href={`/categories/${encodeURIComponent(root.slug)}`}
                    onMouseEnter={() => setActiveId(root.id)}
                    onFocus={() => setActiveId(root.id)}
                    onClick={() => setOpen(false)}
                    aria-current={root.id === active.id}
                    className={cn(
                      "flex items-center gap-2.5 px-4 py-2.5 text-sm transition",
                      root.id === active.id
                        ? "bg-brand-tint text-brand-fg font-medium"
                        : "hover:bg-page-tint",
                    )}
                  >
                    <span className="min-w-0 flex-1 truncate">{root.name}</span>

                    <IconArrowLeft
                      className={cn(
                        "size-3.5 shrink-0 transition",
                        root.id === active.id ? "opacity-100" : "opacity-0",
                      )}
                    />
                  </Link>
                </li>
              ))}
            </ul>

            <div className="min-w-0 flex-1 overflow-y-auto p-5">
              <Link
                href={`/categories/${encodeURIComponent(active.slug)}`}
                onClick={() => setOpen(false)}
                className="text-brand-fg mb-4 inline-flex items-center gap-1.5 text-sm font-bold transition hover:gap-2.5"
              >
                همه کالاهای {active.name}
                <IconArrowLeft className="size-3.5" />
              </Link>

              {children.length === 0 ? (
                <p className="text-ink-muted text-sm">
                  برای این دسته هنوز زیرمجموعه‌ای ثبت نشده است.
                </p>
              ) : (
                <ul className="grid grid-cols-3 gap-x-6 gap-y-1 xl:grid-cols-4">
                  {children.map((child) => (
                    <li key={child.id}>
                      <Link
                        href={`/categories/${encodeURIComponent(child.slug)}`}
                        onClick={() => setOpen(false)}
                        className="text-ink-muted hover:text-brand-fg block truncate rounded-lg py-1.5 text-sm transition"
                      >
                        {child.name}
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   کشوی موبایل
   ══════════════════════════════════════════════════════════════════════ */

/**
 * کشوی کناری روی گوشی و تبلت.
 *
 * درخت دو سطحی را **باز** نشان می‌دهد و نه آکاردئونی: تعداد دسته‌ها در
 * یک فروشگاه تجهیزات پزشکی کم است، و باز کردن هر سطح با یک لمس، سه لمس
 * برای رسیدن به کالا می‌خواهد.
 */
function Drawer({
  open,
  onClose,
  name,
  categories,
}: {
  open: boolean;
  onClose: () => void;
  name: string;
  categories: ShopCategory[];
}) {
  // تا کشو باز است صفحه پشتش نباید اسکرول شود.
  useEffect(() => {
    if (!open) return;

    const previous = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };

    document.addEventListener("keydown", onKey);

    return () => {
      document.body.style.overflow = previous;
      document.removeEventListener("keydown", onKey);
    };
  }, [open, onClose]);

  if (!open) {
    return null;
  }

  const roots = categories.filter((one) => one.parent_id === null);

  return (
    <div className="fixed inset-0 z-50 lg:hidden">
      <button
        type="button"
        aria-label="بستن منو"
        onClick={onClose}
        className="absolute inset-0 bg-slate-950/50 backdrop-blur-sm"
      />

      {/*
        رفتن به یک دسته باید کشو را ببندد. این کار با یک شنونده روی خود
        کشو انجام می‌شود و نه با افکتی روی مسیر صفحه: افکتِ مسیر یک رندر
        اضافه به **هر** جابجایی صفحه تحمیل می‌کند، حتی وقتی کشو بسته
        است.
      */}
      <aside
        onClick={(event) => {
          if ((event.target as HTMLElement).closest("a") !== null) onClose();
        }}
        className="bg-surface shadow-pop absolute inset-y-0 start-0 flex w-[min(20rem,85vw)] flex-col"
      >
        <header className="border-line flex items-center gap-2 border-b px-4 py-3">
          <span className="brand-wash grid size-9 place-items-center rounded-xl text-sm font-bold text-white">
            {name.slice(0, 1)}
          </span>
          <span className="min-w-0 flex-1 truncate font-bold">{name}</span>
          <button
            type="button"
            aria-label="بستن"
            onClick={onClose}
            className="hover:bg-page-tint rounded-xl p-2"
          >
            <IconClose />
          </button>
        </header>

        <nav
          className="thin-scroll flex-1 overflow-y-auto px-2 py-3"
          aria-label="دسته‌ها"
        >
          <ul className="space-y-1">
            {roots.map((root) => {
              const children = categories.filter((one) => one.parent_id === root.id);

              return (
                <li key={root.id}>
                  <Link
                    href={`/categories/${encodeURIComponent(root.slug)}`}
                    className="hover:bg-brand-tint hover:text-brand-fg block rounded-xl px-3 py-2.5 text-sm font-medium"
                  >
                    {root.name}
                  </Link>

                  {children.length > 0 && (
                    <ul className="border-line/70 me-3 border-e ps-2">
                      {children.map((child) => (
                        <li key={child.id}>
                          <Link
                            href={`/categories/${encodeURIComponent(child.slug)}`}
                            className="text-ink-muted hover:text-brand-fg block rounded-lg px-3 py-2 text-sm"
                          >
                            {child.name}
                          </Link>
                        </li>
                      ))}
                    </ul>
                  )}
                </li>
              );
            })}
          </ul>
        </nav>

        <footer className="border-line space-y-1 border-t px-2 py-3">
          <Link
            href="/account/orders"
            className="hover:bg-page-tint flex items-center gap-2 rounded-xl px-3 py-2.5 text-sm"
          >
            <IconReceipt className="size-4.5" />
            سفارش‌های من
          </Link>
          <Link
            href="/account"
            className="hover:bg-page-tint flex items-center gap-2 rounded-xl px-3 py-2.5 text-sm"
          >
            <IconUser className="size-4.5" />
            حساب کاربری
          </Link>
        </footer>
      </aside>
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   ناوبری پایین (گوشی)
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نوار پایین صفحه روی گوشی.
 *
 * چهار کار پرتکرار، همیشه در دسترس شست. روی گوشی، هدر چسبان هم با
 * اسکرول دور می‌شود و رسیدن به سبد یعنی اسکرول تا بالا.
 *
 * `pb-[env(safe-area-inset-bottom)]` برای گوشی‌هایی است که نوار خانه
 * دارند، وگرنه دکمه‌ها زیر آن نوار می‌افتند.
 */
function BottomNav({ cartCount, signedIn }: { cartCount: number; signedIn: boolean }) {
  const pathname = usePathname();

  const items = [
    { href: "/", label: "خانه", icon: IconHome },
    { href: "/categories", label: "دسته‌ها", icon: IconGrid },
    { href: "/cart", label: "سبد", icon: IconBasket, badge: cartCount },
    {
      href: signedIn ? "/account" : "/login",
      label: signedIn ? "حساب" : "ورود",
      icon: IconUser,
    },
  ];

  return (
    <nav
      className="glass-bar fixed inset-x-0 bottom-0 z-40 border-t pb-[env(safe-area-inset-bottom)] lg:hidden"
      aria-label="ناوبری سریع"
    >
      <ul className="grid grid-cols-4">
        {items.map((item) => {
          const on =
            item.href === "/" ? pathname === "/" : pathname.startsWith(item.href);
          const Icon = item.icon;

          return (
            <li key={item.href}>
              <Link
                href={item.href}
                aria-current={on ? "page" : undefined}
                className={cn(
                  "flex flex-col items-center gap-0.5 py-2 text-[11px] transition",
                  on ? "text-brand-fg font-medium" : "text-ink-muted",
                )}
              >
                <span className="relative">
                  <Icon className="size-5.5" />
                  {item.badge !== undefined && item.badge > 0 && (
                    <span className="bg-brand absolute -end-1.5 -top-1 grid size-4 place-items-center rounded-full text-[9px] font-bold text-white">
                      {toPersianDigits(item.badge)}
                    </span>
                  )}
                </span>
                {item.label}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   بازگشت به بالا
   ══════════════════════════════════════════════════════════════════════ */

/**
 * دکمه بازگشت به بالا.
 *
 * فقط بعد از دو صفحه اسکرول ظاهر می‌شود: دکمه‌ای که از ابتدا آنجاست،
 * روی صفحه کوتاه فقط فضا می‌گیرد. روی گوشی بالاتر می‌نشیند تا روی نوار
 * ناوبری پایین نیفتد.
 */
function BackToTop() {
  const [shown, setShown] = useState(false);

  useEffect(() => {
    const onScroll = () => setShown(window.scrollY > 1200);

    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();

    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  if (!shown) {
    return null;
  }

  return (
    <button
      type="button"
      aria-label="بازگشت به بالای صفحه"
      onClick={() => window.scrollTo({ top: 0, behavior: "smooth" })}
      className="glass-card hover-lift fixed end-4 bottom-20 z-30 grid size-11 place-items-center rounded-2xl lg:bottom-6"
    >
      <IconArrowUp className="size-5" />
    </button>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   پابرگ
   ══════════════════════════════════════════════════════════════════════ */

/**
 * پابرگ.
 *
 * نام و تلفن و نشانی **واقعی‌اند** و از تنظیمات می‌آیند. ستون «راهنما»
 * به صفحه‌هایی اشاره می‌کند که هنوز ساخته نشده‌اند، پس لینک نیستند بلکه
 * متن خاکستری‌اند — لینکی که به ۴۰۴ برود بدتر از نبودنش است. با ساخته
 * شدن هر صفحه، همان‌جا به `Link` تبدیل می‌شود.
 */
function ShopFooter({
  name,
  phone,
  address,
  categories,
}: {
  name: string;
  phone: string | null;
  address: string | null;
  categories: ShopCategory[];
}) {
  const roots = categories.filter((one) => one.parent_id === null).slice(0, 6);

  return (
    <footer className="border-brand-line mt-16 border-t pb-20 lg:pb-0">
      {/* سه قول فروشگاه، درست بالای پابرگ: آخرین چیزی که مشتری مردد
          می‌بیند پیش از بستن صفحه. */}
      <div className="border-line/60 border-b">
        <ul className="shop-wrap grid gap-3 py-6 sm:grid-cols-3">
          {[
            { icon: IconTruck, title: "ارسال به سراسر کشور", body: "با باربری و پست" },
            { icon: IconShield, title: "اصالت کالا", body: "خرید مستقیم از واردکننده" },
            {
              icon: IconHeadset,
              title: "پشتیبانی تخصصی",
              body: "راهنمایی پیش و پس از خرید",
              href: "/account/tickets",
            },
          ].map((one) => {
            const inner = (
              <>
                <span className="bg-brand-tint-2 text-brand-fg grid size-11 shrink-0 place-items-center rounded-2xl">
                  <one.icon />
                </span>
                <span className="min-w-0">
                  <span className="block text-sm font-medium">{one.title}</span>
                  <span className="text-ink-muted block text-xs">{one.body}</span>
                </span>
              </>
            );

            return (
              <li key={one.title}>
                {one.href !== undefined ? (
                  <Link
                    href={one.href}
                    className="flex items-center gap-3 hover:opacity-80"
                  >
                    {inner}
                  </Link>
                ) : (
                  <div className="flex items-center gap-3">{inner}</div>
                )}
              </li>
            );
          })}
        </ul>
      </div>

      <div className="brand-footer">
        <div className="shop-wrap grid gap-8 py-10 sm:grid-cols-2 lg:grid-cols-4">
          <div className="space-y-3">
            <div className="flex items-center gap-2">
              <span className="brand-wash grid size-9 place-items-center rounded-xl text-sm font-bold text-white">
                {name.slice(0, 1)}
              </span>
              <span className="font-bold">{name}</span>
            </div>

            <p className="text-sm leading-6 text-white/70">
              عرضه عمده تجهیزات و ملزومات پزشکی، با قیمت‌گذاری بر اساس گروه مشتری.
            </p>
          </div>

          {roots.length > 0 && (
            <nav aria-label="دسته‌ها در پابرگ">
              <h3 className="mb-3 text-sm font-bold">دسته‌ها</h3>
              <ul className="space-y-2">
                {roots.map((one) => (
                  <li key={one.id}>
                    <Link
                      href={`/categories/${encodeURIComponent(one.slug)}`}
                      className="text-sm text-white/70 hover:text-white"
                    >
                      {one.name}
                    </Link>
                  </li>
                ))}
              </ul>
            </nav>
          )}

          <div>
            <h3 className="mb-3 text-sm font-bold">حساب من</h3>
            <ul className="space-y-2">
              <li>
                <Link
                  href="/account/orders"
                  className="text-sm text-white/70 hover:text-white"
                >
                  پیگیری سفارش
                </Link>
              </li>
              <li>
                <Link
                  href="/account/credit"
                  className="text-sm text-white/70 hover:text-white"
                >
                  کیف اعتبار
                </Link>
              </li>
              <li>
                <Link
                  href="/account/addresses"
                  className="text-sm text-white/70 hover:text-white"
                >
                  آدرس‌ها
                </Link>
              </li>
              {/* این‌ها هنوز صفحه ندارند؛ تا ساخته شوند لینک نمی‌شوند. */}
              <li className="text-sm text-white/40">قوانین و شرایط (به‌زودی)</li>
            </ul>
          </div>

          <div>
            <h3 className="mb-3 text-sm font-bold">تماس</h3>
            <ul className="space-y-2.5">
              {phone !== null && phone !== "" && (
                <li className="flex items-center gap-2 text-sm">
                  <IconPhone className="size-4 shrink-0 text-white/60" />
                  <a
                    href={`tel:${phone}`}
                    dir="ltr"
                    data-numeric
                    className="hover:text-white"
                  >
                    {toPersianDigits(phone)}
                  </a>
                </li>
              )}

              {address !== null && address !== "" && (
                <li className="flex items-start gap-2 text-sm leading-6 text-white/70">
                  <IconPin className="mt-0.5 size-4 shrink-0" />
                  <span>{address}</span>
                </li>
              )}
            </ul>
          </div>
        </div>

        <div className="border-t border-white/12">
          <div className="shop-wrap flex flex-wrap items-center gap-3 py-4 text-xs text-white/70">
            <span className="flex-1">
              © {toPersianDigits(todayJalali().jy)} {name}
            </span>
          </div>
        </div>
      </div>
    </footer>
  );
}
