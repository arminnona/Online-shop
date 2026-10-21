"use client";

import Link from "next/link";
import { useState } from "react";

import { IconArrowLeft, IconGrid } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopCategories, type ShopCategory } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * فهرست همه دسته‌ها.
 *
 * منوی بازشو فقط **یک** سطح زیردسته را نشان می‌دهد و روی گوشی هم کشو
 * جای محدودی دارد. این صفحه نقشه کامل فروشگاه است: مشتری تازه‌وارد که
 * نمی‌داند چه می‌خواهد، از اینجا شروع می‌کند.
 *
 * دسته‌های بدون زیردسته هم می‌آیند و خالی نمی‌مانند — کارت خودشان را
 * می‌گیرند تا جدولِ سوراخ‌سوراخ نشود.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function CategoriesPage() {
  const categories = useShopCategories();

  const all = categories.data ?? [];
  const roots = all.filter((one) => one.parent_id === null);

  return (
    <>
      <div className="lg:hidden">
        {categories.isError && (
          <Alert tone="error">{errorMessage(categories.error)}</Alert>
        )}
        <MobileCategories all={all} roots={roots} loading={categories.isLoading} />
      </div>

      <div className="space-y-6 max-lg:hidden">
        <header className="flex items-center gap-3">
          <span className="bg-brand-tint text-brand grid size-11 place-items-center rounded-2xl">
            <IconGrid />
          </span>
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">همه دسته‌ها</h1>
            <p className="text-ink-muted text-sm">نقشه کامل فروشگاه</p>
          </div>
        </header>

        {categories.isError && (
          <Alert tone="error">{errorMessage(categories.error)}</Alert>
        )}

        {categories.isLoading ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-hidden>
            {Array.from({ length: 6 }, (_, index) => (
              <div key={index} className="glass-card space-y-3 rounded-3xl p-5">
                <div className="skeleton h-5 w-1/2 rounded" />
                <div className="skeleton h-4 rounded" />
                <div className="skeleton h-4 w-2/3 rounded" />
              </div>
            ))}
          </div>
        ) : roots.length === 0 ? (
          <Alert tone="info">هنوز دسته‌ای ساخته نشده است.</Alert>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {roots.map((root) => (
              <CategoryBlock
                key={root.id}
                root={root}
                subs={all.filter((one) => one.parent_id === root.id)}
              />
            ))}
          </div>
        )}
      </div>
    </>
  );
}

/**
 * دسته‌ها روی گوشی: دو ستون، مثل اپ.
 *
 * ستون باریکِ کنار، دسته‌های اصلی است و ستون پهن، زیردسته‌های همانی که
 * انتخاب شده. فهرستِ تودرتوی همه‌چیز زیر هم روی گوشی چند صفحه اسکرول
 * بود؛ این‌طور هر دسته با یک لمس و زیردسته‌هایش در یک نگاه.
 *
 * ستون کنار می‌چسبد تا با اسکرولِ زیردسته‌ها از دید نرود.
 */
function MobileCategories({
  all,
  roots,
  loading,
}: {
  all: ShopCategory[];
  roots: ShopCategory[];
  loading: boolean;
}) {
  const [picked, setPicked] = useState<number | null>(null);

  if (loading) {
    return (
      <div aria-hidden className="grid grid-cols-[5.5rem_1fr] gap-3">
        <div className="space-y-2">
          {Array.from({ length: 7 }, (_, index) => (
            <div key={index} className="skeleton h-20 rounded-2xl" />
          ))}
        </div>
        <div className="skeleton h-64 rounded-3xl" />
      </div>
    );
  }

  if (roots.length === 0) {
    return <Alert tone="info">هنوز دسته‌ای ساخته نشده است.</Alert>;
  }

  const active = roots.find((one) => one.id === picked) ?? roots[0]!;
  const subs = all.filter((one) => one.parent_id === active.id);

  return (
    <div className="grid grid-cols-[5.5rem_1fr] items-start gap-3">
      <h1 className="sr-only">همه دسته‌ها</h1>

      <nav aria-label="دسته‌های اصلی" className="sticky top-24">
        <ul className="bg-surface ring-line/70 space-y-1 rounded-3xl p-1.5 ring-1">
          {roots.map((root) => {
            const on = root.id === active.id;

            return (
              <li key={root.id}>
                <button
                  type="button"
                  aria-pressed={on}
                  onClick={() => setPicked(root.id)}
                  className={cn(
                    "flex w-full flex-col items-center gap-1 rounded-2xl px-1 py-2 text-center text-[10px] leading-4 font-medium transition duration-(--motion-hover)",
                    on
                      ? "brand-wash text-white shadow-none [--wash-ring:24px]"
                      : "text-ink-muted",
                  )}
                >
                  <span
                    className={cn(
                      "grid size-11 place-items-center overflow-hidden rounded-xl",
                      on ? "bg-white" : "bg-page-tint",
                    )}
                  >
                    {root.image !== null ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img
                        src={root.image.thumb_url}
                        alt=""
                        loading="lazy"
                        className="size-full object-cover"
                      />
                    ) : (
                      <span className="text-brand font-bold">
                        {root.name.slice(0, 1)}
                      </span>
                    )}
                  </span>
                  <span data-clamp="2">{root.name}</span>
                </button>
              </li>
            );
          })}
        </ul>
      </nav>

      <section key={active.id} className="drop-in min-w-0 space-y-3">
        <Link
          href={`/categories/${encodeURIComponent(active.slug)}`}
          className="brand-wash flex items-center gap-3 rounded-3xl p-4 [--wash-ring:48px] active:scale-[0.99]"
        >
          <span className="min-w-0 flex-1">
            <span className="block truncate font-bold">{active.name}</span>
            <span className="block text-xs text-white/75">
              دیدن همهٔ کالاهای این دسته
            </span>
          </span>
          <span className="grid size-9 shrink-0 place-items-center rounded-full bg-white/15">
            <IconArrowLeft className="size-4" />
          </span>
        </Link>

        {subs.length > 0 ? (
          <ul className="grid grid-cols-3 gap-2">
            {subs.map((child) => (
              <li key={child.id}>
                <Link
                  href={`/categories/${encodeURIComponent(child.slug)}`}
                  className="bg-surface ring-line/70 flex h-full flex-col items-center gap-2 rounded-2xl p-2 pb-3 text-center ring-1 transition active:scale-95"
                >
                  <span className="bg-page-tint grid aspect-square w-full place-items-center overflow-hidden rounded-xl">
                    {child.image !== null ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img
                        src={child.image.thumb_url}
                        alt=""
                        loading="lazy"
                        className="size-full object-cover"
                      />
                    ) : (
                      <span className="text-brand/70 text-lg font-bold">
                        {child.name.slice(0, 1)}
                      </span>
                    )}
                  </span>
                  <span className="text-[11px] leading-4 font-medium" data-clamp="2">
                    {child.name}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-ink-muted bg-surface ring-line/70 rounded-2xl p-4 text-sm ring-1">
            این دسته زیرمجموعه ندارد؛ از دکمهٔ بالا همهٔ کالاهایش را ببینید.
          </p>
        )}
      </section>
    </div>
  );
}

function CategoryBlock({ root, subs }: { root: ShopCategory; subs: ShopCategory[] }) {
  return (
    <section className="glass-card hover-lift flex flex-col gap-3 rounded-3xl p-5">
      <Link
        href={`/categories/${encodeURIComponent(root.slug)}`}
        className="group flex items-center gap-3"
      >
        <span className="bg-page-tint size-12 shrink-0 overflow-hidden rounded-2xl">
          {root.image !== null && (
            // تصویرها با Caddy از دیسک API سرو می‌شوند، نه از پوشه public نکست.
            // eslint-disable-next-line @next/next/no-img-element
            <img
              src={root.image.thumb_url}
              alt=""
              loading="lazy"
              className="size-full object-cover"
            />
          )}
        </span>

        <span className="min-w-0 flex-1">
          <span className="group-hover:text-brand block truncate font-bold transition">
            {root.name}
          </span>
          {root.description !== null && root.description !== "" && (
            <span className="text-ink-muted block truncate text-xs">
              {root.description}
            </span>
          )}
        </span>

        <IconArrowLeft className="text-ink-muted size-4 shrink-0" />
      </Link>

      {subs.length > 0 && (
        <ul className="border-line/70 flex flex-wrap gap-1.5 border-t pt-3">
          {subs.map((child) => (
            <li key={child.id}>
              <Link
                href={`/categories/${encodeURIComponent(child.slug)}`}
                className="border-line hover:border-brand hover:text-brand block rounded-full border px-2.5 py-1 text-xs transition"
              >
                {child.name}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
