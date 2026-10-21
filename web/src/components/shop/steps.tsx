import { IconCheck } from "@/components/shop/icons";
import { cn } from "@/lib/cn";

/**
 * نوار مرحله‌های خرید: سبد ← اطلاعات ← چک و تسویه ← ثبت و پرداخت.
 *
 * **مرحله‌های گذشته لینک نیستند.** برگشتن به سبد از خودِ صفحه تسویه
 * ممکن است، ولی نوار مرحله یک **نمودار جایگاه** است نه یک منو؛ لینک
 * کردنش این دو را قاطی می‌کند و مشتری را وسط پرداخت به عقب می‌فرستد.
 *
 * شماره مرحله گذشته با تیک جایگزین می‌شود: «۱» و «۲» کنار هم نمی‌گویند
 * کدام تمام شده.
 *
 * **نوار تمام‌عرض است**: اولین دایره سمت راست و آخرینش سمت چپ می‌نشیند و
 * خط‌ها فاصلهٔ بینشان را پر می‌کنند. اگر هر مرحله سهم مساوی (`flex-1`) بگیرد،
 * آخری که خط ندارد فضای خالی در انتهای نوار می‌گذارد.
 *
 * @see docs/SPEC.md بخش ۱۳
 */
export const STEP_LABELS = ["سبد خرید", "اطلاعات", "چک و تسویه", "ثبت و پرداخت"] as const;

export function Steps({ current }: { current: 1 | 2 | 3 | 4 }) {
  return (
    <div className="space-y-2">
      <ol className="flex items-center gap-2" aria-label="مرحله‌های خرید">
        {STEP_LABELS.map((label, index) => {
          const position = index + 1;
          const done = position < current;
          const now = position === current;
          const last = position === STEP_LABELS.length;

          return (
            <li
              key={label}
              className={cn("flex items-center gap-2", !last && "min-w-0 flex-1")}
            >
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
                  "hidden truncate text-xs sm:block",
                  now ? "font-medium" : "text-ink-muted",
                )}
              >
                {label}
              </span>

              {!last && (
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

      {/* گوشی: برچسب‌ها جا نمی‌شوند؛ فقط نام مرحلهٔ جاری زیر نوار. */}
      <p className="text-ink-muted text-xs sm:hidden">
        مرحله {toFa(current)} از {toFa(STEP_LABELS.length)}:{" "}
        <span className="text-ink font-medium">{STEP_LABELS[current - 1]}</span>
      </p>
    </div>
  );
}

function toFa(value: number): string {
  return ["۰", "۱", "۲", "۳", "۴"][value] ?? String(value);
}
