import { formatToman } from "@/lib/format";
import { cn } from "@/lib/cn";

/**
 * قیمت، با قیمت پایه خط‌خورده در صورت وجود.
 *
 * **هیچ محاسبه‌ای اینجا نمی‌شود.** `compare_at_rial` را سرور می‌فرستد و
 * خودش تصمیم گرفته که چیزی برای خط زدن هست یا نه — قیمت پله‌ای هم قیمت
 * پایه را خط می‌زند، نه فقط جشنواره. حساب کردن درصد تخفیف در فرانت یعنی
 * دو جا یک قاعده، و روزی دو عدد مختلف.
 *
 * مبالغ **تومان** نمایش داده می‌شوند و ریال ذخیره؛ تبدیل فقط همین‌جا.
 *
 * @see api/app/Domain/Pricing/ResolvedPrice.php — docs/SPEC.md بخش ۶ و ۷
 */
export function Price({
  rial,
  compareAtRial = null,
  size = "md",
  className,
}: {
  rial: number;
  compareAtRial?: number | null;
  size?: "sm" | "md" | "lg";
  className?: string;
}) {
  const sizes = {
    sm: "text-sm",
    md: "text-base",
    lg: "text-2xl",
  } as const;

  return (
    <span className={cn("flex flex-wrap items-baseline gap-x-2", className)}>
      <span className={cn("text-brand-fg font-bold", sizes[size])} data-numeric>
        {formatToman(rial)}
      </span>

      {compareAtRial !== null && (
        <span className="text-ink-muted text-xs line-through" data-numeric>
          {formatToman(compareAtRial, { withUnit: false })}
        </span>
      )}
    </span>
  );
}

/**
 * درصد تخفیف، برای برچسب روی تصویر.
 *
 * این یکی **محاسبه** است، ولی محاسبه‌ای نمایشی: از دو عددی که سرور
 * فرستاده درمی‌آید و هیچ‌جا ذخیره یا فرستاده نمی‌شود.
 */
export function discountPercent(
  rial: number,
  compareAtRial: number | null,
): number | null {
  if (compareAtRial === null || compareAtRial <= 0 || rial >= compareAtRial) {
    return null;
  }

  return Math.round(((compareAtRial - rial) / compareAtRial) * 100);
}
