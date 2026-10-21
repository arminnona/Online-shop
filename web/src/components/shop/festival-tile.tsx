import Link from "next/link";

import { ChequeBadge } from "@/components/shop/cheque-badge";
import { IconBox } from "@/components/shop/icons";
import { discountPercent, Price } from "@/components/shop/price";
import { itemHref, type FestivalSection } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * کاشی کالای جشنواره: تصویر، درصد تخفیف، نشان «چک» و قیمت.
 *
 * هم در شبکهٔ صفحهٔ اصلی دسکتاپ و هم در ریل موبایل می‌آید (`variant`)، تا دو
 * نسخه از یک کارت نباشد. تصویر نسبت ثابت دارد و ابعادش از سرور می‌آید.
 */
export function FestivalTile({
  item,
  variant = "grid",
}: {
  item: FestivalSection["items"][number];
  variant?: "grid" | "rail";
}) {
  const off = discountPercent(item.unit_price_rial, item.compare_at_rial);

  return (
    <Link
      href={itemHref(item)}
      className={cn(
        "group flex w-full flex-col overflow-hidden rounded-2xl",
        variant === "grid"
          ? "glass-card hover-lift brand-hover"
          : "bg-surface ring-line/70 ring-1",
      )}
    >
      <div className="bg-page-tint relative aspect-square overflow-hidden">
        {item.image == null ? (
          <div className="text-ink-muted/60 grid h-full place-items-center">
            <IconBox className="size-7" />
          </div>
        ) : (
          // تصویرها از دیسک API و با Caddy سرو می‌شوند، نه از پوشهٔ public نکست.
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

        {off !== null && (
          <span className="pill absolute start-2 top-2 bg-rose-600/90 font-bold text-white">
            {toPersianDigits(off)}٪ تخفیف
          </span>
        )}

        {item.cheque_available === true && (
          <span className="absolute end-2 top-2 z-10">
            <ChequeBadge size="sm" />
          </span>
        )}
      </div>

      <div className="flex flex-1 flex-col gap-2 p-3">
        <h3 className="text-sm leading-5 font-medium" data-clamp="2">
          {item.name}
        </h3>

        <Price
          className="mt-auto"
          rial={item.unit_price_rial}
          compareAtRial={item.compare_at_rial}
        />
      </div>
    </Link>
  );
}
