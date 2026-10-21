"use client";

import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { api } from "@/lib/api/client";
import { errorMessage } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime } from "@/lib/format";

/** مرحله و خط زمانی یک چک (`ChequeReviewPayload` سرور). */
export interface ChequeReview {
  stage: ChequeStage;
  stage_label: string;
  step: string | null;
  next_step: string | null;
  next_step_label: string | null;
  can_review: boolean;
  events: {
    id: number;
    action: "submit" | "approve" | "reject";
    step: string;
    step_label: string;
    user_name: string | null;
    note: string | null;
    at: string;
  }[];
}

export type ChequeStage =
  | "submitted"
  | "terms_approved"
  | "sayad_verified"
  | "received"
  | "deposited"
  | "cleared"
  | "bounced"
  | "rejected";

const STAGES: { key: ChequeStage; label: string }[] = [
  { key: "submitted", label: "ثبت" },
  { key: "terms_approved", label: "مبلغ و تاریخ" },
  { key: "sayad_verified", label: "صیادی" },
  { key: "received", label: "اصل چک" },
  { key: "deposited", label: "بانک" },
  { key: "cleared", label: "پاس" },
];

/**
 * نوار مراحل چک: مرحله‌های گذشته پر، مرحلهٔ فعلی تپنده، بقیه خالی.
 * برای ادمین و مشتری مشترک است.
 */
export function ChequeStepper({
  stage,
  compact = false,
}: {
  stage: ChequeStage;
  compact?: boolean;
}) {
  const failed = stage === "rejected" || stage === "bounced";
  const index = STAGES.findIndex((one) => one.key === stage);

  return (
    <ol
      className={cn("flex items-center", compact ? "gap-1" : "gap-1.5")}
      aria-label="مراحل چک"
    >
      {STAGES.map((one, i) => {
        const done = !failed && i <= index;
        const current = !failed && i === index;

        return (
          <li key={one.key} className="flex min-w-0 flex-1 flex-col items-center gap-1">
            <span
              className={cn(
                "relative h-1.5 w-full overflow-hidden rounded-full",
                failed ? "bg-rose-500/25" : "bg-line/70",
              )}
            >
              <span
                className={cn(
                  "absolute inset-y-0 right-0 rounded-full transition-[width] duration-700 ease-out",
                  current ? "bg-brand animate-pulse" : "bg-brand",
                )}
                style={{ width: done ? "100%" : "0%", transitionDelay: `${i * 80}ms` }}
              />
            </span>
            {!compact && (
              <span
                className={cn(
                  "truncate text-[10px]",
                  current
                    ? "text-brand-deep font-bold"
                    : done
                      ? "text-ink"
                      : "text-ink-muted",
                )}
              >
                {one.label}
              </span>
            )}
          </li>
        );
      })}
    </ol>
  );
}

function useChequeStep(paymentId: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { decision: "approve" | "reject"; reason?: string }) =>
      (await api.post(`/admin/payments/${paymentId}/cheque-step`, input)).data,
    /*
     | سفارش (`orders`)، میز چک (`admin/cheques`) و فهرست پرداخت‌ها همه
     | تازه می‌شوند و جهش تا رسیدن دادهٔ تازه «در حال انجام» می‌ماند: وگرنه
     | دکمه زودتر آزاد می‌شد و کلیک دوم، مرحلهٔ بعد را هم تأیید می‌کرد.
     */
    onSuccess: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: ["orders"] }),
        queryClient.invalidateQueries({ queryKey: ["admin"] }),
      ]),
  });
}

/**
 * بررسی یک چک: نوار مراحل، دکمهٔ مرحلهٔ بعد، رد با دلیل، و خط زمانی
 * تصمیم‌ها با نام تصمیم‌گیرنده.
 */
export function ChequeReviewPanel({
  paymentId,
  review,
  showTimeline = true,
  actionsOnly = false,
}: {
  paymentId: number;
  review: ChequeReview;
  showTimeline?: boolean;
  /** فقط دکمه‌ها؛ برای جدول میز چک که مرحله را ستون کناری نشان می‌دهد. */
  actionsOnly?: boolean;
}) {
  const step = useChequeStep(paymentId);
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState("");

  return (
    <div className="space-y-3">
      {!actionsOnly && (
        <>
          <div className="flex items-center gap-2">
            <span
              className={cn(
                "rounded-full px-2.5 py-0.5 text-xs font-semibold",
                review.stage === "rejected" || review.stage === "bounced"
                  ? "bg-rose-500/12 text-rose-700"
                  : review.stage === "cleared"
                    ? "bg-emerald-500/12 text-emerald-700"
                    : "bg-brand-tint text-brand-deep",
              )}
            >
              {review.stage_label}
            </span>
          </div>

          <ChequeStepper stage={review.stage} />
        </>
      )}

      {review.next_step !== null && (
        <div className="flex flex-wrap items-center gap-2">
          {review.can_review ? (
            <>
              <Button
                size="sm"
                loading={step.isPending && !rejecting}
                disabled={step.isPending}
                onClick={() => {
                  if (!step.isPending) step.mutate({ decision: "approve" });
                }}
              >
                ✓ {review.next_step_label}
              </Button>
              <Button
                size="sm"
                variant="ghost"
                disabled={step.isPending}
                onClick={() => setRejecting((v) => !v)}
              >
                رد چک
              </Button>
            </>
          ) : (
            <span className="text-ink-muted text-xs">
              «{review.next_step_label}» دسترسی جدا می‌خواهد.
            </span>
          )}
        </div>
      )}

      {rejecting && (
        <div className="cheque-pop flex flex-wrap gap-2">
          <input
            className={cn(inputClass, "min-w-48 flex-1")}
            placeholder="دلیل رد (برای مشتری فرستاده می‌شود)"
            value={reason}
            onChange={(event) => setReason(event.target.value)}
          />
          <Button
            size="sm"
            variant="danger"
            disabled={reason.trim().length < 3}
            loading={step.isPending}
            onClick={() =>
              step.mutate(
                { decision: "reject", reason },
                {
                  onSuccess: () => {
                    setRejecting(false);
                    setReason("");
                  },
                },
              )
            }
          >
            ثبت رد
          </Button>
        </div>
      )}

      {step.isError && (
        <p className="text-xs text-rose-700">{errorMessage(step.error)}</p>
      )}

      {showTimeline && <ChequeEvents events={review.events} />}
    </div>
  );
}

/** خط زمانی تصمیم‌ها: چه کسی، کی، کدام مرحله. */
export function ChequeEvents({ events }: { events: ChequeReview["events"] }) {
  if (events.length === 0) return null;

  return (
    <ol className="border-line space-y-2 border-s-2 ps-3">
      {events.map((event) => (
        <li key={event.id} className="relative text-xs">
          <span
            className={cn(
              "absolute -start-[1.13rem] top-1 size-2.5 rounded-full ring-2 ring-[var(--surface)]",
              event.action === "reject"
                ? "bg-rose-500"
                : event.action === "submit"
                  ? "bg-ink-muted"
                  : "bg-emerald-500",
            )}
          />
          <span className="font-semibold">{event.step_label}</span>
          {event.user_name && <span className="text-ink-muted">، {event.user_name}</span>}
          <span className="text-ink-muted block">{formatJalaliDateTime(event.at)}</span>
          {event.note && <span className="text-ink-muted block">«{event.note}»</span>}
        </li>
      ))}
    </ol>
  );
}
