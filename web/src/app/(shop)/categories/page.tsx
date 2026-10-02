"use client";

import Link from "next/link";

import { IconArrowLeft, IconGrid } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopCategories, type ShopCategory } from "@/lib/api/shop";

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
    <div className="space-y-6">
      <header className="flex items-center gap-3">
        <span className="bg-brand-tint text-brand grid size-11 place-items-center rounded-2xl">
          <IconGrid />
        </span>
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">همه دسته‌ها</h1>
          <p className="text-ink-muted text-sm">نقشه کامل فروشگاه</p>
        </div>
      </header>

      {categories.isError && <Alert tone="error">{errorMessage(categories.error)}</Alert>}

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
