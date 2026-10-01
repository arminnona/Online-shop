import { cn } from "@/lib/cn";

export function Spinner({ className, label }: { className?: string; label?: string }) {
  return (
    <span role="status" className={cn("inline-flex items-center gap-2", className)}>
      <span
        aria-hidden
        className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      />
      <span className="sr-only">{label ?? "در حال بارگذاری"}</span>
    </span>
  );
}

/** حالت بارگذاری تمام‌صفحه برای بخش‌های پنل. */
export function LoadingBlock({ label }: { label?: string }) {
  return (
    <div className="text-ink-muted flex items-center justify-center gap-3 py-16">
      <Spinner />
      <span className="text-sm">{label ?? "در حال بارگذاری…"}</span>
    </div>
  );
}
