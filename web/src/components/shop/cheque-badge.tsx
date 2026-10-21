import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * نشان «چک» برای هر کالایی که می‌شود چکی خرید (کارت، ریل، پیشنهاد جستجو،
 * علاقه‌مندی‌ها، سبد، صفحهٔ کالا و پکیج).
 *
 * فقط CSS است (کلاس‌ها در `globals.css`)، پس روی سرور رندر می‌شود و جاوااسکریپتی
 * برای انیمیشن لازم ندارد. آیکون یک برگهٔ چک است که امضایش مدام روی آن کشیده
 * می‌شود؛ روی برچسب هم نوار نوری می‌گذرد. با کاهش حرکت سیستم، ثابت می‌ماند.
 *
 * `size="sm"` برای جاهای کوچک (ردیف پیشنهاد، کاشی ریل، کنار نام در سبد).
 */
export function ChequeBadge({
  days,
  size = "md",
  className,
}: {
  days?: number | null;
  size?: "md" | "sm";
  className?: string;
}) {
  const label =
    days === null || days === undefined
      ? "امکان خرید اعتباری"
      : `امکان خرید اعتباری تا ${toPersianDigits(days)} روز`;

  return (
    <span
      title={label}
      className={cn(
        "cheque-badge pill inline-flex shrink-0 items-center font-black text-white",
        size === "md"
          ? "gap-1 px-2.5 py-1 text-[11px]"
          : "gap-0.5 px-1.5 py-0.5 text-[10px]",
        className,
      )}
    >
      <svg
        viewBox="0 0 24 24"
        className={size === "md" ? "size-4" : "size-3"}
        fill="none"
        stroke="currentColor"
        strokeWidth={1.8}
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden
      >
        <rect x="2.5" y="5.5" width="19" height="13" rx="2.5" />
        <path d="M6 9.5h5" opacity={0.75} />
        <path d="M17 9.5h1" opacity={0.75} />
        <path
          className="cheque-badge-sign"
          d="M6 15c1.6-2.6 2.4-2.6 3.4-.4s1.8 1.4 3.1-.9 1.9-1 3 .4"
        />
      </svg>
      <span>چک</span>
      <span className="sr-only">{label}</span>
    </span>
  );
}
