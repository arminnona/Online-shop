import { IconCheck } from "@/components/shop/icons";
import { cn } from "@/lib/cn";

/**
 * نوار مرحله‌های خرید: سبد ← تسویه ← پرداخت.
 *
 * **مرحله‌های گذشته لینک نیستند.** برگشتن به سبد از خودِ صفحه تسویه
 * ممکن است، ولی نوار مرحله یک **نمودار جایگاه** است نه یک منو؛ لینک
 * کردنش این دو را قاطی می‌کند و مشتری را وسط پرداخت به عقب می‌فرستد.
 *
 * شماره مرحله گذشته با تیک جایگزین می‌شود: «۱» و «۲» کنار هم نمی‌گویند
 * کدام تمام شده.
 *
 * @see docs/SPEC.md بخش ۱۳
 */
export function Steps({ current }: { current: 1 | 2 | 3 }) {
  const steps = ["سبد خرید", "اطلاعات و ثبت", "پرداخت"];

  return (
    <ol className="flex items-center gap-2" aria-label="مرحله‌های خرید">
      {steps.map((label, index) => {
        const position = index + 1;
        const done = position < current;
        const now = position === current;

        return (
          <li key={label} className="flex min-w-0 flex-1 items-center gap-2">
            <span
              className={cn(
                "grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold transition",
                done && "bg-brand text-white",
                now && "bg-brand ring-brand-ring text-white ring-4",
                !done && !now && "bg-page-tint text-ink-muted",
              )}
              aria-current={now ? "step" : undefined}
            >
              {done ? <IconCheck className="size-3.5" /> : toFa(position)}
            </span>

            <span
              className={cn(
                "truncate text-xs",
                now ? "font-medium" : "text-ink-muted",
                "hidden sm:block",
              )}
            >
              {label}
            </span>

            {position < steps.length && (
              <span
                aria-hidden
                className={cn(
                  "h-px min-w-4 flex-1 transition",
                  done ? "bg-brand" : "bg-line",
                )}
              />
            )}
          </li>
        );
      })}
    </ol>
  );
}

function toFa(value: number): string {
  return ["۰", "۱", "۲", "۳"][value] ?? String(value);
}
