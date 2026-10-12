"use client";

import Link from "next/link";

import { IconClock } from "@/components/shop/icons";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { useCheques } from "@/lib/api/cheques";
import { useAuth } from "@/lib/auth";
import { toPersianDigits } from "@/lib/format";

/**
 * میانبر «میز چک»، در صفحه سفارش‌ها (کنار «فیلترهای بیشتر») و صفحه
 * پرداخت‌ها و چک‌ها.
 *
 * سفارش تحویل‌شده‌ای که فقط منتظر پاس شدن چک است از تخته کنار رفته و
 * در میز چک دنبال می‌شود. عدد = چک‌های نقدنشده؛ اگر چک معوق باشد عدد
 * قرمز می‌شود.
 */
export function ChequeDeskButton() {
  const { can } = useAuth();
  const cheques = useCheques("all", "", 1, can("payments.view"));
  const summary = cheques.data?.meta.summary;

  if (!can("payments.view")) {
    return null;
  }

  const total = summary?.all.count ?? 0;
  const overdue = summary?.overdue.count ?? 0;

  return (
    <Button asChild variant="secondary" size="sm">
      <Link href="/admin/cheques">
        <IconClock className="size-4" />
        میز چک
        {total > 0 && (
          <Badge tone={overdue > 0 ? "danger" : "brand"}>{toPersianDigits(total)}</Badge>
        )}
      </Link>
    </Button>
  );
}
