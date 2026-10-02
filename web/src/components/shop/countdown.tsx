"use client";

import { useSyncExternalStore } from "react";

import { toPersianDigits } from "@/lib/format";

/**
 * شمارش معکوس پایان جشنواره.
 *
 * **دقیقه‌به‌دقیقه می‌شمارد و نه ثانیه‌به‌ثانیه.** شمارنده ثانیه‌ای روی
 * خرید عمده فشار ساختگی می‌آورد و هر ثانیه یک رندر می‌خواهد؛ در خریدی
 * که تصمیمش ساعت‌ها طول می‌کشد، ثانیه عددی است که کسی نمی‌خواند.
 *
 * تا پایان جشنواره بیش از یک روز مانده باشد، فقط روز و ساعت نشان داده
 * می‌شود. «۳ روز و ۴ ساعت و ۱۲ دقیقه» را کسی نمی‌خواند.
 *
 * ساعت **مرورگر مشتری** مبناست و ساعت سرور نه — و همین اشکالش هم هست:
 * گوشی‌ای که ساعتش جلو باشد، زودتر «تمام شد» می‌بیند. ولی خودِ قیمت را
 * سرور می‌دهد، پس این عدد فقط نمایشی است و تصمیمی روی آن سوار نیست.
 *
 * @see docs/SPEC.md بخش ۷
 */
/**
 * اشتراک در گذر دقیقه.
 *
 * بیرون از کامپوننت تعریف شده تا در هر رندر تابع تازه‌ای ساخته نشود و
 * `useSyncExternalStore` دوباره مشترک نشود.
 */
function subscribeToMinutes(onChange: () => void): () => void {
  const timer = window.setInterval(onChange, 60_000);
  return () => window.clearInterval(timer);
}

export function Countdown({ endsAt, className }: { endsAt: string; className?: string }) {
  /*
   | زمان با `useSyncExternalStore` خوانده می‌شود و نه با useState و
   | useEffect.
   |
   | دلیلش رندر سمت سرور است: ساعت سرور و ساعت مرورگر یکی نیستند و
   | نوشتن عدد در هر دو، hydration را به تناقض می‌اندازد. اینجا تصویر
   | سمت سرور عمداً `null` است — یعنی سرور چیزی نمی‌نویسد و عدد بعد از
   | hydration در مرورگر پر می‌شود. این همان کاری است که این هوک برایش
   | ساخته شده.
   */
  const minute = useSyncExternalStore(
    subscribeToMinutes,
    () => Math.floor(Date.now() / 60_000),
    () => null,
  );

  const left = minute === null ? null : remaining(endsAt);

  if (left === null) {
    return null;
  }

  return (
    <span className={className} data-numeric>
      {left}
    </span>
  );
}

function remaining(endsAt: string): string | null {
  const ms = new Date(endsAt).getTime() - Date.now();

  if (Number.isNaN(ms) || ms <= 0) {
    return null;
  }

  const minutes = Math.floor(ms / 60_000);
  const days = Math.floor(minutes / 1440);
  const hours = Math.floor((minutes % 1440) / 60);
  const mins = minutes % 60;

  if (days > 0) {
    return `${toPersianDigits(days)} روز و ${toPersianDigits(hours)} ساعت`;
  }

  if (hours > 0) {
    return `${toPersianDigits(hours)} ساعت و ${toPersianDigits(mins)} دقیقه`;
  }

  return `${toPersianDigits(mins)} دقیقه`;
}
