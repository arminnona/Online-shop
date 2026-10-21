"use client";

import Link from "next/link";

import { IconBox, IconHeart } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useAddToCart } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { useRemoveFromWishlist, useWishlist } from "@/lib/api/wishlist";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * علاقه‌مندی‌های مشتری (محصول‌هایی که لایک کرده).
 *
 * فقط محصول — پکیج در علاقه‌مندی نیست، همان‌طور که نظرش جداست.
 */
export default function WishlistPage() {
  const wishlist = useWishlist();

  if (wishlist.isLoading) {
    return (
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-hidden>
        {[1, 2, 3].map((key) => (
          <div key={key} className="skeleton h-48 rounded-3xl" />
        ))}
      </div>
    );
  }

  if (wishlist.isError) {
    return <Alert tone="error">{errorMessage(wishlist.error)}</Alert>;
  }

  const items = wishlist.data ?? [];

  if (items.length === 0) {
    return (
      <div className="glass-card space-y-3 rounded-4xl px-6 py-12 text-center">
        <span className="bg-brand-tint text-brand mx-auto grid size-14 place-items-center rounded-full">
          <IconHeart className="size-6" />
        </span>
        <div className="space-y-1">
          <h2 className="font-bold">هنوز چیزی لایک نکرده‌اید</h2>
          <p className="text-ink-muted text-sm">
            روی هر محصول، کنار نامش، دکمه قلب را بزنید تا همین‌جا جمع شود.
          </p>
        </div>
        <Button asChild size="sm" variant="secondary">
          <Link href="/">رفتن به فروشگاه</Link>
        </Button>
      </div>
    );
  }

  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      {items.map((item) => (
        <WishlistCard key={item.id} item={item} />
      ))}
    </div>
  );
}

function WishlistCard({
  item,
}: {
  item: {
    id: number;
    slug: string;
    name: string;
    base_price_rial: number;
    unit_price_rial?: number | null;
    is_available?: boolean;
    available_qty?: number | null;
    image_url: string | null;
    /** امکان خرید اعتباری؛ فقط برای کسی که قیمت چکی را می‌بیند. */
    cheque?: boolean;
  };
}) {
  const remove = useRemoveFromWishlist();
  const add = useAddToCart();
  const available = item.is_available !== false;

  return (
    <div className="glass-card group relative space-y-3 rounded-3xl p-3">
      <button
        type="button"
        aria-label="حذف از علاقه‌مندی‌ها"
        disabled={remove.isPending}
        onClick={() => remove.mutate(item.id)}
        className="bg-surface/90 absolute end-2 top-2 z-10 grid size-8 place-items-center rounded-xl text-rose-500 shadow-sm transition hover:scale-105 disabled:opacity-60"
      >
        <IconHeart className="size-4" filled />
      </button>

      <Link
        href={`/products/${encodeURIComponent(item.slug)}`}
        className="bg-page-tint relative grid aspect-square place-items-center overflow-hidden rounded-2xl"
      >
        {item.image_url !== null ? (
          // eslint-disable-next-line @next/next/no-img-element -- از دیسک API سرو می‌شود.
          <img
            src={item.image_url}
            alt={item.name}
            className="size-full object-contain"
          />
        ) : (
          <IconBox className="text-ink-muted/60 size-8" />
        )}{" "}
      </Link>

      <Link
        href={`/products/${encodeURIComponent(item.slug)}`}
        className="hover:text-brand line-clamp-2 block text-sm font-medium transition"
      >
        {item.name}
      </Link>

      <p className="text-brand text-sm font-bold" data-numeric>
        <Money rial={item.unit_price_rial ?? item.base_price_rial} />
      </p>

      <p
        className={
          available
            ? "text-xs text-emerald-700 dark:text-emerald-400"
            : "text-xs text-rose-600 dark:text-rose-400"
        }
      >
        {!available
          ? "ناموجود"
          : item.available_qty != null &&
              item.available_qty > 0 &&
              item.available_qty <= 10
            ? `فقط ${toPersianDigits(item.available_qty)} عدد باقی مانده`
            : "موجود"}
      </p>

      <Button
        size="sm"
        className="w-full justify-center"
        disabled={!available}
        loading={add.isPending}
        onClick={() => add.mutate({ itemType: "product", itemId: item.id, qty: 1 })}
      >
        افزودن به سبد
      </Button>

      {add.isError && <Alert tone="error">{errorMessage(add.error)}</Alert>}
      {add.isSuccess && !add.isPending && (
        <Link href="/cart" className="text-brand block text-xs underline">
          به سبد اضافه شد — رفتن به سبد
        </Link>
      )}
    </div>
  );
}
