"use client";

import { useSyncExternalStore } from "react";

import { IconClock } from "@/components/shop/icons";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime, toPersianDigits } from "@/lib/format";

function subscribeToSeconds(onChange: () => void): () => void {
  const timer = window.setInterval(onChange, 1_000);
  return () => window.clearInterval(timer);
}

const pad = (n: number) => String(n).padStart(2, "0");

/** باقی‌ماندهٔ مهلت به ثانیه؛ پیش از هیدریشن `null`. */
export function useSecondsLeft(dueAt: string | null): number | null {
  const now = useSyncExternalStore(
    subscribeToSeconds,
    () => Math.floor(Date.now() / 1_000),
    () => null,
  );
  if (now === null || dueAt === null) return null;
  return Math.max(0, Math.floor(new Date(dueAt).getTime() / 1_000) - now);
}

/**
 * مهلت نهایی کردن پرداخت پس از «رزرو کالا».
 *
 * مهلت را سرور از گروه مشتری داده (`payment_due_at`)؛ این فقط نمایش است و ساعت
 * مرورگر مبنای تصمیم نیست. پس از آن، اگر پرداختی ثبت نشده باشد، سفارش خودکار
 * لغو و رزرو آزاد می‌شود.
 */
export function PaymentTimer({
  dueAt,
  className,
}: {
  dueAt: string;
  className?: string;
}) {
  const left = useSecondsLeft(dueAt);
  const expired = left === 0;
  const urgent = left !== null && left > 0 && left <= 10 * 60;

  const days = left === null ? 0 : Math.floor(left / 86_400);
  const hours = left === null ? 0 : Math.floor((left % 86_400) / 3600);
  const minutes = left === null ? 0 : Math.floor((left % 3600) / 60);
  const seconds = left === null ? 0 : left % 60;
  const time =
    days > 0 || hours > 0
      ? `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`
      : `${pad(minutes)}:${pad(seconds)}`;

  return (
    <div
      className={cn(
        "glass-card flex flex-wrap items-center gap-3 rounded-3xl p-4",
        expired && "border-rose-500/40",
        className,
      )}
      role="timer"
      aria-live="off"
    >
      <span
        className={cn(
          "grid size-11 shrink-0 place-items-center rounded-2xl",
          expired
            ? "bg-rose-500/12 text-rose-600 dark:text-rose-400"
            : urgent
              ? "bg-amber-500/15 text-amber-700 dark:text-amber-400"
              : "bg-brand-tint text-brand-fg",
        )}
      >
        <IconClock className="size-5" />
      </span>

      <div className="min-w-0 flex-1 text-sm leading-6">
        {expired ? (
          <>
            <p className="font-bold text-rose-600 dark:text-rose-400">
              مهلت پرداخت تمام شد
            </p>
            <p className="text-ink-muted text-xs">
              اگر پرداختی ثبت نشود، سفارش به‌زودی لغو و کالاها آزاد می‌شوند.
            </p>
          </>
        ) : (
          <>
            <p className="font-medium">کالاها برای شما رزرو شده‌اند</p>
            <p className="text-ink-muted text-xs">
              تا {formatJalaliDateTime(dueAt)} فرصت دارید پرداخت را نهایی کنید؛ پس از آن
              رزرو آزاد می‌شود.
            </p>
          </>
        )}
      </div>

      {!expired && left !== null && (
        <span
          className={cn(
            "rounded-2xl px-3 py-1.5 text-xl font-bold tabular-nums",
            urgent
              ? "bg-amber-500/15 text-amber-700 dark:text-amber-400"
              : "bg-brand-tint text-brand-fg",
          )}
          data-numeric
          aria-label="زمان باقی‌مانده"
        >
          {days > 0 && `${toPersianDigits(days)} روز و `}
          <span dir="ltr">{toPersianDigits(time)}</span>
        </span>
      )}
    </div>
  );
}
