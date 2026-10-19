"use client";

import { IconCheck, stageIcon } from "@/components/shop/order-stage-icons";
import type { OrderStage, OrderTimelineEntry } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime } from "@/lib/format";

/** مسیر عادی سفارش؛ «placed» همان اولین گام حساب می‌شود. */
const PATH: { stage: OrderStage; label: string }[] = [
  { stage: "awaiting_payment", label: "در انتظار پرداخت" },
  { stage: "payment_review", label: "بررسی پرداخت" },
  { stage: "confirmed", label: "تأیید شد" },
  { stage: "picking", label: "جمع‌آوری" },
  { stage: "packing", label: "بسته‌بندی" },
  { stage: "shipped", label: "ارسال شد" },
  { stage: "delivered", label: "تحویل شد" },
  { stage: "closed", label: "بسته شد" },
];

function pathIndex(stage: OrderStage): number {
  if (stage === "placed") return 0;
  return PATH.findIndex((one) => one.stage === stage);
}

type StepState = "done" | "current" | "upcoming" | "cancelled";

interface Step {
  stage: OrderStage;
  label: string;
  state: StepState;
  entry: OrderTimelineEntry | undefined;
}

function buildSteps(stage: OrderStage, history: OrderTimelineEntry[]): Step[] {
  const entryFor = (target: OrderStage) =>
    history.find(
      (one) =>
        one.to_stage === target ||
        (target === "awaiting_payment" && one.to_stage === "placed"),
    );

  const labelFor = (target: OrderStage, fallback: string) =>
    history.find((one) => one.to_stage === target)?.to_label ?? fallback;

  if (stage === "cancelled") {
    const reached = history.reduce(
      (max, one) => Math.max(max, pathIndex(one.to_stage)),
      -1,
    );

    const steps: Step[] = PATH.slice(0, reached + 1).map((one) => ({
      stage: one.stage,
      label: labelFor(one.stage, one.label),
      state: "done",
      entry: entryFor(one.stage),
    }));

    steps.push({
      stage: "cancelled",
      label: labelFor("cancelled", "لغو شد"),
      state: "cancelled",
      entry: history.findLast((one) => one.to_stage === "cancelled"),
    });

    return steps;
  }

  const current = pathIndex(stage);

  return PATH.map((one, index) => ({
    stage: one.stage,
    label: labelFor(one.stage, one.label),
    // مرحله پایانی که به آن رسیده‌ایم، «انجام‌شده» است نه «در جریان».
    state:
      index < current || (index === current && stage === "closed")
        ? "done"
        : index === current
          ? "current"
          : "upcoming",
    entry: entryFor(one.stage),
  }));
}

const STATE_TEXT: Record<StepState, string> = {
  done: "انجام شد",
  current: "مرحله فعلی",
  upcoming: "در انتظار",
  cancelled: "لغو شد",
};

/**
 * خط زمانی تصویری سفارش: گام‌های آیکون‌دار + لاگ جزئیات (بسته).
 * افقی در md به بالا (RTL: اولین گام راست)، عمودی در موبایل.
 */
export function OrderTimeline({
  stage,
  history,
  showActor = false,
}: {
  stage: OrderStage;
  history: OrderTimelineEntry[];
  /** در پنل مدیر نام کاربر هم نشان داده می‌شود. */
  showActor?: boolean;
}) {
  const steps = buildSteps(stage, history);

  return (
    <div className="space-y-3">
      <ol className="glass-card rounded-2xl p-4 md:flex md:p-5">
        {steps.map((step, index) => {
          const Icon = stageIcon(step.stage);
          const last = index === steps.length - 1;
          const reachedState = step.state !== "upcoming";
          // خط بعد از این گام فقط وقتی پر است که خودِ گام طی شده باشد.
          const lineFilled = step.state === "done";
          const lineDanger = steps[index + 1]?.state === "cancelled";

          return (
            <li
              key={step.stage}
              aria-current={step.state === "current" ? "step" : undefined}
              className={cn(
                "relative flex gap-4 md:flex-1 md:flex-col md:items-center md:gap-2 md:text-center",
                !last && "pb-6 md:pb-0",
              )}
            >
              {!last && (
                <span
                  aria-hidden
                  className={cn(
                    "absolute start-[19px] top-10 bottom-0 w-0.5 rounded-full",
                    "md:start-1/2 md:top-5 md:bottom-auto md:h-0.5 md:w-full md:-translate-y-px",
                    lineFilled ? (lineDanger ? "bg-rose-500" : "bg-brand") : "bg-line",
                  )}
                />
              )}

              <span
                className={cn(
                  "relative z-10 flex size-10 shrink-0 items-center justify-center rounded-full border-2 transition",
                  step.state === "done" && "bg-brand border-brand text-white",
                  step.state === "current" &&
                    "border-brand bg-brand-tint text-brand ring-brand-ring ring-4",
                  step.state === "upcoming" && "border-line bg-page text-ink-muted",
                  step.state === "cancelled" && "border-rose-600 bg-rose-600 text-white",
                )}
              >
                {step.state === "current" && (
                  <span
                    aria-hidden
                    className="border-brand absolute inset-0 rounded-full border-2 motion-safe:animate-ping"
                  />
                )}

                <Icon className="relative size-5" />

                {step.state === "done" && (
                  <span
                    aria-hidden
                    className="text-brand absolute -end-1 -bottom-1 flex size-4 items-center justify-center rounded-full bg-white shadow"
                  >
                    <IconCheck className="size-3" />
                  </span>
                )}
              </span>

              <div className="min-w-0 flex-1 text-sm md:flex-none">
                <p
                  className={cn(
                    "font-medium",
                    step.state === "upcoming" && "text-ink-muted",
                    step.state === "cancelled" && "text-rose-700 dark:text-rose-400",
                    step.state === "current" && "text-brand",
                  )}
                >
                  {step.label}
                  <span className="sr-only"> — {STATE_TEXT[step.state]}</span>
                </p>

                {reachedState && step.entry !== undefined && (
                  <p className="text-ink-muted mt-0.5 text-xs" data-numeric>
                    {formatJalaliDateTime(step.entry.created_at)}
                  </p>
                )}

                {reachedState && step.entry?.note != null && (
                  <p
                    className="text-ink-muted mt-0.5 text-xs leading-5 md:mx-auto md:max-w-32"
                    title={step.entry.note}
                  >
                    {step.entry.note}
                  </p>
                )}
              </div>
            </li>
          );
        })}
      </ol>

      {history.length > 0 && (
        <details className="glass-card group rounded-2xl">
          <summary className="cursor-pointer list-none rounded-2xl px-4 py-3 text-sm font-medium select-none">
            جزئیات زمانی
            <span className="text-ink-muted ms-2 text-xs group-open:hidden">(نمایش)</span>
          </summary>

          <ol className="divide-line divide-y border-t border-[var(--line)]">
            {history.map((entry) => {
              const Icon = stageIcon(entry.to_stage);

              return (
                <li key={entry.id} className="flex gap-3 p-3 text-sm">
                  <span
                    className={cn(
                      "flex size-8 shrink-0 items-center justify-center rounded-full",
                      entry.to_stage === "cancelled"
                        ? "bg-rose-600/10 text-rose-700 dark:text-rose-400"
                        : "bg-brand-tint text-brand",
                    )}
                  >
                    <Icon className="size-4" />
                  </span>

                  <div className="min-w-0 flex-1">
                    <p className="font-medium">
                      {showActor && entry.from_label !== null && (
                        <span className="text-ink-muted font-normal">
                          {entry.from_label} ←{" "}
                        </span>
                      )}
                      {entry.to_label}
                    </p>
                    {(entry.note !== null || showActor) && (
                      <p className="text-ink-muted text-xs">
                        {showActor && (entry.user_name ?? "سامانه")}
                        {showActor && entry.note !== null && " — "}
                        {entry.note}
                      </p>
                    )}
                  </div>

                  <span className="text-ink-muted shrink-0 text-xs" data-numeric>
                    {formatJalaliDateTime(entry.created_at)}
                  </span>
                </li>
              );
            })}
          </ol>
        </details>
      )}
    </div>
  );
}
