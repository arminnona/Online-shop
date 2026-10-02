"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { IconArrowLeft, IconSearch } from "@/components/shop/icons";
import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopCategories, useShopSearch } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * نتیجه جستجو.
 *
 * عبارت در **آدرس** است و نه در state: نتیجه جستجو باید قابل اشتراک و
 * قابل بوکمارک باشد، و دکمه بازگشت مرورگر باید کار کند.
 *
 * یکسان‌سازی «ی/ي» و «ک/ك» و ارقام سمت سرور انجام می‌شود، پس همان
 * قاعده روی داده ذخیره‌شده هم اعمال است (SPEC بخش ۱۸).
 */
export default function SearchPage() {
  // `useSearchParams` مرز رندر سمت کلاینت می‌خواهد.
  return (
    <Suspense fallback={<CardGridSkeleton />}>
      <Results />
    </Suspense>
  );
}

function Results() {
  const params = useSearchParams();
  const term = params.get("q") ?? "";

  const result = useShopSearch(term);
  const items = result.data?.items ?? [];

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "فروشگاه", href: "/" }, { label: "جستجو" }]} />

      <header className="flex items-center gap-3">
        <span className="bg-brand-tint text-brand grid size-11 shrink-0 place-items-center rounded-2xl">
          <IconSearch />
        </span>

        <div className="min-w-0">
          <h1 className="truncate text-xl font-bold sm:text-2xl">
            {term === "" ? "جستجو" : `«${term}»`}
          </h1>
          {term !== "" && !result.isLoading && (
            <p className="text-ink-muted text-sm" data-numeric>
              {toPersianDigits(items.length)} کالا پیدا شد
            </p>
          )}
        </div>
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      {term === "" ? (
        <NothingYet />
      ) : result.isLoading ? (
        <CardGridSkeleton count={5} />
      ) : items.length === 0 ? (
        <NoResults term={term} />
      ) : (
        <CardGrid items={items} />
      )}
    </div>
  );
}

function NothingYet() {
  return (
    <div className="glass-card rounded-3xl p-8 text-center">
      <p className="text-ink-muted text-sm">
        عبارتی را در کادر بالای صفحه بنویسید، یا از دسته‌ها پیش بروید.
      </p>
      <Link
        href="/categories"
        className="text-brand mt-3 inline-flex items-center gap-1.5 text-sm font-medium hover:gap-2"
      >
        دیدن دسته‌ها
        <IconArrowLeft className="size-4" />
      </Link>
    </div>
  );
}

/**
 * نتیجه خالی.
 *
 * **پیشنهاد دسته‌ها جای «چیزی پیدا نشد» را می‌گیرد.** مشتری‌ای که نام
 * تجاری یک کالا را اشتباه نوشته، با یک جمله خالی از سایت بیرون می‌رود؛
 * با فهرست دسته‌ها دست‌کم یک راه دیگر دارد.
 */
function NoResults({ term }: { term: string }) {
  const categories = useShopCategories();
  const roots = (categories.data ?? [])
    .filter((one) => one.parent_id === null)
    .slice(0, 8);

  return (
    <div className="space-y-5">
      <Alert tone="info">
        کالایی با «{term}» پیدا نشد. نام کوتاه‌تری امتحان کنید — مثلاً فقط نام کالا بدون
        برند و مدل.
      </Alert>

      {roots.length > 0 && (
        <section className="space-y-3">
          <h2 className="text-sm font-bold">یا از این دسته‌ها شروع کنید</h2>

          <ul className="flex flex-wrap gap-2">
            {roots.map((one) => (
              <li key={one.id}>
                <Link
                  href={`/categories/${encodeURIComponent(one.slug)}`}
                  className="glass-card hover-lift block rounded-full px-4 py-2 text-sm"
                >
                  {one.name}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
