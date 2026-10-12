"use client";

import { useState } from "react";

import { TicketThread } from "@/components/support/ticket-thread";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useAdminReplyTicket,
  useAdminTicket,
  useAdminTicketAction,
  useAdminTickets,
  type TicketRow,
  type TicketStatus,
} from "@/lib/api/tickets";
import { useDebouncedValue } from "@/lib/use-debounced-value";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime, toPersianDigits } from "@/lib/format";

const STATUS_LABELS: Record<TicketStatus | "all", string> = {
  awaiting_staff: "منتظر پاسخ ما",
  awaiting_customer: "پاسخ داده‌شده",
  closed: "بسته‌شده",
  all: "همه",
};

const STATUS_TONE: Record<TicketStatus, "warning" | "success" | "neutral"> = {
  awaiting_staff: "warning",
  awaiting_customer: "success",
  closed: "neutral",
};

/**
 * تیکت‌های پشتیبانی در پنل ادمین.
 *
 * دو ستون: فهرست و گفت‌وگوی تیکت انتخاب‌شده. روی گوشی زیر هم می‌آیند.
 * پیش‌فرض «منتظر پاسخ ما» است، با قدیمی‌ترین بی‌پاسخ در بالا (سرور
 * همین‌طور مرتب می‌کند). پاسخ از بات تلگرام هم همین‌جا دیده می‌شود.
 */
export default function AdminTicketsPage() {
  const [status, setStatus] = useState<TicketStatus | "all">("awaiting_staff");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number | null>(null);

  const debounced = useDebouncedValue(search, 300);
  const tickets = useAdminTickets(status, debounced, page);

  const waiting = tickets.data?.meta.awaiting_staff_count ?? 0;

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">تیکت‌های پشتیبانی</h1>
        <p className="text-ink-muted mt-1 text-sm">
          {waiting > 0
            ? `${toPersianDigits(waiting)} تیکت منتظر پاسخ شماست.`
            : "تیکتی منتظر پاسخ نیست."}
        </p>
      </header>

      <div className="flex flex-wrap items-center gap-3">
        <nav className="plain-surface flex flex-wrap gap-1 rounded-2xl p-1">
          {(Object.keys(STATUS_LABELS) as (TicketStatus | "all")[]).map((key) => (
            <button
              key={key}
              type="button"
              className={cn(
                "rounded-xl px-3 py-2 text-sm transition",
                status === key ? "bg-brand text-white" : "hover:bg-page-tint",
              )}
              onClick={() => {
                setStatus(key);
                setPage(1);
              }}
            >
              {STATUS_LABELS[key]}
            </button>
          ))}
        </nav>

        <input
          className={cn(inputClass, "max-w-64")}
          placeholder="جستجو: موضوع، نام یا موبایل"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
          aria-label="جستجو در تیکت‌ها"
        />
      </div>

      {tickets.isError && <Alert tone="error">{errorMessage(tickets.error)}</Alert>}

      <div className="grid gap-6 lg:grid-cols-[22rem_1fr] lg:items-start">
        <section className="space-y-3">
          {tickets.isLoading ? (
            <LoadingBlock />
          ) : (
            <ul className="divide-line plain-surface divide-y rounded-2xl">
              {(tickets.data?.rows ?? []).map((ticket) => (
                <TicketListItem
                  key={ticket.id}
                  ticket={ticket}
                  active={ticket.id === selected}
                  onSelect={() => setSelected(ticket.id)}
                />
              ))}

              {(tickets.data?.rows ?? []).length === 0 && (
                <li className="text-ink-muted px-4 py-8 text-center text-sm">
                  تیکتی در این وضعیت نیست.
                </li>
              )}
            </ul>
          )}

          <Pagination
            page={Number(tickets.data?.meta.page ?? 1)}
            lastPage={Number(tickets.data?.meta.last_page ?? 1)}
            total={Number(tickets.data?.meta.total ?? 0)}
            onChange={setPage}
            noun="تیکت"
          />
        </section>

        <section className="min-w-0">
          {selected === null ? (
            <div className="plain-surface text-ink-muted rounded-2xl px-4 py-16 text-center text-sm">
              یک تیکت را از فهرست انتخاب کنید.
            </div>
          ) : (
            <TicketPanel key={selected} id={selected} />
          )}
        </section>
      </div>
    </div>
  );
}

function TicketListItem({
  ticket,
  active,
  onSelect,
}: {
  ticket: TicketRow;
  active: boolean;
  onSelect: () => void;
}) {
  return (
    <li>
      <button
        type="button"
        onClick={onSelect}
        className={cn(
          "block w-full space-y-1 px-4 py-3 text-start transition",
          active ? "bg-brand-tint" : "hover:bg-page-tint",
        )}
      >
        <span className="flex items-center gap-2">
          {ticket.unread && (
            <span
              aria-label="خوانده‌نشده"
              className="bg-brand size-2 shrink-0 rounded-full"
            />
          )}
          <span
            className={cn(
              "truncate text-sm",
              ticket.unread ? "font-bold" : "font-medium",
            )}
          >
            {ticket.subject}
          </span>
        </span>

        <span className="text-ink-muted flex flex-wrap items-center gap-x-2 text-xs">
          <span>{ticket.customer_name}</span>
          {ticket.order_number !== null && (
            <span data-numeric>سفارش {toPersianDigits(ticket.order_number)}</span>
          )}
          <span className="ms-auto" data-numeric>
            {ticket.last_message_at !== null &&
              formatJalaliDateTime(ticket.last_message_at)}
          </span>
        </span>

        <Badge tone={STATUS_TONE[ticket.status]}>{ticket.status_label}</Badge>
      </button>
    </li>
  );
}

function TicketPanel({ id }: { id: number }) {
  const ticket = useAdminTicket(id);
  const reply = useAdminReplyTicket(id);
  const close = useAdminTicketAction(id, "close");
  const reopen = useAdminTicketAction(id, "reopen");

  if (ticket.isLoading) {
    return <LoadingBlock />;
  }

  if (ticket.isError || ticket.data === undefined) {
    return (
      <Alert tone="error">
        {ticket.isError ? errorMessage(ticket.error) : "این تیکت پیدا نشد."}
      </Alert>
    );
  }

  const data = ticket.data;
  const closed = data.status === "closed";

  return (
    <div className="space-y-4">
      <header className="plain-surface space-y-2 rounded-2xl p-4">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="font-bold">{data.subject}</h2>
          <Badge tone={STATUS_TONE[data.status]}>{data.status_label}</Badge>

          <span className="ms-auto flex gap-2">
            {closed ? (
              <Button
                size="sm"
                variant="secondary"
                loading={reopen.isPending}
                onClick={() => reopen.mutate()}
              >
                باز کردن دوباره
              </Button>
            ) : (
              <Button
                size="sm"
                variant="secondary"
                loading={close.isPending}
                onClick={() => close.mutate()}
              >
                بستن تیکت
              </Button>
            )}
          </span>
        </div>

        <p className="text-ink-muted text-xs">
          {data.customer_name}
          {data.order_number !== null && (
            <span data-numeric> · سفارش {toPersianDigits(data.order_number)}</span>
          )}
        </p>

        {(close.isError || reopen.isError) && (
          <Alert tone="error">{errorMessage(close.error ?? reopen.error)}</Alert>
        )}
      </header>

      <TicketThread
        messages={data.messages}
        viewer="staff"
        closed={closed}
        closedNote="تیکت بسته است؛ برای پاسخ دادن، اول آن را دوباره باز کنید."
        sending={reply.isPending}
        error={reply.error ?? undefined}
        onSend={(input) => reply.mutateAsync(input)}
      />
    </div>
  );
}
