"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";

import { useCart } from "@/lib/api/cart";
import { useBrand, useShopCategories, type ShopCategory } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * هدر، منو و پابرگ فروشگاه.
 *
 * **هدر چسبان و شیشه‌ای.** شیشه فقط وقتی معنا دارد که چیزی زیرش رد
 * شود، پس هدر می‌چسبد و محتوا از زیرش می‌گذرد (SPEC بخش ۲۰).
 *
 * **رنگ برند از تنظیمات.** ادمین که رنگ را عوض کند، متغیر `--brand`
 * روی `<html>` بازنویسی می‌شود و بقیه رنگ‌ها از همان مشتق می‌شوند —
 * جای دومی برای رنگ ساخته نمی‌شود.
 *
 * **منوی دسته‌ها روی موبایل کشویی است و روی دسکتاپ یک نوار.** یک منوی
 * واحد برای هر دو، یا روی گوشی سرریز می‌کرد یا روی دسکتاپ یک کلیک
 * اضافه می‌گرفت.
 *
 * @see docs/SPEC.md بخش ۱۸ و ۲۰
 */
export function ShopShell({ children }: { children: ReactNode }) {
  const brand = useBrand();
  const categories = useShopCategories();
  const cart = useCart();
  const { user } = useAuth();

  const [menuOpen, setMenuOpen] = useState(false);

  const color = brand.data?.primary_color ?? null;

  /*
   | رنگ برند روی `<html>` نوشته می‌شود و نه روی یک div: توکن‌ها در
   | `:root` تعریف شده‌اند و پنجره‌های بازشو (منو، پنجره) بیرون از درخت
   | این کامپوننت رندر می‌شوند.
   */
  useEffect(() => {
    if (color === null || color === "") return;

    const root = document.documentElement;
    root.style.setProperty("--brand", color);

    return () => {
      root.style.removeProperty("--brand");
    };
  }, [color]);

  const name = brand.data?.name ?? "فروشگاه";
  const lineCount = cart.data?.lines.length ?? 0;

  return (
    <div className="flex min-h-full flex-col">
      <header className="glass-bar sticky top-0 z-40">
        <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
          <button
            type="button"
            className="hover:bg-page-tint rounded-xl p-2 lg:hidden"
            aria-label="منوی دسته‌ها"
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen((open) => !open)}
          >
            <Bars />
          </button>

          <Link href="/" className="flex min-w-0 items-center gap-2">
            <span className="brand-wash grid size-9 shrink-0 place-items-center rounded-xl text-sm font-bold text-white">
              {name.slice(0, 1)}
            </span>
            <span className="truncate font-bold">{name}</span>
          </Link>

          <SearchBox className="hidden flex-1 sm:block" />

          <div className="ms-auto flex items-center gap-1 sm:ms-0">
            <Link
              href="/cart"
              className="hover:bg-page-tint relative rounded-xl p-2"
              aria-label="سبد خرید"
            >
              <Basket />
              {lineCount > 0 && (
                <span className="bg-brand absolute -end-0.5 -top-0.5 grid size-5 place-items-center rounded-full text-[10px] font-bold text-white">
                  {toPersianDigits(lineCount)}
                </span>
              )}
            </Link>

            {user === null ? (
              <Link
                href="/login"
                className="border-line hover:bg-page-tint rounded-xl border px-3 py-1.5 text-sm"
              >
                ورود
              </Link>
            ) : (
              <Link
                href="/account"
                className="border-line hover:bg-page-tint max-w-32 truncate rounded-xl border px-3 py-1.5 text-sm"
              >
                {user.name}
              </Link>
            )}
          </div>
        </div>

        {/* جستجو روی گوشی زیر هدر می‌آید؛ در یک ردیف با لوگو جا نمی‌شود. */}
        <div className="px-4 pb-3 sm:hidden">
          <SearchBox />
        </div>

        <CategoryBar
          categories={categories.data ?? []}
          mobileOpen={menuOpen}
          onNavigate={() => setMenuOpen(false)}
        />
      </header>

      <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6">{children}</main>

      <footer className="border-line text-ink-muted mt-8 border-t px-4 py-8 text-sm">
        <div className="mx-auto flex max-w-7xl flex-wrap gap-x-8 gap-y-2">
          <span className="font-medium">{name}</span>
          {brand.data?.phone !== null && brand.data?.phone !== undefined && (
            <span dir="ltr" data-numeric>
              {brand.data.phone}
            </span>
          )}
          {brand.data?.address !== null && brand.data?.address !== undefined && (
            <span className="min-w-0 flex-1">{brand.data.address}</span>
          )}
        </div>
      </footer>
    </div>
  );
}

/**
 * نوار دسته‌ها.
 *
 * فقط دسته‌های ریشه در نوار می‌آیند. درخت کامل در نوار افقی جا نمی‌شود
 * و زیردسته‌ها در صفحه خود دسته دیده می‌شوند — فهرست یک دسته،
 * محصولات زیرمجموعه‌ها را هم می‌آورد.
 */
function CategoryBar({
  categories,
  mobileOpen,
  onNavigate,
}: {
  categories: ShopCategory[];
  mobileOpen: boolean;
  onNavigate: () => void;
}) {
  const roots = categories.filter((one) => one.parent_id === null);

  if (roots.length === 0) {
    return null;
  }

  return (
    <nav
      className={cn("border-line/60 border-t", mobileOpen ? "block" : "hidden lg:block")}
      aria-label="دسته‌ها"
    >
      <ul className="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-2 lg:flex-row lg:items-center lg:gap-1 lg:overflow-x-auto">
        {roots.map((category) => (
          <li key={category.id}>
            <Link
              href={`/categories/${encodeURIComponent(category.slug)}`}
              onClick={onNavigate}
              className="hover:bg-page-tint block rounded-xl px-3 py-2 text-sm whitespace-nowrap"
            >
              {category.name}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}

/**
 * جستجو.
 *
 * با زدن Enter به صفحه جستجو می‌رود و نتیجه را درجا نشان نمی‌دهد:
 * پیشنهاد زنده یعنی یک درخواست به ازای هر حرف، و نتیجه جستجو آدرس
 * قابل اشتراک لازم دارد.
 */
function SearchBox({ className }: { className?: string }) {
  const router = useRouter();
  const [term, setTerm] = useState("");

  return (
    <form
      className={className}
      onSubmit={(event) => {
        event.preventDefault();

        if (term.trim() !== "") {
          router.push(`/search?q=${encodeURIComponent(term.trim())}`);
        }
      }}
    >
      <input
        type="search"
        value={term}
        onChange={(event) => setTerm(event.target.value)}
        placeholder="جستجوی کالا…"
        aria-label="جستجوی کالا"
        className="border-line bg-surface/80 focus:border-brand h-10 w-full rounded-xl border px-3 text-sm outline-none"
      />
    </form>
  );
}

/* ─── آیکون‌ها ───────────────────────────────────────────────────────── */
/*
 | آیکون‌ها inline هستند و از کتابخانه نمی‌آیند: چهار آیکون ارزش یک
 | وابستگی تازه را ندارد، و هیچ فایلی از CDN خارجی بارگذاری نمی‌شود
 | (SPEC بخش ۲۰).
 */

function Bars() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" className="size-5">
      <path strokeWidth="2" strokeLinecap="round" d="M4 7h16M4 12h16M4 17h16" />
    </svg>
  );
}

function Basket() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" className="size-5">
      <path
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        d="M6 8h12l-1 11a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 8Zm3 0a3 3 0 0 1 6 0"
      />
    </svg>
  );
}
