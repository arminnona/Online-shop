"use client";

import Link from "next/link";
import { useState } from "react";

import { IconPriceList } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Money } from "@/components/ui/money";
import { Pagination } from "@/components/ui/pagination";
import { accountInvoiceUrl, useAccountOrders } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { formatJalaliShort } from "@/lib/format";

/**
 * فاکتورها — همان سفارش‌ها، با دکمهٔ دریافت PDF هر کدام (SPEC بخش ۱۸).
 *
 * فاکتور یا پیش‌فاکتور بودن همان قاعدهٔ PDF است (`InvoicePdf::isProforma`):
 * سفارشی که هنوز هیچ پرداخت تأییدشده‌ای ندارد، پیش‌فاکتور می‌گیرد. سفارش
 * لغوشده فاکتوری ندارد.
 */
export default function AccountInvoicesPage() {
  const [page, setPage] = useState(1);
  const orders = useAccountOrders(page);

  if (orders.isLoading) {
    return (
      <div className="space-y-3" aria-hidden>
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className="skeleton h-16 rounded-3xl" />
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
          <IconPriceList className="size-7" />
        </span>
        <p className="text-ink-muted text-sm">هنوز فاکتوری ندارید.</p>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <ul className="glass-card divide-line divide-y rounded-3xl">
        {rows.map((order) => {
          const cancelled = order.stage === "cancelled";
          const proforma = order.paid_rial <= 0;

          return (
            <li
              key={order.id}
              className="flex flex-wrap items-center gap-x-4 gap-y-2 p-4"
            >
              <div className="min-w-0 flex-1">
                <Link
                  href={`/account/orders/${order.id}`}
                  className="font-bold hover:underline"
                  dir="ltr"
                  data-numeric
                >
                  {order.number}
                </Link>
                <p className="text-ink-muted mt-0.5 text-xs">
                  {formatJalaliShort(order.placed_at)} ·{" "}
                  <span data-numeric>
                    <Money rial={order.total_rial} />
                  </span>
                </p>
              </div>

              {cancelled ? (
                <Badge tone="neutral">لغوشده</Badge>
              ) : (
                <a
                  href={accountInvoiceUrl(order.id)}
                  target="_blank"
                  rel="noopener"
                  className="text-brand border-line hover:bg-page-tint rounded-2xl border px-3 py-1.5 text-sm font-medium transition"
                >
                  {proforma ? "پیش‌فاکتور PDF" : "فاکتور PDF"}
                </a>
              )}
            </li>
          );
        })}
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
