"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

import { IconHeart } from "@/components/shop/icons";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { useToggleWishlist } from "@/lib/api/wishlist";

/**
 * دکمه لایک (افزودن به علاقه‌مندی‌ها).
 *
 * مهمان با زدنش به ورود می‌رود، نه خطا: علاقه‌مندی چیزی است که مشتری
 * دوست دارد نگه دارد، پس باید بداند با کدام حساب ذخیره می‌شود.
 */
export function LikeButton({
  productId,
  productSlug,
  isWishlisted,
  className,
}: {
  productId: number;
  productSlug: string;
  isWishlisted: boolean;
  className?: string;
}) {
  const { user, isLoading } = useAuth();
  const pathname = usePathname();
  const { like, unlike } = useToggleWishlist(productSlug);

  // تا معلوم نشدن وضعیت ورود، لینک «ورود» نشان نمی‌دهیم تا کاربر واردشده
  // لحظه‌ای آن را نبیند.
  if (isLoading) {
    return (
      <span
        aria-hidden
        className={cn(
          "glass-card text-ink-muted grid size-11 shrink-0 place-items-center rounded-2xl opacity-60",
          className,
        )}
      >
        <IconHeart className="size-5" />
      </span>
    );
  }

  // کارمند علاقه‌مندی ندارد؛ لینک ورود برایش گمراه‌کننده است.
  if (user !== null && user.type !== "customer") {
    return (
      <button
        type="button"
        disabled
        title="علاقه‌مندی مخصوص حساب مشتری است"
        aria-label="علاقه‌مندی مخصوص حساب مشتری است"
        className={cn(
          "glass-card text-ink-muted grid size-11 shrink-0 place-items-center rounded-2xl opacity-60",
          className,
        )}
      >
        <IconHeart className="size-5" />
      </button>
    );
  }

  if (user === null) {
    return (
      <Link
        href={`/login?next=${encodeURIComponent(pathname)}`}
        aria-label="برای افزودن به علاقه‌مندی‌ها وارد شوید"
        className={cn(
          "glass-card text-ink-muted grid size-11 shrink-0 place-items-center rounded-2xl transition hover:text-rose-500",
          className,
        )}
      >
        <IconHeart className="size-5" />
      </Link>
    );
  }

  const pending = like.isPending || unlike.isPending;

  return (
    <button
      type="button"
      disabled={pending}
      aria-pressed={isWishlisted}
      aria-label={isWishlisted ? "حذف از علاقه‌مندی‌ها" : "افزودن به علاقه‌مندی‌ها"}
      onClick={() => (isWishlisted ? unlike.mutate(productId) : like.mutate(productId))}
      className={cn(
        "glass-card grid size-11 shrink-0 place-items-center rounded-2xl transition disabled:opacity-60",
        isWishlisted ? "text-rose-500" : "text-ink-muted hover:text-rose-500",
        className,
      )}
    >
      <IconHeart className="size-5" filled={isWishlisted} />
    </button>
  );
}
