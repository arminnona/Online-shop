import { formatToman, toPersianDigits } from "@/lib/format";
import { cn } from "@/lib/cn";

import { Money } from "@/components/ui/money";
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
  labeled = false,
  className,
}: {
  rial: number;
  compareAtRial?: number | null;
  size?: "sm" | "md" | "lg";
  /** برچسب «نقدی:» جلوی قیمت؛ وقتی قیمت چکی هم کنارش هست. */
  labeled?: boolean;
  className?: string;
}) {
  const sizes = {
    sm: "text-sm",
    md: "text-base",
    lg: "text-2xl",
  } as const;

  return (
    // `justify-end`: قیمت سمتِ چپ می‌نشیند، مثل ستون اعداد در هر فاکتور؛
    // متن راست‌چین است و عدد چپ‌چین، تا چشم قیمت‌ها را در یک خط عمودی بیابد.
    <span className={cn("flex flex-wrap items-baseline justify-end gap-x-2", className)}>
      {labeled && <span className="text-ink-muted text-xs">نقدی:</span>}
      <span className={cn("text-brand-fg font-bold", sizes[size])} data-numeric>
        <Money rial={rial} />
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

/**
 * قیمت چکی، زیر قیمت نقدی.
 *
 * قیمت نقدی همیشه اصلی می‌ماند؛ این سطر فقط برای مشتریِ مجاز به خرید
 * چکی می‌آید (سرور برای بقیه `cheque_price` نمی‌فرستد) و خودش چیزی
 * حساب نمی‌کند.
 */
export function ChequePriceLine({
  rial,
  maxDays,
  size = "sm",
  className,
}: {
  rial: number;
  maxDays: number | null;
  size?: "sm" | "md";
  className?: string;
}) {
  return (
    <span
      className={cn(
        "text-ink-muted flex flex-wrap items-baseline justify-end gap-x-1.5",
        size === "sm" ? "text-xs" : "text-sm",
        className,
      )}
    >
      <span>
        چکی
        {maxDays !== null && ` (تا ${toPersianDigits(maxDays)} روز)`}:
      </span>
      <span className="text-ink font-medium" data-numeric>
        <Money rial={rial} />
      </span>
    </span>
  );
}
