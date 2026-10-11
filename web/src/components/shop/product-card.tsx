import Link from "next/link";

import { IconArrowLeft, IconBox } from "@/components/shop/icons";
import { ChequePriceLine, discountPercent, Price } from "@/components/shop/price";
import { itemHref, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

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

        {/*
          نشانه «رفتن به صفحه کالا».
          روی دسکتاپ با نشانگر ظاهر می‌شود و روی لمسی هرگز — چون آنجا
          hover وجود ندارد و کل کارت خودش لمس‌شدنی است.
        */}
        <span className="glass-soft pointer-events-none absolute end-2.5 bottom-2.5 hidden size-9 place-items-center rounded-full opacity-0 transition group-hover:opacity-100 lg:grid">
          <IconArrowLeft className="size-4" />
        </span>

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
          <Price
            rial={item.unit_price_rial}
            compareAtRial={item.compare_at_rial}
            labeled={item.cheque_price != null}
          />

          {item.cheque_price != null && (
            <ChequePriceLine
              rial={item.cheque_price.unit_price_rial}
              maxDays={item.cheque_price.max_cheque_days}
            />
          )}

          <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
            {item.unit_name !== null && (
              <span className="text-ink-muted text-xs">هر {item.unit_name}</span>
            )}

            {saving > 0 && (
              <span className="text-xs font-medium text-rose-600 dark:text-rose-400">
                {formatToman(saving, { withUnit: false })} تومان کمتر
              </span>
            )}
          </div>
        </div>
      </div>
    </Link>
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
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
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
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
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
