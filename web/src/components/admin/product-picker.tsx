"use client";

import { useState } from "react";

import { inputClass } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useProducts } from "@/lib/api/catalog";
import { cn } from "@/lib/cn";

/**
 * انتخاب کالا با جستجو.
 *
 * یک `<select>` ساده کافی نیست: فهرست محصول‌ها بلند می‌شود و انباردار
 * نام را می‌داند، نه جایش در فهرست را. پس جستجو به API می‌رود و فقط
 * نتیجه‌ها نشان داده می‌شوند.
 *
 * انتخاب‌شده به‌صورت متن نشان داده می‌شود، نه ورودی خالی: در فرمی با ده
 * ردیف، باید در یک نگاه دید کدام ردیف چه کالایی است.
 *
 * @see docs/SPEC.md بخش ۴
 */
export function ProductPicker({
  productId,
  productName,
  error,
  onPick,
}: {
  productId: number | null;
  productName: string | null;
  error?: string;
  onPick: (product: { id: number; name: string }) => void;
}) {
  const [search, setSearch] = useState("");
  const [open, setOpen] = useState(false);

  // جستجو تا دو حرف بی‌فایده است و فقط درخواست اضافه می‌سازد.
  const products = useProducts({ q: search.length >= 2 ? search : undefined });

  if (productId !== null && !open) {
    return (
      <button
        type="button"
        // خطا با قاب قرمز نشان داده می‌شود، نه با `aria-invalid`:
        // آن ویژگی روی نقش button معنا ندارد و صفحه‌خوان نادیده‌اش
        // می‌گیرد.
        className={cn(inputClass, "text-start", error !== undefined && "border-red-500")}
        onClick={() => {
          setOpen(true);
          setSearch("");
        }}
      >
        {productName ?? `کالا #${productId}`}
      </button>
    );
  }

  return (
    <div className="relative">
      <input
        className={inputClass}
        placeholder="نام کالا را بنویسید…"
        aria-label="جستجوی کالا"
        aria-invalid={error !== undefined}
        value={search}
        autoFocus={open}
        onChange={(event) => setSearch(event.target.value)}
      />

      {search.length >= 2 && (
        <ul className="plain-surface absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-xl py-1 shadow-lg">
          {products.isLoading && (
            <li className="px-3 py-2">
              <Spinner label="در حال جستجو…" />
            </li>
          )}

          {!products.isLoading && (products.data?.rows ?? []).length === 0 && (
            <li className="text-ink-muted px-3 py-2 text-sm">کالایی پیدا نشد.</li>
          )}

          {(products.data?.rows ?? []).map((row) => (
            <li key={row.id}>
              <button
                type="button"
                className="hover:bg-page-tint w-full px-3 py-2 text-start text-sm"
                onClick={() => {
                  onPick({ id: row.id, name: row.name });
                  setOpen(false);
                  setSearch("");
                }}
              >
                {row.name}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
