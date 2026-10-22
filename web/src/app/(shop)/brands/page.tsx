"use client";

import Link from "next/link";
import { BrandMark } from "@/components/shop/brand-chip";
import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopBrands } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * همهٔ برندها: لوگو، نام و تعداد کالا.
 */
export default function BrandsPage() {
  const brands = useShopBrands();
  const rows = brands.data ?? [];

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "فروشگاه", href: "/" }, { label: "برندها" }]} />

      <header className="flex flex-wrap items-end gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-2xl font-bold">برندها</h1>
          {brands.data !== undefined && (
            <p className="text-ink-muted mt-1 text-sm" data-numeric>
              {toPersianDigits(brands.data.length)} برند
            </p>
          )}
        </div>
      </header>

      {brands.isError && <Alert tone="error">{errorMessage(brands.error)}</Alert>}

      {brands.isLoading ? (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" aria-hidden>
          {Array.from({ length: 10 }, (_, index) => (
            <li key={index} className="skeleton h-40 rounded-3xl" />
          ))}
        </ul>
      ) : rows.length === 0 ? (
        <Alert tone="info">هنوز برندی ثبت نشده است.</Alert>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {rows.map((brand, index) => (
            <li
              key={brand.slug}
              className="animate-fade-up"
              style={{ animationDelay: `${Math.min(index, 14) * 30}ms` }}
            >
              <Link
                href={`/brands/${encodeURIComponent(brand.slug)}`}
                className="glass-card hover-lift flex h-full flex-col items-center gap-2 rounded-3xl p-4 text-center"
              >
                <BrandMark brand={brand} size="lg" />
                <span className="text-sm font-bold">{brand.name}</span>
                {brand.name_en !== null && (
                  <span className="text-ink-muted -mt-1.5 text-xs" dir="ltr">
                    {brand.name_en}
                  </span>
                )}
                <span className="text-ink-muted mt-auto text-xs" data-numeric>
                  {toPersianDigits(brand.products_count)} کالا
                  {brand.country !== null && ` · ${brand.country}`}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
