import Link from "next/link";

import { ChequeBadge } from "@/components/shop/cheque-badge";
import { IconBox } from "@/components/shop/icons";
import { discountPercent, Price } from "@/components/shop/price";
import { itemHref, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { Money } from "@/components/ui/money";

/**
 * کارت کالا — جایی که تم شیشه‌ای واقعاً دیده می‌شود.
 *
 * **کل کارت یک لینک است**، نه عنوانِ لینک‌دار با یک تصویر کنارش: روی
 * موبایل هدف لمس باید بزرگ باشد، و کارتی که نیمش کلیک‌پذیر است آزار
 * می‌دهد. دکمه «افزودن» عمداً اینجا نیست؛ خرید عمده با تعداد و واحد
 * فروش سر و کار دارد و انتخابشان جای صفحه محصول است.
 *
 * تصویر **نسبت ثابت** می‌گیرد و ابعادش از سرور آمده، پس شبکه کارت‌ها
 * پیش از رسیدن تصویرها هم جای خودش را گرفته و صفحه نمی‌پرد.
 *
 * **مبلغ صرفه‌جویی هم نوشته می‌شود و نه فقط درصد.** «۱۲٪» را باید در
 * ذهن ضرب کرد؛ «۴۸٬۰۰۰ تومان کمتر» را نه. در خرید عمده که تعداد بالا
 * می‌رود، همین عدد تصمیم را عوض می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۸ و ۲۰
 */
export function ProductCard({ item }: { item: ShopCard }) {
  const off = discountPercent(item.unit_price_rial, item.compare_at_rial);
  const saving =
    item.compare_at_rial === null ? 0 : item.compare_at_rial - item.unit_price_rial;

  return (
    <Link
      href={itemHref(item)}
      className={cn(
        "glass-card hover-lift brand-hover group flex w-full flex-col overflow-hidden rounded-3xl",
        !item.is_available && "opacity-85",
      )}
    >
      <div className="bg-page-tint relative aspect-square overflow-hidden">
        {item.image === null ? (
          <div className="text-ink-muted/60 flex h-full flex-col items-center justify-center gap-1.5">
            <IconBox className="size-8" />
            <span className="text-[11px]">بدون تصویر</span>
          </div>
        ) : (
          // تصویرها از دیسک API و با Caddy سرو می‌شوند، نه از پوشه
          // public نکست.
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={item.image.thumb_url}
            alt={item.image.alt ?? item.name}
            width={item.image.width ?? undefined}
            height={item.image.height ?? undefined}
            loading="lazy"
            className="size-full object-cover transition duration-500 group-hover:scale-105"
          />
        )}

        {item.type === "package" && <PackageContents contents={item.contents ?? []} />}

        {/* نشان برای همه است (`cheque_available`)؛ قیمت چکی فقط برای مشتری مجاز می‌آید. */}
        {item.cheque_available === true && (
          <div className="absolute end-2.5 top-2.5 z-10">
            <ChequeBadge days={item.cheque_price?.max_cheque_days} />
          </div>
        )}

        {/* برچسب‌ها روی تصویر زمینه شیشه‌ای تیره دارند تا روی هر عکسی
            خوانا بمانند. */}
        <div className="absolute start-2.5 top-2.5 flex flex-col items-start gap-1.5">
          {item.type === "package" && (
            <span className="pill bg-brand/90 font-medium text-white shadow-sm">
              پکیج
            </span>
          )}

          {off !== null && (
            <span className="pill bg-rose-600/90 font-bold text-white">
              {toPersianDigits(off)}٪ تخفیف
            </span>
          )}
        </div>

        {!item.is_available && (
          <div className="absolute inset-x-0 bottom-0 bg-slate-900/70 py-1.5 text-center text-xs font-medium text-white backdrop-blur-sm">
            ناموجود
          </div>
        )}
      </div>

      <div className="flex flex-1 flex-col gap-2 p-3.5">
        <h3 className="text-sm leading-6 font-medium" data-clamp="2">
          {item.name}
        </h3>

        <div className="mt-auto space-y-1">
          {/* خودِ قیمت چکی فقط در صفحه کالا و پکیج می‌آید؛ روی کارت فقط نشان «چک» است. */}
          <Price rial={item.unit_price_rial} compareAtRial={item.compare_at_rial} />

          <div className="flex flex-wrap items-center justify-end gap-x-2 gap-y-0.5">
            {item.unit_name !== null && (
              <span className="text-ink-muted text-xs">هر {item.unit_name}</span>
            )}

            {saving > 0 && (
              <span className="text-xs font-medium text-rose-600 dark:text-rose-400">
                <Money rial={saving} /> کمتر
              </span>
            )}
          </div>
        </div>
      </div>
    </Link>
  );
}

const CONTENTS_SHOWN = 6;

/**
 * محتویات پکیج روی تصویر، هنگام هاور.
 *
 * لایه‌ای از رنگ برند روی عکس می‌نشیند (نه کامل: عکس کم‌رنگ دیده
 * می‌شود) و کالاهای داخل پکیج را با تعداد می‌نویسد. فقط روی دستگاهی
 * که هاور دارد کار می‌کند؛ روی لمس، مشتری صفحهٔ پکیج را باز می‌کند و
 * همان‌جا همه‌چیز را می‌بیند. `pointer-events-none` تا کلیک به لینک
 * کارت برسد.
 */
function PackageContents({ contents }: { contents: { name: string; qty: number }[] }) {
  if (contents.length === 0) return null;

  const shown = contents.slice(0, CONTENTS_SHOWN);
  const rest = contents.length - shown.length;

  return (
    <div
      aria-hidden
      className="bg-brand/85 pointer-events-none absolute inset-0 flex flex-col justify-center gap-1.5 p-3.5 text-white opacity-0 backdrop-blur-[1px] transition duration-300 [@media(hover:hover)]:group-hover:opacity-100"
    >
      <p className="text-xs font-bold opacity-80">محصولات داخل این پکیج</p>

      <ul className="space-y-1">
        {shown.map((line) => (
          <li
            key={line.name}
            className="flex items-baseline justify-between gap-2 text-sm"
          >
            <span className="truncate">{line.name}</span>
            <span className="shrink-0 font-bold" data-numeric>
              {toPersianDigits(line.qty)}×
            </span>
          </li>
        ))}
      </ul>

      {rest > 0 && (
        <p className="text-xs opacity-80">و {toPersianDigits(rest)} کالای دیگر</p>
      )}
    </div>
  );
}

/**
 * شبکه کارت‌ها.
 *
 * دو ستون روی موبایل و نه یکی: کارت تک‌ستونی روی گوشی عظیم می‌شود و
 * مشتری برای دیدن چهار کالا باید چهار صفحه اسکرول کند.
 */
export function CardGrid({ items }: { items: ShopCard[] }) {
  return (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
      {items.map((item) => (
        <li key={`${item.type}-${item.id}`} className="flex">
          <ProductCard item={item} />
        </li>
      ))}
    </ul>
  );
}

/**
 * ریل افقی کارت‌ها.
 *
 * برای «کالاهای مشابه» و ردیف‌هایی که نمونه‌ای از فهرست بلندترند. عرض
 * کارت ثابت است تا ریل در هر اندازه صفحه یکسان بایستد.
 */
export function CardRail({ items }: { items: ShopCard[] }) {
  return (
    <div className="rail edge-fade -mx-4 px-4" role="list">
      {items.map((item) => (
        <div
          key={`${item.type}-${item.id}`}
          role="listitem"
          className="flex w-44 sm:w-52"
        >
          <ProductCard item={item} />
        </div>
      ))}
    </div>
  );
}

/** اسکلت شبکه: چیدمان از همان رندر اول جا می‌گیرد. */
export function CardGridSkeleton({ count = 10 }: { count?: number }) {
  return (
    <div
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6"
      aria-hidden
    >
      {Array.from({ length: count }, (_, index) => (
        <div key={index} className="glass-card overflow-hidden rounded-3xl">
          <div className="skeleton aspect-square" />
          <div className="space-y-2 p-3.5">
            <div className="skeleton h-4 rounded" />
            <div className="skeleton h-4 w-2/3 rounded" />
            <div className="skeleton h-5 w-1/2 rounded" />
          </div>
        </div>
      ))}
    </div>
  );
}
