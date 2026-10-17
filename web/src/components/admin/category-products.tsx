"use client";

import Link from "next/link";

import { Alert } from "@/components/ui/alert";
import { Badge, statusTone } from "@/components/ui/badge";
import { errorMessage } from "@/lib/api/errors";
import { useProducts, type Category } from "@/lib/api/catalog";
import { formatNumber } from "@/lib/format";

import { Money } from "@/components/ui/money";
const LIMIT = 8;

/** کالاهای دسته (شامل زیرمجموعه‌ها، طبق فیلتر سرور). */
export function CategoryProducts({
  category,
  canEdit,
}: {
  category: Category;
  canEdit: boolean;
}) {
  const products = useProducts({ category_id: category.id, page: 1 });
  const rows = products.data?.rows ?? [];
  const total = products.data?.meta.total ?? rows.length;

  return (
    <section className="plain-surface rounded-2xl p-5">
      <header className="flex flex-wrap items-center gap-3">
        <h2 className="text-brand min-w-0 flex-1 font-semibold">
          کالاهای این دسته
          {products.data !== undefined && (
            <span className="text-ink-muted ms-2 text-xs font-normal">
              {formatNumber(total)} کالا
            </span>
          )}
        </h2>
        {canEdit && (
          <Link href="/admin/products" className="text-brand text-sm hover:underline">
            افزودن کالا به این دسته
          </Link>
        )}
      </header>

      {products.isError && (
        <Alert tone="error" className="mt-4">
          {errorMessage(products.error)}
        </Alert>
      )}

      {products.isLoading ? (
        <div className="mt-4 space-y-2" aria-busy>
          {[0, 1, 2].map((key) => (
            <div key={key} className="bg-page-tint h-10 animate-pulse rounded-lg" />
          ))}
        </div>
      ) : rows.length === 0 ? (
        <p className="text-ink-muted mt-4 text-sm">هنوز کالایی در این دسته نیست.</p>
      ) : (
        <>
          <ul className="divide-line mt-3 divide-y">
            {rows.slice(0, LIMIT).map((row) => (
              <li
                key={row.id}
                className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5"
              >
                <Link
                  href="/admin/products"
                  className="min-w-0 flex-1 truncate text-sm font-medium hover:underline"
                  title={row.name}
                >
                  {row.name}
                </Link>
                <span className="text-ink-muted text-xs" dir="ltr" data-numeric>
                  {row.sku}
                </span>
                <span className="text-sm" data-numeric>
                  <Money rial={row.base_price_rial} />
                </span>
                <Badge tone={statusTone(row.status)}>{row.status_label}</Badge>
              </li>
            ))}
          </ul>

          {total > LIMIT && (
            <Link
              href="/admin/products"
              className="text-brand mt-3 inline-block text-sm hover:underline"
            >
              مشاهده همه ({formatNumber(total)})
            </Link>
          )}
        </>
      )}
    </section>
  );
}

/** زیرمجموعه‌های مستقیم دسته به‌شکل چیپ‌های قابل کلیک. */
export function CategoryChildren({
  items,
  onSelect,
}: {
  items: Category[];
  onSelect: (id: number) => void;
}) {
  return (
    <section className="plain-surface rounded-2xl p-5">
      <h2 className="text-brand font-semibold">زیرمجموعه‌ها</h2>

      {items.length === 0 ? (
        <p className="text-ink-muted mt-3 text-sm">این دسته زیرمجموعه‌ای ندارد.</p>
      ) : (
        <div className="mt-3 flex flex-wrap gap-2">
          {items.map((child) => (
            <button
              key={child.id}
              type="button"
              onClick={() => onSelect(child.id)}
              className="bg-surface border-line hover:bg-brand-50 dark:hover:bg-brand-900/40 flex items-center gap-2 rounded-full border px-3 py-1 text-sm"
            >
              {child.name}
              <Badge tone="brand">{formatNumber(child.products_count ?? 0)} کالا</Badge>
            </button>
          ))}
        </div>
      )}
    </section>
  );
}
