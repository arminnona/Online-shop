import type { ReactNode } from "react";

import { IconCheck, IconClose, IconInfo } from "@/components/shop/icons";
import { cn } from "@/lib/cn";

const tones = {
  error:
    "bg-red-50 text-red-900 border-red-200 " +
    "dark:bg-red-950/40 dark:text-red-100 dark:border-red-900",
  success:
    "bg-emerald-50 text-emerald-900 border-emerald-200 " +
    "dark:bg-emerald-950/40 dark:text-emerald-100 dark:border-emerald-900",
  info:
    "bg-sky-50 text-sky-900 border-sky-200 " +
    "dark:bg-sky-950/40 dark:text-sky-100 dark:border-sky-900",
  warning:
    "bg-amber-50 text-amber-900 border-amber-200 " +
    "dark:bg-amber-950/40 dark:text-amber-100 dark:border-amber-900",
} as const;

/**
 * آیکون هر لحن.
 *
 * رنگ به‌تنهایی کافی نیست: کسی که رنگ‌ها را تفکیک نمی‌کند، «موفق» و
 * «خطا» را یکسان می‌بیند. شکل، همان تفاوت را بدون تکیه بر رنگ می‌رساند.
 */
const icons = {
  error: IconClose,
  success: IconCheck,
  info: IconInfo,
  warning: IconInfo,
} as const;

export function Alert({
  tone = "info",
  title,
  children,
  className,
}: {
  tone?: keyof typeof tones;
  title?: string;
  children?: ReactNode;
  className?: string;
}) {
  const Icon = icons[tone];

  return (
    <div
      // خطا باید برای صفحه‌خوان هم اعلام شود، نه فقط دیده شود.
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "flex gap-3 rounded-2xl border p-4 text-sm leading-6",
        tones[tone],
        className,
      )}
    >
      <Icon className="mt-0.5 size-4.5 shrink-0 opacity-80" />

      <div className="min-w-0 flex-1">
        {title !== undefined && <p className="font-semibold">{title}</p>}
        {children}
      </div>
    </div>
  );
}
