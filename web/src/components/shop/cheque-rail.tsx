import Link from "next/link";

import { IconArrowLeft, IconBox, IconWallet } from "@/components/shop/icons";
import { itemHref, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { formatToman } from "@/lib/format";

/**
 * نوار «خرید چکی».
 *
 * **اینجا فقط قیمت چکی نوشته می‌شود.** نه قیمت نقدی، نه مدت چک، نه
 * درصد تخفیف. دلیلش این نیست که آن عددها بی‌اهمیت‌اند — مدت چک دقیقاً
 * همان چیزی است که خریدار عمده می‌خواهد بداند — بلکه این است که این
 * نوار یک **ویترین** است و نه فهرست تصمیم‌گیری. کارش این است که در یک
 * نگاه بگوید «این‌ها را می‌شود چکی خرید و حدوداً چند». جزئیات، یک کلیک
 * آن‌طرف‌تر در صفحه کالاست؛ چپاندنشان در کاشی‌ای به این کوچکی، هر سه را
 * ناخوانا می‌کرد.
 *
 * ارتفاع عمداً کم است: این نوار بین بخش‌های دیگر صفحه اصلی می‌نشیند و
 * نباید جای یک بخش کامل را بگیرد.
 */
export function ChequeRail({ items, total }: { items: ShopCard[]; total: number }) {
  return (
    /*
      همان پوستهٔ بنر بالای صفحه (`brand-wash`) و نه یک گرادیان دستی: رنگ
      برند از تنظیمات می‌آید و اگر اینجا دوباره نوشته می‌شد، روزی که ادمین
      رنگ را عوض کند بنر و این نوار دو رنگ می‌شدند.

      فقط فاصلهٔ حلقه‌ها بازتر است؛ روی نواری به این کم‌ارتفاعی، فاصلهٔ
      بنر راه‌راهِ شلوغ می‌سازد.
    */
    <section
      id="cheque"
      className="brand-wash scroll-mt-32 overflow-hidden rounded-3xl [--wash-ring:88px]"
    >
      {/*
        روی گوشی عمودی می‌شود و نه افقی: پنل عنوان در کنارِ یک ریل، روی
        عرض ۳۶۰ پیکسل چیزی از خود ریل باقی نمی‌گذارد.
      */}
      <div className="flex flex-col sm:flex-row">
        <ChequeHeading total={total} />

        <div className="min-w-0 flex-1 p-2.5 sm:ps-0">
          <div className="rail" role="list">
            {items.map((item) => (
              <ChequeTile key={`${item.type}-${item.id}`} item={item} inRail />
            ))}
          </div>
        </div>
      </div>
    </section>
  );
}

/** پنل عنوان: روی گوشی یک نوار بالا، روی دسکتاپ یک ستون کنار ریل. */
function ChequeHeading({ total }: { total: number }) {
  return (
    <div className="flex shrink-0 items-center gap-3 px-4 pt-4 text-white sm:w-40 sm:flex-col sm:justify-center sm:gap-3.5 sm:px-5 sm:py-5 sm:text-center">
      <IconWallet className="size-7 shrink-0 sm:size-9" />

      <h2 className="flex-1 text-base leading-6 font-bold sm:flex-none sm:text-lg">
        خرید چکی
      </h2>

      {total > 0 && (
        <Link
          href="/cheque"
          className="text-brand inline-flex shrink-0 items-center gap-1 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold transition hover:gap-2"
        >
          مشاهده همه
          <IconArrowLeft className="size-3.5" />
        </Link>
      )}
    </div>
  );
}

/**
 * کاشی کالا در نوار چکی.
 *
 * همان کاشی در صفحه فهرست کامل هم استفاده می‌شود تا دو جا یک شکل
 * بمانند؛ `inRail` فقط عرض ثابت ریل را می‌دهد و در شبکه عرض از ستون
 * می‌آید.
 */
export function ChequeTile({
  item,
  inRail = false,
}: {
  item: ShopCard;
  inRail?: boolean;
}) {
  const price = item.cheque_price;

  return (
    <Link
      href={itemHref(item)}
      role={inRail ? "listitem" : undefined}
      className={cn(
        // `text-ink` اینجا لازم است و تزئینی نیست: نوارِ دربرگیرنده
        // `brand-wash` دارد که `color: #fff` ست می‌کند، و کاشیِ سفید آن
        // را ارث می‌برد — یعنی نام کالا سفید روی سفید می‌شد و ناپدید.
        "bg-surface text-ink group flex flex-col gap-2 rounded-2xl p-2.5 transition hover:shadow-lg",
        inRail ? "w-36 shrink-0 sm:w-40" : "w-full",
        !item.is_available && "opacity-80",
      )}
    >
      <div className="bg-page-tint relative aspect-square overflow-hidden rounded-xl">
        {item.image === null ? (
          <div className="text-ink-muted/60 grid h-full place-items-center">
            <IconBox className="size-7" />
          </div>
        ) : (
          // تصویرها از دیسک API و با Caddy سرو می‌شوند.
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={item.image.thumb_url}
            alt={item.image.alt ?? item.name}
            loading="lazy"
            className="size-full object-cover transition duration-500 group-hover:scale-105"
          />
        )}

        {!item.is_available && (
          <span className="absolute inset-x-0 bottom-0 bg-slate-900/70 py-1 text-center text-[10px] font-medium text-white">
            ناموجود
          </span>
        )}
      </div>

      <h3 className="text-xs leading-5 font-medium" data-clamp="2">
        {item.name}
      </h3>

      {/*
        تنها عدد این کاشی — و زیرش گفته می‌شود که عددِ چیست.

        بدون آن برچسب، مشتریِ مجازِ چک عددی می‌دید که با قیمت همان کالا در
        بقیهٔ صفحه نمی‌خواند و دلیلش معلوم نبود. یک خط خیلی ریز، همان
        ابهام را کامل برمی‌دارد.
      */}
      {price !== null && price !== undefined && (
        <span className="mt-auto flex flex-col">
          <span className="text-brand-fg text-sm font-bold" data-numeric>
            {formatToman(price.unit_price_rial)}
          </span>
          <span className="text-ink-muted text-[10px] leading-4">قیمت فروش با چک</span>
        </span>
      )}
    </Link>
  );
}
