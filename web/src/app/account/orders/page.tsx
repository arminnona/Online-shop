"use client";

import Link from "next/link";
import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { useAccountOrders } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { stageTone } from "@/lib/api/orders";
import { formatJalaliShort, formatToman } from "@/lib/format";

/**
 * فهرست سفارش‌های مشتری.
 *
 * کارت است و نه جدول: روی گوشی، جدول هفت‌ستونی افقی اسکرول می‌شود و
 * مشتری برای دیدن مبلغ باید بکشد. پنل ادمین جدول دارد چون کاربرش روی
 * دسکتاپ می‌نشیند و ردیف‌ها را مقایسه می‌کند.
 *
 * **مانده پرداخت** پررنگ است، چون همان چیزی است که سفارش را از مشتری
 * طلبکار می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function AccountOrdersPage() {
  const [page, setPage] = useState(1);
  const orders = useAccountOrders(page);

  if (orders.isLoading) {
    return <LoadingBlock />;
  }

  if (orders.isError) {
    return <Alert tone="error">{errorMessage(orders.error)}</Alert>;
  }

  const rows = orders.data?.rows ?? [];

  if (rows.length === 0) {
    return (
      <Alert tone="info">
        هنوز سفارشی ندارید.{" "}
        <Link href="/" className="font-medium underline">
          رفتن به فروشگاه
        </Link>
      </Alert>
    );
  }

  return (
    <div className="space-y-4">
      <ul className="space-y-3">
        {rows.map((order) => (
          <li key={order.id}>
            <Link
              href={`/account/orders/${order.id}`}
              className="glass-card block space-y-2 rounded-2xl p-4 transition hover:-translate-y-0.5"
            >
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-bold" dir="ltr" data-numeric>
                  {order.number}
                </span>

                <Badge tone={stageTone(order.stage)}>{order.stage_label}</Badge>

                {order.is_overdue && <Badge tone="danger">معوق</Badge>}
                {order.has_uncleared_cheque && <Badge tone="warning">چک نقد نشده</Badge>}

                <span className="text-ink-muted ms-auto text-xs">
                  {formatJalaliShort(order.placed_at)}
                </span>
              </div>

              <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1 text-sm">
                <span>
                  <span className="text-ink-muted">مبلغ: </span>
                  <span data-numeric>{formatToman(order.total_rial)}</span>
                </span>

                {order.outstanding_rial > 0 ? (
                  <span className="font-medium text-amber-700 dark:text-amber-400">
                    مانده: <span data-numeric>{formatToman(order.outstanding_rial)}</span>
                  </span>
                ) : (
                  <span className="text-emerald-700 dark:text-emerald-400">
                    پرداخت شده
                  </span>
                )}
              </div>
            </Link>
          </li>
        ))}
      </ul>

      <Pagination
        page={orders.data?.meta.page ?? 1}
        lastPage={orders.data?.meta.last_page ?? 1}
        total={orders.data?.meta.total ?? 0}
        onChange={setPage}
      />
    </div>
  );
}
