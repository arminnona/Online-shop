"use client";

import { Button } from "@/components/ui/button";
import { formatNumber } from "@/lib/format";

/**
 * صفحه‌بندی فهرست‌های پنل.
 *
 * یک صفحه‌ای بودن فهرست را هم مدیریت می‌کند: دکمه‌ای نشان نمی‌دهد و فقط
 * تعداد کل را می‌گوید، چون دو دکمه همیشه غیرفعال بیشتر گیج می‌کند تا
 * کمک.
 *
 * اینجا و نه کنار صفحه محصول‌ها: پیش‌تر از `app/admin/products/page.tsx`
 * صادر می‌شد و دو صفحه دیگر از همان‌جا می‌گرفتندش. فایل `page.tsx` در
 * App Router فقط اجازه چند نام مشخص برای export دارد، و همین باعث شد
 * `tsc` روی نوع‌های تولیدشده Next خطا بدهد.
 */
export function Pagination({
  page,
  lastPage,
  total,
  onChange,
  noun = "ردیف",
}: {
  page: number;
  lastPage: number;
  total: number;
  onChange: (page: number) => void;
  /** اسم شمارش‌شده؛ در فروشگاه «کالا». */
  noun?: string;
}) {
  if (lastPage <= 1) {
    return (
      <p className="text-ink-muted text-xs">
        مجموع {formatNumber(total)} {noun}
      </p>
    );
  }

  return (
    <div className="flex items-center justify-between gap-3">
      <p className="text-ink-muted text-xs">
        صفحه {formatNumber(page)} از {formatNumber(lastPage)} — مجموع{" "}
        {formatNumber(total)} {noun}
      </p>

      <div className="flex gap-2">
        <Button
          variant="secondary"
          size="sm"
          disabled={page <= 1}
          onClick={() => onChange(page - 1)}
        >
          قبلی
        </Button>
        <Button
          variant="secondary"
          size="sm"
          disabled={page >= lastPage}
          onClick={() => onChange(page + 1)}
        >
          بعدی
        </Button>
      </div>
    </div>
  );
}
