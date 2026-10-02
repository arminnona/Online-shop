"use client";

import { useSearchParams } from "next/navigation";
import { Suspense } from "react";

import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopSearch } from "@/lib/api/shop";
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
      <header className="space-y-1">
        <h1 className="text-2xl font-bold">نتیجه جستجو</h1>
        {term !== "" && (
          <p className="text-ink-muted text-sm">
            برای «{term}» — {toPersianDigits(items.length)} کالا
          </p>
        )}
      </header>

      {result.isError && <Alert tone="error">{errorMessage(result.error)}</Alert>}

      {term === "" ? (
        <Alert tone="info">عبارتی برای جستجو بنویسید.</Alert>
      ) : result.isLoading ? (
        <CardGridSkeleton count={5} />
      ) : items.length === 0 ? (
        <Alert tone="info">
          کالایی با «{term}» پیدا نشد. نام کوتاه‌تری امتحان کنید یا از دسته‌ها پیش بروید.
        </Alert>
      ) : (
        <CardGrid items={items} />
      )}
    </div>
  );
}
