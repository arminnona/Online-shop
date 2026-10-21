import { ChequeBadge } from "@/components/shop/cheque-badge";
import Link from "next/link";
import type { ReactNode } from "react";

import { IconArrowLeft, IconBox } from "@/components/shop/icons";
import { itemHref, type ShopCard } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * نوار برندیِ کالاها.
 *
 * یک پنلِ رنگِ برند با عنوان در کنارش و یک ریل کاشی سفید داخلش. هم
 * «خرید اعتباری» و هم «جدیدترین کالاها» همین شکل را دارند، پس اینجا یک بار
 * نوشته می‌شود: دو نوارِ هم‌شکل که هر کدام کد خودش را داشته باشد، روزی
 * که یکی عوض شود دو شکل می‌شوند.
 *
 * ارتفاع عمداً کم است: این نوارها بین بخش‌های دیگر صفحه اصلی می‌نشینند
 * و نباید جای یک بخش کامل را بگیرند.
 */
export function RailPanel({
  icon,
  title,
  href,
  hrefLabel = "مشاهده همه",
  footer,
  children,
}: {
  icon: ReactNode;
  title: string;
  href?: string;
  hrefLabel?: string;
  /** زیر دکمه: جایی برای توضیح وضعیت، وقتی خودِ دکمه کافی نیست. */
  footer?: ReactNode;
  children: ReactNode;
}) {
  return (
    /*
      پوستهٔ `brand-wash` همان پوستهٔ بنر است و نه یک گرادیان دستی: رنگ
      برند از تنظیمات می‌آید و اگر اینجا دوباره نوشته می‌شد، روزی که
      ادمین رنگ را عوض کند بنر و این نوارها دو رنگ می‌شدند.

      فقط فاصلهٔ حلقه‌ها بازتر است؛ روی نواری به این کم‌ارتفاعی، فاصلهٔ
      بنر راه‌راهِ شلوغ می‌سازد.
    */
    <section className="brand-wash overflow-hidden rounded-3xl [--wash-ring:88px]">
      {/*
        روی گوشی عمودی می‌شود و نه افقی: پنل عنوان در کنارِ یک ریل، روی
        عرض ۳۶۰ پیکسل چیزی از خود ریل باقی نمی‌گذارد.
      */}
      <div className="flex flex-col sm:flex-row">
        <div className="flex shrink-0 items-center gap-3 px-4 pt-4 text-white sm:w-40 sm:flex-col sm:justify-center sm:gap-3.5 sm:px-5 sm:py-5 sm:text-center">
          {icon}

          <h2 className="flex-1 text-base leading-6 font-bold sm:flex-none sm:text-lg">
            {title}
          </h2>

          {href !== undefined && (
            <Link
              href={href}
              className="text-brand inline-flex shrink-0 items-center gap-1 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold transition hover:gap-2"
            >
              {hrefLabel}
              <IconArrowLeft className="size-3.5" />
            </Link>
          )}

          {footer !== undefined && <div className="max-sm:hidden">{footer}</div>}
        </div>

        <div className="min-w-0 flex-1 p-2.5 sm:ps-0">
          <div className="rail gap-[3px]!" role="list">
            {children}
          </div>
        </div>

        {/*
          روی گوشی توضیحِ وضعیت زیر ریل می‌آید و نه کنار عنوان: در یک ردیف
          با عنوان و دکمه، جا برای جمله‌ای کامل نمی‌ماند.
        */}
        {footer !== undefined && (
          <div className="px-4 pb-4 text-white sm:hidden">{footer}</div>
        )}
      </div>
    </section>
  );
}

/**
 * کاشی کالا در نوار برندی.
 *
 * **قیمت را از بیرون می‌گیرد و خودش انتخاب نمی‌کند.** نوار چکی قیمت چک
 * را نشان می‌دهد و نوار جدیدترین‌ها قیمت نقدی؛ اگر کاشی خودش تصمیم
 * می‌گرفت، منطق قیمت در دو جا تکرار می‌شد.
 *
 * همین کاشی در صفحهٔ فهرست کامل هم استفاده می‌شود تا دو جا یک شکل
 * بمانند؛ `inRail` فقط عرض ثابت ریل را می‌دهد و در شبکه عرض از ستون
 * می‌آید.
 */
export function RailTile({
  item,
  price,
  compareAt = null,
  caption,
  priceNotice,
  href,
  inRail = false,
}: {
  item: ShopCard;
  price: number | null;
  compareAt?: number | null;
  caption?: string;
  /** جای قیمت، وقتی بیننده اجازهٔ دیدنش را ندارد. */
  priceNotice?: ReactNode;
  /** مقصد کاشی، اگر چیزی جز خود کالا باشد. */
  href?: string;
  inRail?: boolean;
}) {
  const off =
    compareAt !== null && price !== null && compareAt > price
      ? Math.round(((compareAt - price) / compareAt) * 100)
      : null;

  return (
    <Link
      href={href ?? itemHref(item)}
      role={inRail ? "listitem" : undefined}
      className={cn(
        // `text-ink` اینجا لازم است و تزئینی نیست: نوارِ دربرگیرنده
        // `brand-wash` دارد که `color: #fff` ست می‌کند، و کاشیِ سفید آن
        // را ارث می‌برد — یعنی نام کالا سفید روی سفید می‌شد و ناپدید.
        "bg-surface text-ink group flex flex-col gap-2 p-2.5 transition hover:shadow-lg",
        // در ریل، کاشی‌ها یک دسته‌اند: فقط اولی و آخری لبهٔ گرد دارند و
        // میانی‌ها صافند، با شکافی باریک میانشان. در شبکه هر کاشی جداست.
        inRail
          ? "w-36 shrink-0 rounded-none first:rounded-s-2xl last:rounded-e-2xl sm:w-40"
          : "w-full rounded-2xl",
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
        {item.cheque_available === true && (
          <span className="absolute end-1.5 top-1.5 z-10">
            <ChequeBadge size="sm" days={item.cheque_price?.max_cheque_days} />
          </span>
        )}
      </div>

      <h3 className="text-xs leading-5 font-medium" data-clamp="2">
        {item.name}
      </h3>

      {price === null && priceNotice !== undefined && (
        <span className="text-brand-fg mt-auto text-[11px] leading-4 font-medium">
          {priceNotice}
        </span>
      )}

      {price !== null && (
        <span className="mt-auto flex flex-col items-end gap-0.5">
          {/*
            قیمت قبلی و درصد در **یک** سطر بالای قیمت اصلی می‌نشینند و
            نه زیر آن: چشم باید آخر به عددی برسد که باید بپردازد.
          */}
          {off !== null && compareAt !== null && (
            <span className="flex items-center gap-1.5">
              <span className="text-ink-muted/80 text-[11px] line-through" data-numeric>
                {formatToman(compareAt, { withUnit: false })}
              </span>
              <span className="rounded-md bg-rose-600 px-1.5 py-px text-[10px] font-bold text-white">
                {toPersianDigits(off)}٪
              </span>
            </span>
          )}

          <span className="text-brand-fg text-sm font-bold" data-numeric>
            <Money rial={price} />
          </span>

          {/*
            وقتی عددِ کاشی با قیمت همان کالا در بقیهٔ صفحه نمی‌خواند،
            یک خط خیلی ریز می‌گوید چرا.
          */}
          {caption !== undefined && (
            <span className="text-ink-muted text-[10px] leading-4">{caption}</span>
          )}
        </span>
      )}
    </Link>
  );
}
