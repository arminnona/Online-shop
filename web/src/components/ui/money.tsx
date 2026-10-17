import { cn } from "@/lib/cn";
import { formatToman } from "@/lib/format";

/**
 * نشان تومان.
 *
 * **فایلِ SVG جدا و نه کدِ داخل کامپوننت.** مسیر برداریِ نشان سه
 * کیلوبایت است؛ داخل کامپوننت که بود، در هر بستهٔ JSِ هر صفحه کپی
 * می‌شد (پانزده بار). حالا یک فایل است (`/icons/toman.svg`) که یک بار
 * دانلود و برای همیشه کش می‌شود.
 *
 * **با `mask` و نه `<img>`**: تصویر شکل را می‌دهد و رنگ از
 * `currentColor` متنِ کنارش می‌آید — در کاشی، رنگ برند؛ روی نوار
 * برندی، سفید؛ در متن خط‌خورده، خاکستری — بدون اینکه جایی جدا تنظیم
 * شود. `<img>` همیشه همان رنگِ سیاهِ فایل را نشان می‌داد.
 *
 * **هم‌قدِ متنِ کنارش است** (`1em`)؛ در قیمت کوچک کاشی کوچک و در قیمت
 * بزرگ صفحهٔ کالا بزرگ.
 *
 * خودش برای صفحه‌خوان پنهان است؛ کلمهٔ «تومان» را `Money` کنارش
 * می‌گذارد.
 */
export function TomanSign({ className }: { className?: string }) {
  return <span aria-hidden className={cn("toman-sign", className)} />;
}

/**
 * یک مبلغ: عدد به تومان و نشانِ تومان کنارش.
 *
 * **کلمهٔ «تومان» به‌صورت متنِ پنهان هم هست.** نشان یک تصویر است؛
 * بدون این متن، صفحه‌خوانِ نابینایان فقط عدد را می‌خواند، و کسی که
 * قیمت را کپی می‌کند، واحدش را جا می‌گذارد.
 *
 * عدد و نشان در یک ظرفِ `nowrap`اند: نشانی که به خط بعد بیفتد، از عددش
 * جدا می‌ماند.
 */
export function Money({ rial, className }: { rial: number; className?: string }) {
  return (
    <span
      className={cn("inline-flex items-center gap-[0.3em] whitespace-nowrap", className)}
    >
      <span data-numeric>{formatToman(rial, { withUnit: false })}</span>
      <TomanSign />
      <span className="sr-only">تومان</span>
    </span>
  );
}
