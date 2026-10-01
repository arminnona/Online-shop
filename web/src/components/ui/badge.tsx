import { cn } from "@/lib/cn";

const tones = {
  neutral: "bg-page-tint text-ink-muted",
  brand: "bg-brand-100 text-brand-800 dark:bg-brand-900 dark:text-brand-100",
  success: "bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200",
  warning: "bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200",
  danger: "bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-200",
} as const;

export function Badge({
  tone = "neutral",
  children,
  className,
}: {
  tone?: keyof typeof tones;
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <span
      className={cn(
        "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap",
        tones[tone],
        className,
      )}
    >
      {children}
    </span>
  );
}

/** رنگ برچسب وضعیت کالا. بایگانی خاکستری است، نه قرمز: خطا نیست. */
export function statusTone(status: string): keyof typeof tones {
  switch (status) {
    case "active":
      return "success";
    case "draft":
      return "warning";
    case "hidden":
      return "neutral";
    case "archived":
      return "neutral";
    default:
      return "neutral";
  }
}
