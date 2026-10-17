"use client";

import Link from "next/link";
import { useState } from "react";

import { IconArrowLeft, IconReceipt } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Pagination } from "@/components/ui/pagination";
import { useAccountOrders } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { stageTone } from "@/lib/api/orders";
import { formatJalaliShort } from "@/lib/format";

import { Money } from "@/components/ui/money";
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
    return (
      <div className="space-y-3" aria-hidden>
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className="skeleton h-28 rounded-3xl" />
        ))}
      </div>
    );
  }

  if (orders.isError) {
    return <Alert tone="error">{errorMessage(orders.error)}</Alert>;
  }

  const rows = orders.data?.rows ?? [];

  if (rows.length === 0) {
    return (
      <div className="glass-card flex flex-col items-center gap-3 rounded-4xl px-6 py-14 text-center">
        <span className="bg-page-tint text-ink-muted/60 grid size-16 place-items-center rounded-full">
          <IconReceipt className="size-7" />
        </span>
        <p className="text-ink-muted text-sm">هنوز سفارشی ثبت نکرده‌اید.</p>
        <Link
          href="/categories"
          className="bg-brand inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold text-white transition hover:gap-3"
        >
          شروع خرید
          <IconArrowLeft className="size-4" />
        </Link>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <ul className="space-y-3">
        {rows.map((order) => (
          <li key={order.id}>
            <Link
              href={`/account/orders/${order.id}`}
              className="glass-card hover-lift block space-y-3 rounded-3xl p-4"
            >
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-bold" dir="ltr" data-numeric>
                  {order.number}
                </span>

                <Badge tone={stageTone(order.stage)}>{order.stage_label}</Badge>

                {order.is_overdue && <Badge tone="danger">معوق</Badge>}
                {order.payment_mode === "cheque" && <Badge tone="brand">چکی</Badge>}
                {order.awaiting_cheque_settlement ? (
                  <Badge tone="warning">در انتظار پاس شدن چک</Badge>
                ) : (
                  order.has_uncleared_cheque && <Badge tone="warning">چک نقد نشده</Badge>
                )}

                <span className="text-ink-muted ms-auto text-xs">
                  {formatJalaliShort(order.placed_at)}
                </span>
              </div>

              <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1 text-sm">
                <span>
                  <span className="text-ink-muted">مبلغ: </span>
                  <span data-numeric>
                    <Money rial={order.total_rial} />
                  </span>
                </span>

                {order.outstanding_rial > 0 ? (
                  <span className="font-medium text-amber-700 dark:text-amber-400">
                    مانده:{" "}
                    <span data-numeric>
                      <Money rial={order.outstanding_rial} />
                    </span>
                  </span>
                ) : (
                  <span className="text-emerald-700 dark:text-emerald-400">
                    پرداخت شده
                  </span>
                )}

                <IconArrowLeft className="text-ink-muted ms-auto size-4" />
              </div>

              {/*
                نوار پیشرفت پرداخت.
                نسبت است و نه عدد تازه: همان دو مبلغ بالا را به شکلی
                نشان می‌دهد که در یک نگاه خوانده شود. سفارشی که نیمش
                پرداخت شده، با دو عدد کنار هم معلوم نمی‌شود.
              */}
              <PaymentBar total={order.total_rial} outstanding={order.outstanding_rial} />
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

function PaymentBar({ total, outstanding }: { total: number; outstanding: number }) {
  if (total <= 0) {
    return null;
  }

  const paid = Math.max(
    0,
    Math.min(100, Math.round(((total - outstanding) / total) * 100)),
  );

  return (
    <div
      className="bg-page-tint h-1.5 overflow-hidden rounded-full"
      role="progressbar"
      aria-label="پیشرفت پرداخت"
      aria-valuenow={paid}
      aria-valuemin={0}
      aria-valuemax={100}
    >
      <div
        className={paid === 100 ? "h-full bg-emerald-500" : "h-full bg-amber-500"}
        style={{ width: `${paid}%` }}
      />
    </div>
  );
}
