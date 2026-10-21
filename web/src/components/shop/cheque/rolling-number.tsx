"use client";

import { cn } from "@/lib/cn";

const DIGITS = ["۰", "۱", "۲", "۳", "۴", "۵", "۶", "۷", "۸", "۹"];

/**
 * عددی که مثل کیلومترشمار می‌چرخد.
 *
 * هر رقم یک ستون ۰ تا ۹ است که با `translateY` جابه‌جا می‌شود؛ فقط
 * transform، پس حین کشیدن نمودار هم روان است. ارقام از راست تراز می‌شوند
 * (کلید ستون از سمت یکان است) تا با بزرگ شدن عدد، یکان‌ها سر جایشان بمانند.
 */
export function RollingNumber({
  value,
  className,
  suffix,
  still = false,
}: {
  value: number;
  className?: string;
  suffix?: string;
  /** بی‌انیمیشن: وقتی عدد پشت سر هم عوض می‌شود (کشیدن دستگیره)، چرخش رقم‌ها لرزش می‌سازد. */
  still?: boolean;
}) {
  const text = Math.max(0, Math.round(value)).toLocaleString("en-US");
  const chars = text.split("");

  return (
    <span
      className={cn("inline-flex items-baseline tabular-nums", className)}
      dir="ltr"
      aria-label={`${text}${suffix ? ` ${suffix}` : ""}`}
    >
      <span aria-hidden className="inline-flex">
        {chars.map((char, index) => {
          const key = chars.length - index;

          if (char === ",") {
            return (
              <span key={`sep-${key}`} className="px-[0.04em]">
                ٬
              </span>
            );
          }

          const digit = Number(char);

          return (
            <span
              key={`d-${key}`}
              className="relative inline-block h-[1.15em] overflow-hidden leading-[1.15em]"
            >
              <span
                className={cn("flex flex-col", !still && "cheque-roll")}
                style={{ transform: `translateY(-${digit * 1.15}em)` }}
              >
                {DIGITS.map((glyph) => (
                  <span key={glyph} className="h-[1.15em] text-center">
                    {glyph}
                  </span>
                ))}
              </span>
            </span>
          );
        })}
      </span>
      {suffix && (
        <span
          aria-hidden
          className="ms-1.5 text-[0.55em] font-medium opacity-70"
          dir="rtl"
        >
          {suffix}
        </span>
      )}
    </span>
  );
}
