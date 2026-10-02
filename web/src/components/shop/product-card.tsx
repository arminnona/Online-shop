import Link from "next/link";

import { discountPercent, Price } from "@/components/shop/price";
import { itemHref, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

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
 * @see docs/SPEC.md بخش ۱۸ و ۲۰
 */
export function ProductCard({ item }: { item: ShopCard }) {
  const off = discountPercent(item.unit_price_rial, item.compare_at_rial);

  return (
    <Link
      href={itemHref(item)}
      className={cn(
        "glass-card group flex w-full flex-col overflow-hidden rounded-2xl transition",
        "hover:-translate-y-0.5 hover:shadow-lg focus-visible:-translate-y-0.5",
        !item.is_available && "opacity-80",
      )}
    >
      <div className="bg-page-tint relative aspect-square overflow-hidden">
        {item.image === null ? (
          <div className="text-ink-muted flex h-full items-center justify-center text-xs">
            بدون تصویر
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
            className="size-full object-cover transition duration-300 group-hover:scale-105"
          />
        )}

        {/* برچسب‌ها روی تصویر زمینه شیشه‌ای تیره دارند تا روی هر عکسی
            خوانا بمانند. */}
        <div className="absolute start-2 top-2 flex flex-col items-start gap-1">
          {item.type === "package" && (
            <span className="pill bg-brand/85 text-white">پکیج</span>
          )}

          {off !== null && (
            <span className="pill bg-rose-600/90 text-white">
              {toPersianDigits(off)}٪ تخفیف
            </span>
          )}
        </div>

        {!item.is_available && (
          <div className="absolute inset-x-0 bottom-0 bg-slate-900/70 py-1 text-center text-xs text-white backdrop-blur-sm">
            ناموجود
          </div>
        )}
      </div>

      <div className="flex flex-1 flex-col gap-2 p-3">
        <h3 className="text-sm leading-6 font-medium" data-clamp="2">
          {item.name}
        </h3>

        <div className="mt-auto space-y-1">
          <Price rial={item.unit_price_rial} compareAtRial={item.compare_at_rial} />

          {item.unit_name !== null && (
            <p className="text-ink-muted text-xs">هر {item.unit_name}</p>
          )}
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

/** اسکلت شبکه: چیدمان از همان رندر اول جا می‌گیرد. */
export function CardGridSkeleton({ count = 10 }: { count?: number }) {
  return (
    <div
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
      aria-hidden
    >
      {Array.from({ length: count }, (_, index) => (
        <div key={index} className="glass-card overflow-hidden rounded-2xl">
          <div className="skeleton aspect-square" />
          <div className="space-y-2 p-3">
            <div className="skeleton h-4 rounded" />
            <div className="skeleton h-4 w-2/3 rounded" />
            <div className="skeleton h-5 w-1/2 rounded" />
          </div>
        </div>
      ))}
    </div>
  );
}
