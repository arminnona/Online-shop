"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

import { TicketThread } from "@/components/support/ticket-thread";
import { Alert } from "@/components/ui/alert";
import { BackLink } from "@/components/ui/back-link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useAccountTicket, useCloseTicket, useReplyTicket } from "@/lib/api/tickets";
import { toPersianDigits } from "@/lib/format";

/**
 * یک تیکت در پنل مشتری: گفت‌وگو، پاسخ و بستن.
 *
 * تیکت بسته فقط خواندنی است و موضوع تازه تیکت تازه می‌خواهد؛ این
 * هم گفت‌وگوها را مرتب نگه می‌دارد و هم جلوی بازشدن بی‌صدای تیکتی را
 * می‌گیرد که پشتیبانی بسته است.
 */
export default function AccountTicketPage() {
  const params = useParams<{ id: string }>();
  const id = Number(params.id);

  const ticket = useAccountTicket(id);
  const reply = useReplyTicket(id);
  const close = useCloseTicket(id);

  if (ticket.isLoading) {
    return <LoadingBlock />;
  }

  if (ticket.isError || ticket.data === undefined) {
    return (
      <div className="space-y-4">
        <Alert tone="error">
          {ticket.isError ? errorMessage(ticket.error) : "این تیکت پیدا نشد."}
        </Alert>
        <BackLink fallback="/account/tickets" className="text-brand text-sm underline">
          بازگشت
        </BackLink>
      </div>
    );
  }

  const data = ticket.data;
  const closed = data.status === "closed";

  return (
    <div className="space-y-5">
      <header className="glass-card space-y-2 rounded-3xl p-4">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="font-bold">{data.subject}</h2>
          <Badge
            tone={
              closed
                ? "neutral"
                : data.status === "awaiting_staff"
                  ? "warning"
                  : "success"
            }
          >
            {data.status_label}
          </Badge>

          {!closed && (
            <Button
              variant="ghost"
              size="sm"
              className="ms-auto"
              loading={close.isPending}
              onClick={() => close.mutate()}
            >
              بستن تیکت
            </Button>
          )}
        </div>

        <p className="text-ink-muted text-xs">
          <span data-numeric>تیکت {toPersianDigits(data.id)}</span>
          {data.order_number !== null && (
            <span>
              {" "}
              · سفارش{" "}
              <Link
                href={`/account/orders/${data.order_id}`}
                className="text-brand underline"
                data-numeric
              >
                {toPersianDigits(data.order_number)}
              </Link>
            </span>
          )}
        </p>

        {close.isError && <Alert tone="error">{errorMessage(close.error)}</Alert>}
      </header>

      <TicketThread
        messages={data.messages}
        viewer="customer"
        closed={closed}
        closedNote="این تیکت بسته شده. برای موضوع تازه، تیکت جدید باز کنید."
        sending={reply.isPending}
        error={reply.error ?? undefined}
        onSend={(input) => reply.mutateAsync(input)}
      />
    </div>
  );
}
