"use client";

import type { ReactNode } from "react";

import { IconCheck } from "@/components/shop/icons";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

export interface WizardStep {
  key: string;
  label: string;
}

/**
 * نوار مرحله‌ها: دایره‌های شماره‌دار با خط وصل‌کننده.
 *
 * مرحله‌های گذشته قابل کلیک‌اند (برگشتن و اصلاح)، ولی جلو رفتن فقط با دکمهٔ
 * «بعدی» ممکن است تا کسی مرحله‌ای را رد نکند.
 */
export function WizardSteps({
  steps,
  current,
  onJump,
}: {
  steps: WizardStep[];
  current: number;
  onJump: (index: number) => void;
}) {
  return (
    <ol
      className="plain-surface flex items-start gap-1 rounded-2xl p-3 sm:p-4"
      aria-label="مرحله‌های ثبت سفارش"
    >
      {steps.map((step, index) => {
        const done = index < current;
        const now = index === current;

        return (
          <li
            key={step.key}
            className="flex min-w-0 flex-1 flex-col items-center gap-1.5"
          >
            <div className="flex w-full items-center">
              <span
                aria-hidden
                className={cn(
                  "h-0.5 flex-1 transition",
                  index === 0
                    ? "bg-transparent"
                    : index <= current
                      ? "bg-brand"
                      : "bg-line",
                )}
              />
              <button
                type="button"
                disabled={!done}
                onClick={() => onJump(index)}
                aria-current={now ? "step" : undefined}
                aria-label={`${step.label}${done ? " (انجام شد)" : ""}`}
                className={cn(
                  "grid size-8 shrink-0 place-items-center rounded-full text-xs font-bold transition",
                  done && "bg-brand cursor-pointer text-white hover:opacity-90",
                  now && "bg-brand ring-brand-ring text-white ring-4",
                  !done && !now && "bg-page-tint text-ink-muted cursor-default",
                )}
              >
                {done ? <IconCheck className="size-4" /> : toPersianDigits(index + 1)}
              </button>
              <span
                aria-hidden
                className={cn(
                  "h-0.5 flex-1 transition",
                  index === steps.length - 1
                    ? "bg-transparent"
                    : index < current
                      ? "bg-brand"
                      : "bg-line",
                )}
              />
            </div>

            <span
              className={cn(
                "w-full truncate text-center text-[11px] sm:text-xs",
                now ? "text-ink font-semibold" : "text-ink-muted",
              )}
            >
              {step.label}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

/** قاب هر مرحله: عنوان، توضیح کوتاه، محتوا و دکمه‌های قبلی/بعدی. */
export function StepFrame({
  title,
  hint,
  children,
  onBack,
  onNext,
  nextLabel = "ادامه",
  nextDisabled,
  blocker,
  nextLoading,
}: {
  title: string;
  hint?: string;
  children: ReactNode;
  onBack?: () => void;
  onNext?: () => void;
  nextLabel?: string;
  nextDisabled?: boolean;
  /** چرا «ادامه» غیرفعال است؛ زیر دکمه نوشته می‌شود تا کاربر گیج نشود. */
  blocker?: string | null;
  nextLoading?: boolean;
}) {
  return (
    <section className="plain-surface space-y-5 rounded-2xl p-4 sm:p-6">
      <header className="space-y-1">
        <h2 className="text-lg font-bold">{title}</h2>
        {hint !== undefined && <p className="text-ink-muted text-sm">{hint}</p>}
      </header>

      {children}

      <footer className="border-line flex flex-wrap items-center justify-between gap-3 border-t pt-4">
        {onBack ? (
          <Button variant="secondary" onClick={onBack}>
            قبلی
          </Button>
        ) : (
          <span />
        )}

        {onNext && (
          <div className="flex flex-col items-end gap-1">
            <Button disabled={nextDisabled} loading={nextLoading} onClick={onNext}>
              {nextLabel}
            </Button>
            {nextDisabled === true && blocker ? (
              <p className="text-ink-muted text-xs">{blocker}</p>
            ) : null}
          </div>
        )}
      </footer>
    </section>
  );
}
