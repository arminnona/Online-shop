import Link from "next/link";

import type { ShopBrandInfo } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * برند کالا کنار نامش: لوگو (یا حرف اول)، نام و کشور، با پیوند به صفحهٔ برند.
 *
 * برند غیرفعال (`slug` خالی) فقط نام است و پیوند ندارد.
 */
export function BrandChip({
  brand,
  className,
}: {
  brand: Omit<ShopBrandInfo, "slug"> & { slug: string | null };
  className?: string;
}) {
  const body = (
    <>
      <BrandMark brand={brand} />
      <span className="min-w-0">
        <span className="text-ink block truncate text-sm leading-5 font-semibold">
          {brand.name}
        </span>
        {brand.country !== null && (
          <span className="text-ink-muted block text-[11px] leading-4">
            ساخت {brand.country}
          </span>
        )}
      </span>
    </>
  );

  const shape = cn(
    "bg-surface/80 ring-line/70 inline-flex max-w-full items-center gap-2 rounded-2xl py-1 ps-1 pe-3 ring-1",
    className,
  );

  return brand.slug === null ? (
    <span className={shape}>{body}</span>
  ) : (
    <Link
      href={`/brands/${encodeURIComponent(brand.slug)}`}
      className={cn(shape, "hover:ring-brand/50 hover:bg-brand-tint transition")}
      title={`همهٔ کالاهای ${brand.name}`}
    >
      {body}
    </Link>
  );
}

/** لوگوی برند، یا حرف اول نامش روی زمینهٔ کم‌رنگ. */
export function BrandMark({
  brand,
  size = "sm",
}: {
  brand: Pick<ShopBrandInfo, "name" | "logo">;
  size?: "sm" | "lg";
}) {
  const box = size === "sm" ? "size-8 rounded-xl" : "size-20 rounded-3xl";

  return brand.logo !== null ? (
    // لوگو کوچک و از سرور خودمان است.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={brand.logo.thumb_url}
      alt={brand.name}
      className={cn(box, "bg-surface shrink-0 object-contain p-1")}
    />
  ) : (
    <span
      aria-hidden
      className={cn(
        box,
        "bg-brand-tint text-brand-fg grid shrink-0 place-items-center font-black",
        size === "lg" ? "text-3xl" : "text-sm",
      )}
    >
      {brand.name.slice(0, 1)}
    </span>
  );
}
