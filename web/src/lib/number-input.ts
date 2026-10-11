import { toEnglishDigits } from "@/lib/format";

/**
 * خواندن عدد از متن ورودی کاربر.
 *
 * ارقام فارسی و عربی، جداکننده هزارگان (`,` و `٬` و `،`) و ممیز عربی `٫`
 * را می‌پذیرد. متن خالی یا نامعتبر → `null`، نه صفر؛ تا فرم بتواند خطا
 * نشان دهد به‌جای فرستادن «۰» به سرور.
 */
export function parseNumberInput(value: string): number | null {
  const cleaned = toEnglishDigits(value)
    .replace(/[,٬،\s]/g, "")
    .replace(/٫/g, ".")
    .trim();

  if (cleaned === "" || !/^-?\d*\.?\d+$/.test(cleaned)) {
    return null;
  }

  const parsed = Number(cleaned);

  return Number.isFinite(parsed) ? parsed : null;
}
