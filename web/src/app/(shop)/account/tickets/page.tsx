"use client";

import Link from "next/link";
import { useState } from "react";

import { IconArrowLeft, IconHeadset } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useAccountTickets, type TicketStatus } from "@/lib/api/tickets";
import { formatJalaliShort, toPersianDigits } from "@/lib/format";

const STATUS_TONE: Record<TicketStatus, "warning" | "success" | "neutral"> = {
  awaiting_staff: "warning",
  awaiting_customer: "success",
  closed: "neutral",
};

/**
 * فهرست تیکت‌های پشتیبانی مشتری.
 *
 * تیکتی که پاسخ تازه دارد یک نقطه و برچسب «پاسخ تازه» می‌گیرد و
 * بالا می‌ماند (سرور به ترتیب آخرین پیام مرتب می‌کند).
 */
export default function AccountTicketsPage() {
  const [page, setPage] = useState(1);
  const tickets = useAccountTickets(page);

  if (tickets.isLoading) {
    return (
      <div className="space-y-3" aria-hidden>
        {Array.from({ length: 3 }, (_, index) => (
          <div key={index} className="skeleton h-20 rounded-3xl" />
        ))}
      </div>
    );
  }

  if (tickets.isError) {
    return <Alert tone="error">{errorMessage(tickets.error)}</Alert>;
  }

  const rows = tickets.data?.rows ?? [];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-ink-muted text-sm">
          سؤال، مشکل در سفارش یا پیگیری پرداخت؟ برای ما بنویسید.
        </p>

        <Link
          href="/account/tickets/new"
          className="bg-brand inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold text-white transition hover:gap-3"
        >
          تیکت تازه
          <IconArrowLeft className="size-4" />
        </Link>
      </div>

      {rows.length === 0 ? (
        <div className="glass-card flex flex-col items-center gap-3 rounded-4xl px-6 py-14 text-center">
          <span className="bg-page-tint text-ink-muted/60 grid size-16 place-items-center rounded-full">
            <IconHeadset className="size-7" />
          </span>
          <p className="text-ink-muted text-sm">هنوز تیکتی باز نکرده‌اید.</p>
        </div>
      ) : (
        <ul className="space-y-3">
          {rows.map((ticket) => (
            <li key={ticket.id}>
              <Link
                href={`/account/tickets/${ticket.id}`}
                className="glass-card hover-lift block space-y-2 rounded-3xl p-4"
              >
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-bold">{ticket.subject}</span>

                  {ticket.unread && <Badge tone="brand">پاسخ تازه</Badge>}
                  <Badge tone={STATUS_TONE[ticket.status]}>{ticket.status_label}</Badge>

                  <span className="text-ink-muted ms-auto text-xs" data-numeric>
                    {ticket.last_message_at !== null &&
                      formatJalaliShort(ticket.last_message_at)}
                  </span>
                </div>

                <div className="text-ink-muted text-xs">
                  <span data-numeric>تیکت {toPersianDigits(ticket.id)}</span>
                  {ticket.order_number !== null && (
                    <span>
                      {" "}
                      · سفارش{" "}
                      <span data-numeric>{toPersianDigits(ticket.order_number)}</span>
                    </span>
                  )}
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}

      <Pagination
        page={Number(tickets.data?.meta.page ?? 1)}
        lastPage={Number(tickets.data?.meta.last_page ?? 1)}
        total={Number(tickets.data?.meta.total ?? 0)}
        onChange={setPage}
        noun="تیکت"
      />
    </div>
  );
}
