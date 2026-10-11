/**
 * تبدیل‌های نمایشی.
 *
 * مبالغ در API ریال و عدد صحیح هستند؛ تبدیل به تومان و جداکننده هزارگان
 * فقط اینجا انجام می‌شود. تاریخ‌ها در API میلادی و UTC هستند؛ نمایش شمسی
 * هم فقط اینجا.
 *
 * @see docs/ARCHITECTURE.md بخش ۵ — docs/DECISIONS.md تصمیم ۳۰
 */

/** هر تومان ۱۰ ریال. */
const RIAL_PER_TOMAN = 10;

/** نیم‌فاصله (U+200C)؛ در جستجو مثل فاصله رفتار می‌کند. */
const ZWNJ = new RegExp("‌", "g");

const FA_DIGITS = ["۰", "۱", "۲", "۳", "۴", "۵", "۶", "۷", "۸", "۹"];

/** اعداد انگلیسی رشته را به فارسی تبدیل می‌کند (برای متن، نه برای فرم). */
export function toPersianDigits(value: string | number): string {
  return String(value).replace(/\d/g, (d) => FA_DIGITS[Number(d)]);
}

/** اعداد فارسی و عربی را به انگلیسی برمی‌گرداند (برای ورودی کاربر). */
export function toEnglishDigits(value: string): string {
  return value
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
}

/**
 * اسلاگ مسیر را به متن برمی‌گرداند. بسته به نسخه، Next گاهی خودش decode
 * کرده است؛ پس فقط اگر درصدِ کدگذاری دارد decode می‌کنیم و `%` ناقص
 * (که decodeURIComponent را می‌اندازد) همان‌طور می‌ماند.
 */
export function decodeSlug(slug: string): string {
  if (!slug.includes("%")) return slug;

  try {
    return decodeURIComponent(slug);
  } catch {
    return slug;
  }
}

/**
 * یکسان‌سازی متن جستجو: «ی/ي»، «ک/ك» و اعداد فارسی و انگلیسی.
 * بک‌اند هم همین کار را می‌کند؛ این نسخه فقط برای فیلتر سمت کاربر است.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function normalizeSearch(value: string): string {
  return toEnglishDigits(value)
    .replace(/[يﻱﻲ]/g, "ی")
    .replace(/[كﻙﻚ]/g, "ک")
    .replace(/[ﻩﻪۀە]/g, "ه")
    .replace(ZWNJ, " ")
    .replace(/\s+/g, " ")
    .trim()
    .toLowerCase();
}

/** ریال → تومان، با جداکننده هزارگان. مثال: 12500000 → «۱,۲۵۰,۰۰۰ تومان» */
export function formatToman(
  rial: number,
  options: { withUnit?: boolean; persianDigits?: boolean } = {},
): string {
  const { withUnit = true, persianDigits = true } = options;
  const toman = Math.round(rial / RIAL_PER_TOMAN);
  const grouped = toman.toLocaleString("en-US");
  const digits = persianDigits ? toPersianDigits(grouped) : grouped;
  // علامت منفی در متن راست‌به‌چپ می‌پرد آخر عدد («۵۰۰-»)؛ عدد را در یک
  // ایزولهٔ چپ‌به‌راست (LRI تا PDI) می‌گذاریم تا همیشه «-۵۰۰» دیده شود.
  const shown = toman < 0 ? `⁦${digits}⁩` : digits;
  return withUnit ? `${shown} تومان` : shown;
}

/** عدد با جداکننده هزارگان و اعداد فارسی. */
export function formatNumber(value: number, persianDigits = true): string {
  const grouped = value.toLocaleString("en-US");
  return persianDigits ? toPersianDigits(grouped) : grouped;
}

/** درصد از «واحد صدم درصد». مثال: 900 → «۹٪» */
export function formatBasisPoints(bp: number): string {
  const percent = bp / 100;
  const text = Number.isInteger(percent) ? String(percent) : percent.toFixed(2);
  return `${toPersianDigits(text).replace(".", "٫")}٪`;
}

/**
 * تاریخ ISO سرور → تاریخ شمسی به وقت تهران.
 *
 * از Intl استفاده می‌کنیم، نه یک کتابخانه تقویم: مرورگر و node هر دو
 * تقویم `persian` را دارند، پس بار اضافه‌ای به صفحه نمی‌آید.
 */
const TEHRAN = "Asia/Tehran";

export function formatJalaliDate(iso: string): string {
  return new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
    timeZone: TEHRAN,
    year: "numeric",
    month: "long",
    day: "numeric",
  }).format(new Date(iso));
}

export function formatJalaliDateTime(iso: string): string {
  return new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
    timeZone: TEHRAN,
    year: "numeric",
    month: "long",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  }).format(new Date(iso));
}

/** تاریخ کوتاه عددی شمسی، مناسب جدول. مثال: «۱۴۰۵/۰۷/۰۸» */
export function formatJalaliShort(iso: string): string {
  return new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
    timeZone: TEHRAN,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date(iso));
}
